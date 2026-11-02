<?php

namespace App\Services\Ai\Tools;

use App\Filament\Support\ItemPicker;
use App\Filament\Support\LegacyOptions;
use App\Models\Account;
use App\Services\Ai\AiDrafts;
use Illuminate\Support\Facades\DB;
use RuntimeException;

/**
 * Prepares a transaction for a person to approve — the assistant never saves one. Laravel turns the
 * names the user mentioned into records (party, bank / cash account, salesman, barcodes), checks
 * the user may create this kind of document, and stores the draft (AiDrafts). The chat then shows
 * "Review & save", which opens the software's own form filled in; the user checks it and saves it
 * there, with all the form's usual checks and its own calculation of prices and totals. Anything
 * the names do not settle is left empty in the form for the user to fill.
 */
class DraftTransaction extends Tool
{
    private const METHODS = ['cash' => 1, 'card' => 2, 'credit' => 2, 'debit' => 2, 'zelle' => 3, 'cheque' => 4, 'check' => 4, 'wire' => 5, 'bank' => 5, 'transfer' => 5];

    public function name(): string
    {
        return 'draft_transaction';
    }

    public function description(): string
    {
        return 'Prepare a transaction for the user to review and save themselves: receive_money (from a party), pay_money (to a party) or sales_invoice. Nothing is saved: the user gets a "Review & save" card that opens the real form filled in, checks it and saves it there; the form computes prices and totals. '
            .'Give the names the user said (party, bank / cash account, salesman); the system finds the records. For an invoice give the lines as barcodes (barcoded pieces) or item codes with quantity and gross weight (non-barcoded stock), and a line price only when the user said it; never invent or work out prices or totals. Empty values ("" / 0 / []) are left for the user to fill. '
            .'If the system answers that a name is ambiguous or not found, ask the user — do not guess.';
    }

    protected function properties(): array
    {
        return [
            'kind' => ['type' => 'string', 'enum' => array_keys(AiDrafts::KINDS)],
            'party' => ['type' => 'string', 'description' => 'customer / supplier name as the user said it'],
            'branch' => ['type' => 'integer', 'description' => 'tbl_branch.id; 0 = the party\'s branch / the user\'s branch'],
            'date' => ['type' => 'string', 'description' => 'YYYY-MM-DD; "" = today'],
            'memo' => ['type' => 'string'],
            'reference' => ['type' => 'string', 'description' => 'reference / receipt number; "" = none'],
            'amount' => ['type' => 'number', 'description' => 'receive_money / pay_money: the amount in the party\'s currency; 0 for invoices'],
            'method' => ['type' => 'string', 'description' => 'receive / pay: cash | card | zelle | cheque | bank wire; "" = let the user choose'],
            'account' => ['type' => 'string', 'description' => 'receive / pay: the bank or cash account name; "" = let the user choose'],
            'cheque_number' => ['type' => 'string'],
            'cheque_date' => ['type' => 'string', 'description' => 'YYYY-MM-DD or ""'],
            'invoice_type' => ['type' => 'string', 'description' => 'sales_invoice: fix | unfix; "" = fix'],
            'salesman' => ['type' => 'string', 'description' => 'sales_invoice: salesman name; "" = the default salesman'],
            'lines' => [
                'type' => 'array',
                'description' => 'sales_invoice lines; [] for receive / pay',
                'items' => [
                    'type' => 'object',
                    'properties' => [
                        'barcode' => ['type' => 'string', 'description' => 'barcode of an in-stock piece, or ""'],
                        'item_code' => ['type' => 'string', 'description' => 'non-barcoded item code, or ""'],
                        'quantity' => ['type' => 'number', 'description' => 'non-barcoded: pieces; 0 for barcodes'],
                        'gross_g' => ['type' => 'number', 'description' => 'non-barcoded: gross weight in g; 0 for barcodes'],
                        'price' => ['type' => 'number', 'description' => 'the selling price before VAT the user said for this line, else 0 (the salesperson types it; never work one out)'],
                    ],
                    'required' => ['barcode', 'item_code', 'quantity', 'gross_g', 'price'],
                    'additionalProperties' => false,
                ],
            ],
        ];
    }

    /** It writes its own tbl_ai_draft row only — never company data (the reads it makes are plain lookups). */
    public function readOnly(): bool
    {
        return false;
    }

    public function status(array $input): string
    {
        return 'Preparing a draft for you to review…';
    }

    public function run(array $input, ToolContext $context): string
    {
        $kind = (string) ($input['kind'] ?? '');
        if (! isset(AiDrafts::KINDS[$kind])) {
            throw new RuntimeException('kind must be one of: '.implode(', ', array_keys(AiDrafts::KINDS)).'.');
        }
        if (! AiDrafts::mayCreate($kind)) {
            throw new RuntimeException('This user\'s role may not create a '.mb_strtolower(AiDrafts::KINDS[$kind][0]).' (permission '.AiDrafts::KINDS[$kind][1].'). Tell the user to ask an admin.');
        }

        [$party, $branch] = $this->party((string) ($input['party'] ?? ''), $context->branch(((int) ($input['branch'] ?? 0)) ?: null));
        $date = filled($input['date'] ?? '') ? $context->period($input['date'], $input['date'])[0] : date('Y-m-d');
        $notes = [];

        if ($kind === 'sales_invoice') {
            [$payload, $summary] = $this->invoice($input, $party, $branch, $date, $notes);
        } else {
            [$payload, $summary] = $this->money($kind, $input, $party, $branch, $date, $notes);
        }

        $card = AiDrafts::create($kind, $branch, $summary, $payload, $context->conversationId);
        $context->drafts[] = $card;

        return 'Draft prepared (nothing saved): '.$summary.'.'
            .($notes !== [] ? "\nLeft for the user to complete in the form: ".implode('; ', $notes).'.' : '')
            ."\nThe user now sees a \"Review & save\" card: the form opens filled in and they save it themselves. Tell them that, and what is still to complete.";
    }

    /** @return array{0: object, 1: int} the party row and the branch of the document */
    private function party(string $name, ?int $branch): array
    {
        $name = trim($name);
        if ($name === '') {
            throw new RuntimeException('Which customer / supplier? Ask the user for the party name.');
        }

        $query = fn () => DB::table('tbl_party')->when($branch !== null, fn ($q) => $q->where('branch', $branch));
        $exact = $query()->whereRaw('LOWER(party_name) = ?', [mb_strtolower($name)])->get(['id', 'party_name', 'branch', 'currency']);
        $found = $exact->isNotEmpty() ? $exact : $query()->where('party_name', 'like', '%'.str_replace(['%', '_'], ['\%', '\_'], $name).'%')->limit(9)->get(['id', 'party_name', 'branch', 'currency']);

        if ($found->isEmpty()) {
            throw new RuntimeException("No party matches \"$name\"".($branch !== null ? ' in branch '.fetchbranchname($branch) : '').'. Ask the user for the exact name, or to add the party first.');
        }
        if ($found->count() > 1) {
            throw new RuntimeException("\"$name\" matches several parties: ".$found->take(8)->map(fn ($p) => $p->party_name.' ('.fetchbranchname($p->branch).')')->implode('; ').'. Ask the user which one.');
        }

        $party = $found->first();

        return [$party, $branch ?? (int) $party->branch];
    }

    private function money(string $kind, array $input, object $party, int $branch, string $date, array &$notes): array
    {
        $amount = round((float) ($input['amount'] ?? 0), 6);
        $currency = (int) fetchpartycurrency($party->id);

        $method = null;
        $said = mb_strtolower(trim((string) ($input['method'] ?? '')));
        foreach (self::METHODS as $word => $id) {
            if ($said !== '' && str_contains($said, $word)) {
                $method = $id;
                break;
            }
        }
        if ($method === null) {
            $notes[] = 'the payment method';
        }

        $account = null;
        $accountName = trim((string) ($input['account'] ?? ''));
        $accounts = DB::table('tbl_account')->whereNotIn('type', [2, 3, 4, Account::SHAREHOLDERS])->where('branch', $branch)->where('currency', $currency)->get(['id', 'name']);
        if ($accountName !== '') {
            $match = $accounts->filter(fn ($a) => mb_strtolower($a->name) === mb_strtolower($accountName));
            if ($match->isEmpty()) {
                $match = $accounts->filter(fn ($a) => str_contains(mb_strtolower($a->name), mb_strtolower($accountName)));
            }
            if ($match->count() === 1) {
                $account = (int) $match->first()->id;
            } else {
                $notes[] = 'the bank / cash account ("'.$accountName.'" '.($match->isEmpty() ? 'matches none' : 'matches several').' of: '.$accounts->pluck('name')->implode(', ').')';
            }
        } elseif ($accounts->count() === 1 && $method === 1) {
            $account = (int) $accounts->first()->id; // the branch's only account in that currency, for cash
        } else {
            $notes[] = 'the bank / cash account';
        }
        if ($amount <= 0) {
            $notes[] = 'the amount';
        }

        $payload = [
            'branch' => $branch,
            'type' => $kind === 'receive_money' ? 2 : 1,
            'method' => $method,
            'date' => $date,
            'party' => (int) $party->id,
            'currency' => $currency,
            'bank_account' => $account,
            'amount' => $amount > 0 ? $amount : null,
            'memo' => mb_substr((string) ($input['memo'] ?? ''), 0, 500),
            'transactionrefnumber' => mb_substr((string) ($input['reference'] ?? ''), 0, 200),
            'chequenumber' => $method === 4 ? mb_substr((string) ($input['cheque_number'] ?? ''), 0, 200) : '',
            'chequedate' => $method === 4 && filled($input['cheque_date'] ?? '') ? (string) $input['cheque_date'] : null,
        ];

        $summary = ($kind === 'receive_money' ? 'Receive ' : 'Pay ')
            .($amount > 0 ? number_format($amount, 2).' '.fetchcurrencyabb($currency) : '(amount to enter)')
            .($kind === 'receive_money' ? ' from ' : ' to ').$party->party_name
            .($method !== null ? ' by '.(LegacyOptions::METHODS[$method] ?? '') : '')
            .($account !== null ? ' into / from '.DB::table('tbl_account')->where('id', $account)->value('name') : '')
            .', '.date('d/m/Y', strtotime($date));

        return [$payload, $summary];
    }

    private function invoice(array $input, object $party, int $branch, string $date, array &$notes): array
    {
        $lines = [];
        $labels = [];
        foreach (array_slice((array) ($input['lines'] ?? []), 0, 40) as $line) {
            $barcode = trim((string) ($line['barcode'] ?? ''));
            $code = trim((string) ($line['item_code'] ?? ''));
            $price = max(0, (float) ($line['price'] ?? 0));

            if ($barcode !== '') {
                $piece = LegacyOptions::availableBarcodeQuery($branch)->where('barcode', $barcode)->first(['id', 'barcode']);
                if ($piece === null) {
                    $notes[] = "barcode $barcode (not in stock in ".fetchbranchname($branch).')';

                    continue;
                }
                $lines[] = ['pid' => ItemPicker::encode(ItemPicker::BARCODE, $piece->id), 'price' => $price];
                $labels[] = 'barcode '.$piece->barcode.($price > 0 ? ' at '.number_format($price, 2).' before VAT' : ' (price to enter)');
            } elseif ($code !== '') {
                $item = DB::table('tbl_item')->where('item_code', $code)->where('barcodeable', 2)->first(['id', 'item_code']);
                if ($item === null) {
                    $notes[] = "item code $code (no non-barcoded item has it)";

                    continue;
                }
                $quantity = max(0, (float) ($line['quantity'] ?? 0));
                $gross = max(0, (float) ($line['gross_g'] ?? 0));
                $lines[] = ['pid' => ItemPicker::encode(ItemPicker::NONBARCODE, $item->id), 'quantity' => $quantity, 'gross_g' => $gross, 'price' => $price];
                $labels[] = $item->item_code.($gross > 0 ? ' '.$gross.' g' : '').($price > 0 ? ' at '.number_format($price, 2).' before VAT' : ' (price to enter)');
                if ($gross <= 0) {
                    $notes[] = 'the gross weight of '.$item->item_code;
                }
            }
        }
        if ($lines === []) {
            $notes[] = 'the items (scan or pick them in the form)';
        }

        $salesman = null;
        $salesmanName = trim((string) ($input['salesman'] ?? ''));
        if ($salesmanName !== '') {
            $match = DB::table('tbl_salesman')->where('active', 1)->where(fn ($q) => $q->where('branch', $branch)->orWhere('branch', 0))
                ->where('name', 'like', '%'.str_replace(['%', '_'], ['\%', '\_'], $salesmanName).'%')->pluck('id');
            if ($match->count() === 1) {
                $salesman = (int) $match->first();
            } else {
                $notes[] = 'the salesman ("'.$salesmanName.'" '.($match->isEmpty() ? 'not found' : 'matches several').')';
            }
        }

        $type = mb_strtolower(trim((string) ($input['invoice_type'] ?? ''))) === 'unfix' ? 1 : 2;

        $payload = [
            'branch' => $branch,
            'party' => (int) $party->id,
            'date' => $date,
            'salesman' => $salesman,
            'invoicetype' => $type,
            'invoicerefnumber' => mb_substr((string) ($input['reference'] ?? ''), 0, 200),
            'memo' => mb_substr((string) ($input['memo'] ?? ''), 0, 1000),
            'lines' => $lines,
        ];

        $summary = 'Sales invoice ('.($type === 2 ? 'Fix' : 'Unfix').') for '.$party->party_name.', '.date('d/m/Y', strtotime($date))
            .($labels !== [] ? ': '.implode(', ', array_slice($labels, 0, 6)).(count($labels) > 6 ? ' …' : '') : '');

        return [$payload, $summary];
    }
}
