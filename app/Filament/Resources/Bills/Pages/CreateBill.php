<?php

namespace App\Filament\Resources\Bills\Pages;

use App\Filament\Pages\Barcodes\PrintBatch;
use App\Filament\Resources\Bills\BillResource;
use App\Filament\Resources\Bills\Schemas\BillForm;
use App\Filament\Resources\Bills\Support\BillWriter;
use App\Filament\Resources\Invoices\Support\ShowsPartyBalance;
use App\Filament\Support\BillItemPicker;
use App\Filament\Support\BillMath;
use App\Filament\Support\ChoosesBranchFirst;
use App\Filament\Support\CreatesFromReceivedEInvoice;
use App\Filament\Support\GuardsClosingDateOnCreate;
use App\Models\Bill;
use App\Services\Ai\AiDrafts;
use App\Support\DocumentMetal;
use App\Support\HedgeVoucherMessage;
use App\Support\Legacy;
use App\Support\LegacyAccess;
use App\Support\Metal;
use Filament\Actions\Action;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\CreateRecord;
use Filament\Schemas\Schema;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\HtmlString;
use Illuminate\Support\Str;

/**
 * "Metal Purchases > Enter Bill" (legacy enterbill.php).
 *
 * The branch comes from ?branch= like the legacy sidebar link; a user whose own
 * branch is 0 picks it in the "Choose Branch" modal first, anyone else is locked to
 * their branch (validatepermission()).
 */
class CreateBill extends CreateRecord
{
    use ChoosesBranchFirst;
    use CreatesFromReceivedEInvoice; // e-invoicing W3: ?einvoice_inbound= (banner, header, linked on save)
    use GuardsClosingDateOnCreate;
    use ShowsPartyBalance;

    protected static string $resource = BillResource::class;

    /** The party balance widget (ShowsPartyBalance) calls a bill's party the supplier. */
    protected function partyBalanceRole(): string
    {
        return 'supplier';
    }

    protected static function receivedEInvoiceType(): string
    {
        return 'bill';
    }

    protected static ?string $title = 'Enter Bill';

    protected static string $variant = BillMath::RETAIL;

    protected static string $legacyPage = 'enterbill';

    public int|string|null $branch = null;

    /**
     * The bill's one metal (App\Support\DocumentMetal) from ?metal=: a metal the branch trades, the branch's
     * only metal, or null while it is still to be chosen ($billMetalNeeded). Saved as tbl_bill.metal_type_id
     * (BillWriter::create() checks it again, so a tampered value is refused there).
     */
    public ?int $billMetal = null;

    /** True while the branch trades several metals and ?metal= named none of them (the wizard asks). */
    public bool $billMetalNeeded = false;

    /** Set by handleRecordCreation: legacy redirected to the barcode page when piece rows were posted. */
    public int $createdBarcodes = 0;

    /** PORT-ERA ADDITION: the AI Assistant draft this form was opened with (?ai_draft=), linked on save. */
    public ?string $aiDraft = null;

    /** The draft's payload while the form is first filled (mount only). */
    protected ?array $aiDraftPayload = null;

    public static function canAccess(array $parameters = []): bool
    {
        return LegacyAccess::allows(static::$legacyPage);
    }

    public function mount(int|string|null $branch = null): void
    {
        $branch = $branch ?? request()->query('branch');
        $branch = ($branch === null || $branch === '' || (int) $branch === 0) ? null : (int) $branch;

        // PORT-ERA ADDITION: a purchase bill the AI Assistant read from a supplier's invoice
        // (App\Services\Ai\Tools\DraftPurchaseBill), on the page of its kind (wholesale / retail)
        $uuid = request()->query('ai_draft');
        $found = AiDrafts::find(is_string($uuid) ? $uuid : null, 'purchase_bill');
        if ($found !== null && ($found->payload['form'] ?? 'wholesale') === (static::$variant === BillMath::WHOLESALE ? 'wholesale' : 'retail')) {
            $this->aiDraftPayload = AiDrafts::open($uuid, ['purchase_bill']);
            $this->aiDraft = $uuid;
            $branch = (int) $this->aiDraftPayload['branch'];
        }

        if (Legacy::branch() !== 0) {
            // legacy validatepermission(): a branch user cannot open another branch's page
            validatepermission(Legacy::sessionBranch(), $branch ?? Legacy::branch());
            $branch = Legacy::branch();
        }

        $this->branch = $branch;
        $this->billMetal = DocumentMetal::resolve($branch, request()->query('metal'));
        $this->billMetalNeeded = DocumentMetal::needsChoosing($branch, request()->query('metal'));

        parent::mount();
    }

    protected function fillForm(): void
    {
        $this->callHook('beforeFill');

        $this->form->fill();

        if ($this->branch !== null) {
            $this->form->fill([
                ...$this->form->getRawState(),
                'branch' => $this->branch,
                'id' => BillForm::nextBillNumber($this->branch),
            ]);
        }

        if ($this->aiDraftPayload !== null) {
            $this->fillFromAiDraft($this->aiDraftPayload);
        }

        $this->callHook('afterFill');
    }

    /**
     * The supplier's invoice as the assistant read it, on top of the form's defaults. Every derived
     * figure (pure weight, unit making, metal value, VAT, totals) is then computed by BillMath
     * exactly as when a person types the line; the checks Laravel made against the printed figures
     * and anything left to complete are shown to the user, who saves the bill themselves.
     */
    protected function fillFromAiDraft(array $draft): void
    {
        $state = $this->form->getRawState();
        $balance = BillItemPicker::partyBalance($draft['party']);

        $state['party'] = (int) $draft['party'];
        $state['currency'] = $balance[3] ?? null;
        $state['exchangerate'] = $balance ? BillMath::r((float) $balance[5]) : 1;
        $state['date'] = $draft['date'];
        $state['billtype'] = (int) $draft['billtype'];
        $state['billtax'] = (int) $draft['billtax'];
        $state['billrefnumber'] = (string) ($draft['billrefnumber'] ?? '');
        if (! empty($draft['metalgrate'])) {
            // the rate printed on a fix invoice prices every line (the navbar karat rates are disconnected)
            $state['metalgrate'] = BillMath::r((float) $draft['metalgrate']);
            $state['metalozrate'] = BillMath::ozRateFromGramRate($state['metalgrate'], $state['metalexchangerate'] ?? 1);
            $state['karatrates'] = false;
        }

        $header = ['billtax' => $state['billtax'], 'metalozrate' => $state['metalozrate'] ?? 0, 'exchangerate' => $state['exchangerate'], 'karatrates' => (bool) ($state['karatrates'] ?? true)];
        $divide = BillForm::dividesMetalByExchangeRate(static::$variant, 'create');
        $details = [];
        foreach ((array) ($draft['lines'] ?? []) as $line) {
            $item = BillItemPicker::item($line['item_id'] ?? null);
            $quantity = (int) ($line['quantity'] ?? 0);
            $pieces = [];
            if ($item !== null && (int) $item->barcodeable === 1) {
                $weights = array_values((array) ($line['pieces'] ?? []));
                for ($i = 0; $i < $quantity; $i++) {
                    // one row per piece; a single piece carries the line's weight (as the form does)
                    $weight = $weights[$i] ?? ($quantity === 1 ? ($line['gweight'] ?? null) : null);
                    $pieces[(string) Str::uuid()] = ['dgweight' => $weight, 'dgweighttag' => $weight] + BillForm::blankPiece();
                }
            }
            $row = [
                'item_id' => $item?->id,
                'description' => (string) ($line['description'] ?? ''),
                'purity' => $line['purity'] ?? ($item !== null ? (float) $item->actual_purity : null),
                'quantity' => $quantity,
                'gweight' => $line['gweight'] ?? null,
                'totalmaking' => $line['totalmaking'] ?? null,
                'subtotal' => $line['subtotal'] ?? null,
                'taxable' => $item !== null ? (int) $item->taxable : null,
                'karat' => $item !== null ? (string) $item->karat : null,
                'barcodeable' => $item !== null ? (int) $item->barcodeable : null,
                'indetailsid' => null,
                'tid' => 0,
            ];
            $details[(string) Str::uuid()] = BillForm::computeLine($row, $header, static::$variant, $divide) + ['pieces' => $pieces];
        }
        if ($details !== []) {
            $state['details'] = $details;
        }

        $this->form->fill($state);
        // fill() rebuilds the repeater from its default row; the lines go into the state as they are
        if ($details !== []) {
            $this->data['details'] = $details;
        }

        $list = fn (array $items) => '<ul style="margin:.25rem 0 .5rem 1rem;list-style:disc">'.implode('', array_map(fn ($i) => '<li>'.e($i).'</li>', $items)).'</ul>';
        $body = 'Read from '.e($draft['source_name'] ?? 'the supplier\'s invoice').'. Check every line against the invoice, complete what is empty, then save. Nothing is saved until you do.'
            .(! empty($draft['checks']) ? '<br><b>Printed figures that do not agree:</b>'.$list($draft['checks']) : '')
            .(! empty($draft['notes']) ? '<b>Still to complete:</b>'.$list($draft['notes']) : '')
            .(! empty($draft['printed_total']) ? 'The invoice total is <b>'.e(BillMath::fmt((float) $draft['printed_total'], BillMath::amountAccuracy())).'</b>: compare it with the bill total.' : '');

        Notification::make()
            ->title('Filled in by the AI Assistant')
            ->body(new HtmlString($body))
            ->status(empty($draft['checks']) ? 'info' : 'warning')
            ->actions(! empty($draft['source_file']) ? [
                Action::make('aiSource')->label('Open the supplier\'s invoice')->url(url('/ai/files/'.$draft['source_file']), shouldOpenInNewTab: true),
            ] : [])
            ->persistent()
            ->send();
    }

    /** @return array<int, string> id => name of the metals the page's branch trades (DocumentMetal::choices()) */
    public function billMetalOptions(): array
    {
        return DocumentMetal::choices($this->branch);
    }

    /** "Gold", "Silver", … for the form; "-" while the metal is still to be chosen. */
    public function billMetalLabel(): string
    {
        return $this->billMetal === null ? '-' : DocumentMetal::label($this->billMetal);
    }

    /** ChoosesBranchFirst: the "Choose Branch" modal goes on to the metal cards (one metal per bill). */
    public function choosesMetal(): bool
    {
        return true;
    }

    protected function choiceMetal(): ?int
    {
        return $this->billMetal;
    }

    public function form(Schema $schema): Schema
    {
        return BillForm::configure($schema, static::$variant);
    }

    protected function mutateFormDataBeforeCreate(array $data): array
    {
        if (Legacy::branch() !== 0) {
            $data['branch'] = Legacy::branch();
        } elseif ($this->branch !== null) {
            // the branch is chosen with the metal in the modal and locked on the form (BillForm)
            $data['branch'] = (int) $this->branch;
        }
        validatepermission(Legacy::sessionBranch(), $data['branch'] ?? null);

        // App\Support\Metal: a branch only takes the items of the metals it trades
        Metal::assertTradedAt($data['branch'] ?? null, array_column((array) ($data['details'] ?? []), 'item_id'));

        // App\Support\DocumentMetal: the page's metal (null = BillWriter falls back to the branch's / the lines' one)
        $data['metal_type_id'] ??= $this->billMetal;

        return BillWriter::normalize($data, static::$variant, 'create');
    }

    protected function handleRecordCreation(array $data): Model
    {
        $result = DB::transaction(fn () => BillWriter::create($data, Legacy::userId()));
        AiDrafts::saved($this->aiDraft, 'tbl_bill', $result['id']);
        HedgeVoucherMessage::storeFromState('tbl_bill', $result['id'], $this->data); // only print_message

        $this->createdBarcodes = $result['barcodes'];

        return Bill::query()->findOrFail($result['id']);
    }

    protected function getCreatedNotification(): ?Notification
    {
        return Notification::make()->success()->title('Bill #'.$this->getRecord()->getKey().' saved');
    }

    /** Legacy: barcodeitemsshow when pieces were created, otherwise the bills list. */
    protected function getRedirectUrl(): string
    {
        if ($this->createdBarcodes > 0) {
            return PrintBatch::getUrl(['type' => BillWriter::IN_TYPE, 'id' => $this->getRecord()->getKey()]);
        }

        return $this->getResource()::getUrl('index');
    }

    public function canCreateAnother(): bool
    {
        return false;
    }
}
