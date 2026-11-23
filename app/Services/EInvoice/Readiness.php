<?php

namespace App\Services\EInvoice;

use App\Support\ClosingDate;
use App\Support\EInvoiceCodes;
use App\Support\EInvoiceSettings;
use App\Support\PartyEInvoice;
use App\Support\PartyTax;
use App\Support\PostedDocument;
use Illuminate\Support\Facades\DB;

/**
 * E-invoicing W0 "data readiness": would this document go out as an e-invoice, and is everything it needs
 * there? Provider-neutral: the checks are the PINT-AE rules (https://docs.peppol.eu/poac/ae/pint-ae/), and
 * what only one provider needs or does is listed separately (PROVIDER_CHECKS, PROVIDER_NOTES) so another
 * provider can drop it.
 *
 * What is sent (sendTarget()), for a document in the register (dated from the start date, with VAT):
 *  SALES (we are the seller)
 *  - a sales invoice / sales debit note (MSDN) / credit note (sales return) to a BUSINESS — the buyer has a
 *    TRN — as a tax invoice / tax debit note (referencing the original invoice) / tax credit note (phase 1
 *    of the UAE mandate is B2B);
 *  - the same to a walk-in customer (no TRN) only when Settings › Tax › E-invoicing "send walk-in (B2C)
 *    sales as reporting-only" is on, as reporting-only; otherwise not sent.
 *  PURCHASES (the supplier is the seller)
 *  - a purchase bill / expense from a supplier whose SELF-BILLING AGREEMENT (tbl_party.self_billing_ref /
 *    _from / _to, App\Support\PartyTax::hasSelfBilling()) covers its date: a self-billed invoice (UNCL1001
 *    389) that we issue for the supplier; a purchase return from such a supplier: a self-billed credit note
 *    (261) referencing the original bill. Both follow the PINT-AE self-billing specification
 *    (urn:peppol:pint:selfbilling-1@ae-1 / urn:peppol:bis:selfbilling, rules ALIGNED-IBRP-001-AE / -002-AE,
 *    https://docs.peppol.eu/poac/ae/pint-ae/trn-invoice/rule/PINT-jurisdiction-aligned-rules/).
 *  - without an agreement nothing is sent: the supplier issues the invoice / credit note and we receive it
 *    (sending it as well would count the VAT twice).
 *
 * check() lists what to fix, in words (empty = ready). It does NOT block posting (W1 will make Post check →
 * send → lock).
 */
class Readiness
{
    public const INVOICE = 'invoice';

    public const DEBIT_NOTE = 'debit_note';

    public const CREDIT_NOTE = 'credit_note';

    public const REPORTING_ONLY = 'reporting_only';

    public const SELF_BILLED_INVOICE = 'self_billed_invoice';

    public const SELF_BILLED_CREDIT_NOTE = 'self_billed_credit_note';

    /** sendTarget() => the "Sent as" column / badge. */
    public const TARGET_LABELS = [
        self::INVOICE => 'Tax invoice',
        self::DEBIT_NOTE => 'Tax debit note',
        self::CREDIT_NOTE => 'Tax credit note',
        self::REPORTING_ONLY => 'Reporting only (walk-in)',
        self::SELF_BILLED_INVOICE => 'Self-billed invoice',
        self::SELF_BILLED_CREDIT_NOTE => 'Self-billed credit note',
    ];

    /** The targets we issue for the supplier (it is the seller). */
    public const SELF_BILLED = [self::SELF_BILLED_INVOICE, self::SELF_BILLED_CREDIT_NOTE];

    /** Why a document is not sent (sendTarget() null). */
    public const NOT_SENT_RECEIVED = 'Received from supplier';

    public const NOT_SENT_SUPPLIER_CREDIT = 'Supplier issues the credit note';

    public const NOT_SENT_WALK_IN = 'Walk-in — not sent';

    /**
     * provider => the checks only that provider needs (PINT-AE does not):
     *  - due_date_always: the Wafeq API requires `due_date` on every invoice (also the self-billed one, whose
     *    body is the invoice body); PINT-AE IBR-127-AE only when an amount is due
     *    (https://wafeq-e-invoicing-asp.readme.io/reference/send_invoice_api_v1_invoices_post).
     */
    public const PROVIDER_CHECKS = [
        'wafeq' => ['due_date_always'],
    ];

    /**
     * provider => target => how that provider sends it, where it differs from the standard (shown next to
     * "Sent as"; not something to fix):
     *  - Wafeq has /invoices, /credit-notes and /self-billing/* endpoints but no debit-note endpoint or type
     *    code, so a debit note goes as a tax invoice referencing the original until Wafeq offers one
     *    (https://wafeq-e-invoicing-asp.readme.io/docs/ "document types" and /reference/ send_*);
     *  - its self-billing endpoints (POST /self-billing/invoices, /self-billing/credit-notes) require the
     *    supplier (`supplier.id`, the Peppol ID) to be registered on Peppol, which only the provider can
     *    check (https://wafeq-e-invoicing-asp.readme.io/reference/ send_self_billed_invoice).
     */
    public const PROVIDER_NOTES = [
        'wafeq' => [
            self::DEBIT_NOTE => 'no debit-note type — sent as a tax invoice referencing the original invoice.',
            self::SELF_BILLED_INVOICE => 'the supplier must be registered on Peppol (checked when sent).',
            self::SELF_BILLED_CREDIT_NOTE => 'the supplier must be registered on Peppol (checked when sent).',
        ],
    ];

    public const PROVIDER_NAMES = ['wafeq' => 'Wafeq'];

    public static function provider(): string
    {
        return strtolower((string) config('einvoice.provider', 'wafeq'));
    }

    public static function providerName(): string
    {
        $provider = self::provider();

        return self::PROVIDER_NAMES[$provider] ?? ucfirst($provider);
    }

    /** "Wafeq: no debit-note type — …" for a target the configured provider handles its own way, or null. */
    public static function providerNote(?string $target): ?string
    {
        $note = $target !== null ? (self::PROVIDER_NOTES[self::provider()][$target] ?? null) : null;

        return $note !== null ? self::providerName().': '.$note : null;
    }

    // ---- what is sent ---------------------------------------------------------------------------

    /**
     * One of the target constants, or null when the document is not sent (see the class comment;
     * notSentReason() says why).
     *
     * @param  object  $row  the header row (tbl_invoice, tbl_bill, ...)
     */
    public static function sendTarget(string $type, object $row): ?string
    {
        $row = method_exists($row, 'getAttributes') ? (object) $row->getAttributes() : $row;
        $type = PostedDocument::typeOfRow($type, $row);

        switch ($type) {
            case PostedDocument::INVOICE:
            case PostedDocument::DEBIT_NOTE:
            case PostedDocument::SALES_RETURN:
                if (PartyEInvoice::isBusiness(self::party($row, $type) ?? [])) {
                    return match ($type) {
                        PostedDocument::INVOICE => self::INVOICE,
                        PostedDocument::DEBIT_NOTE => self::DEBIT_NOTE,
                        default => self::CREDIT_NOTE,
                    };
                }

                return EInvoiceSettings::sendB2c() ? self::REPORTING_ONLY : null;
            case PostedDocument::BILL:
            case PostedDocument::EXPENSE:
                return self::selfBilled($type, $row) ? self::SELF_BILLED_INVOICE : null;
            case PostedDocument::PURCHASE_RETURN:
                return self::selfBilled($type, $row) ? self::SELF_BILLED_CREDIT_NOTE : null;
        }

        return null;
    }

    /** Why sendTarget() is null: "Received from supplier" / "Supplier issues the credit note" / "Walk-in — not sent". */
    public static function notSentReason(string $type, object $row): ?string
    {
        $row = method_exists($row, 'getAttributes') ? (object) $row->getAttributes() : $row;
        $type = PostedDocument::typeOfRow($type, $row);
        if (self::sendTarget($type, $row) !== null) {
            return null;
        }

        return match ($type) {
            PostedDocument::BILL, PostedDocument::EXPENSE => self::NOT_SENT_RECEIVED,
            PostedDocument::PURCHASE_RETURN => self::NOT_SENT_SUPPLIER_CREDIT,
            default => self::NOT_SENT_WALK_IN,
        };
    }

    /** The "Sent as" text: the target's label, or why it is not sent. */
    public static function targetLabel(string $type, object $row): string
    {
        $target = self::sendTarget($type, $row);

        return $target !== null ? self::TARGET_LABELS[$target] : (string) self::notSentReason($type, $row);
    }

    /** Does the supplier's self-billing agreement cover the purchase document's date? */
    public static function selfBilled(string $type, object $row): bool
    {
        $party = self::party($row, $type);
        $date = ClosingDate::ymd($row->date ?? null);

        return $party !== null && $date !== null && PartyTax::hasSelfBilling($party, $date);
    }

    // ---- the checks -----------------------------------------------------------------------------

    /**
     * What keeps the document from being sent, in words (empty = ready, or not sent at all): the PINT-AE
     * checks, then those of the configured provider (prefixed with its name).
     *
     * @return list<string>
     */
    public static function check(string $type, int $id): array
    {
        $row = PostedDocument::row($type, $id);
        if ($row === null) {
            return [];
        }
        $target = self::sendTarget($type, $row);
        if ($target === null) {
            return [];
        }
        $type = PostedDocument::typeOfRow($type, $row);

        return array_merge(self::standardChecks($type, $row, $target), self::providerChecks($type, $row, $target));
    }

    /**
     * The PINT-AE checks (rule IDs from https://docs.peppol.eu/poac/ae/pint-ae/trn-invoice/rule/PINT-jurisdiction-aligned-rules/).
     *
     * @return list<string>
     */
    public static function standardChecks(string $type, object $row, string $target): array
    {
        $messages = [];
        $party = self::party($row, $type);
        $selfBilled = in_array($target, self::SELF_BILLED, true);

        if ($selfBilled) {
            // the supplier is the seller of a self-billed document (IBG-04): TRN IBR-132/134-AE, Peppol ID
            // IBR-150-AE, address IBR-143/128-AE, legal registration IBR-181/172-AE (PartyEInvoice::missingAsSupplier())
            if ($party === null) {
                $messages[] = 'The document has no supplier.';
            } elseif (($missing = PartyEInvoice::missingAsSupplier($party)) !== []) {
                $messages[] = 'Supplier '.trim((string) $party->party_name).' is missing '.implode(', ', $missing).' (edit the party).';
            }
        } elseif ($party === null) {
            // the buyer (IBT-044…IBT-055, IBR-128/149/101/010-AE) — a walk-in buyer's identification is the
            // provider's (reporting only)
            $messages[] = 'The document has no customer.';
        } elseif ($target !== self::REPORTING_ONLY && ($missing = PartyEInvoice::missing($party)) !== []) {
            $messages[] = 'Customer '.trim((string) $party->party_name).' is missing '.implode(', ', $missing).' (edit the party).';
        }

        // the lines: a VAT category each (IBT-151); reverse charge needs the GTIN (IBR-174-AE); exempt needs
        // an exemption reason (AE-Exempt). An expense's OS (out of scope) lines are not part of the supply
        // the supplier makes under VAT: they stay off the self-billed invoice.
        [, $lines, $key] = PostedDocument::TYPES[$type];
        $codes = DB::table($lines)->where($key, (int) $row->id)->orderBy('id')->pluck('vat_code')->all();
        if ($codes === []) {
            $messages[] = 'The document has no lines.';
        } elseif ($type === PostedDocument::EXPENSE && array_filter($codes, fn ($c) => strtoupper(trim((string) $c)) !== 'OS') === []) {
            $messages[] = 'The expense has no VAT line (every line is out of scope, OS).';
        }
        foreach ($codes as $i => $code) {
            $code = strtoupper(trim((string) $code));
            $n = $i + 1;
            if ($type === PostedDocument::EXPENSE && $code === 'OS') {
                continue;
            }
            if ($code === '') {
                $messages[] = 'Line '.$n.' has no tax code (open and save the document to stamp it).';
            } elseif (! isset(EInvoiceCodes::TAX_CATEGORIES[$code])) {
                $messages[] = 'Line '.$n.': tax code '.$code.' has no e-invoice VAT category.';
            } elseif ($code === 'RC') {
                $messages[] = 'Line '.$n.' is reverse charge: an e-invoice needs the item\'s GTIN (IBR-174-AE), which items do not hold yet.';
            } elseif ($code === 'EX') {
                $messages[] = 'Line '.$n.' is exempt: an e-invoice needs an exemption reason code, which is not supported yet.';
            }
        }

        // the settings: unit codes (IBT-130) of item lines (an expense line is an amount, not goods)
        if ($type !== PostedDocument::EXPENSE) {
            foreach (EInvoiceSettings::units() as $column => $unit) {
                if (! isset(EInvoiceCodes::UNIT_CODES[$unit])) {
                    $messages[] = 'Settings › Tax › E-invoicing: choose the unit code of '.strtolower(EInvoiceSettings::UNITS[$column]).'.';
                }
            }
        }

        if ($type === PostedDocument::INVOICE || $type === PostedDocument::DEBIT_NOTE) {
            // payment means (IBR-191-AE) and the IBAN with a credit transfer (IBR-192-AE). Not on a self-billed
            // invoice: there the payee is the supplier, whose account we do not hold (decided in W1).
            $means = EInvoiceSettings::paymentMeans();
            if (! isset(EInvoiceCodes::PAYMENT_MEANS[$means])) {
                $messages[] = 'Settings › Tax › E-invoicing: choose the payment means.';
            } elseif (EInvoiceSettings::needsIban($means) && EInvoiceSettings::iban() === '') {
                $messages[] = 'Settings › Tax › E-invoicing: enter the shop\'s IBAN (payment means 30, credit transfer, needs it).';
            }
            // the due date (IBT-009) is not before the invoice date
            $due = EInvoiceSettings::parseDate($row->due_date ?? null);
            if ($due !== null && $due < substr((string) $row->date, 0, 10)) {
                $messages[] = 'The due date is before the invoice date.';
            }
        }

        if ($type === PostedDocument::DEBIT_NOTE) {
            // a tax debit note references the tax invoice it adjusts (preceding invoice reference, IBG-03)
            $original = (int) ($row->debit_note_of ?? 0);
            if ($original <= 0 || ! DB::table('tbl_invoice')->where('id', $original)->exists()) {
                $messages[] = 'The debit note\'s original invoice no longer exists.';
            }
        }

        if ($type === PostedDocument::SALES_RETURN) {
            // the credit note reason (IBR-158-AE, IBR-001-AE) and the invoice it corrects (IBR-055-AE)
            $reason = (string) ($row->credit_note_reason_code ?? '');
            if ($reason === '') {
                $messages[] = 'Choose the credit note reason code (edit the sales return).';
            } elseif (! isset(EInvoiceCodes::CREDIT_NOTE_REASONS[$reason])) {
                $messages[] = 'The credit note reason code '.$reason.' is not a valid code.';
            }
            if ($reason !== EInvoiceCodes::VOLUME_DISCOUNT && (int) ($row->original_invoice_id ?? 0) <= 0) {
                $messages[] = 'Choose the original invoice the credit note corrects.';
            }
        }

        if ($type === PostedDocument::PURCHASE_RETURN && $target === self::SELF_BILLED_CREDIT_NOTE) {
            // the credit note reason (IBR-158-AE, IBR-001-AE), as on a sales return's credit note
            $reason = (string) ($row->credit_note_reason_code ?? '');
            if ($reason === '') {
                $messages[] = 'Choose the credit note reason code (edit the purchase return).';
            } elseif (! isset(EInvoiceCodes::CREDIT_NOTE_REASONS[$reason])) {
                $messages[] = 'The credit note reason code '.$reason.' is not a valid code.';
            }
            // the self-billed credit note references the self-billed invoice it corrects (IBG-03, as IBR-055-AE
            // asks of a credit note; a volume discount, VD, credits no single bill)
            $billId = (int) ($row->original_bill_id ?? 0);
            $bill = $billId > 0 ? DB::table('tbl_bill')->where('id', $billId)->first() : null;
            if ($bill === null) {
                if ($reason !== EInvoiceCodes::VOLUME_DISCOUNT) {
                    $messages[] = 'Choose the original bill the self-billed credit note corrects (edit the purchase return).';
                }
            } elseif (self::sendTarget(PostedDocument::BILL, $bill) !== self::SELF_BILLED_INVOICE) {
                $messages[] = 'The original bill '.$billId.' was not self-billed (the agreement did not cover its date): the supplier issues this credit note.';
            }
        }

        return $messages;
    }

    /**
     * The checks only the configured provider needs (PROVIDER_CHECKS), each prefixed with its name.
     *
     * @return list<string>
     */
    public static function providerChecks(string $type, object $row, string $target): array
    {
        $name = self::providerName();
        $messages = [];

        foreach (self::PROVIDER_CHECKS[self::provider()] ?? [] as $check) {
            $invoiceBody = in_array($type, [PostedDocument::INVOICE, PostedDocument::DEBIT_NOTE], true) || $target === self::SELF_BILLED_INVOICE;
            if ($check === 'due_date_always' && $invoiceBody && self::dueDate($row) === null) {
                $messages[] = $name.': the invoice needs a due date.';
            }
        }

        return $messages;
    }

    /** The invoice's due date (Y-m-d): the stored one, else its date + the payment terms (older rows, bills). */
    public static function dueDate(object $row): ?string
    {
        return EInvoiceSettings::parseDate($row->due_date ?? null) ?? EInvoiceSettings::defaultDueDate($row->date ?? null);
    }

    /** The register's "Not ready" for a row: [messages] (empty = ready / not sent). */
    public static function forRegisterRow(object $row): array
    {
        return self::check((string) $row->doc_type, (int) $row->doc_id);
    }

    /**
     * The party of a header row: the customer of a sale, the supplier of a purchase. An expense whose
     * header names no party takes the first line's.
     */
    protected static function party(object $row, ?string $type = null): ?object
    {
        $id = (int) ($row->party ?? 0);
        if ($id <= 0 && $type === PostedDocument::EXPENSE && (int) ($row->id ?? 0) > 0) {
            $id = (int) DB::table('tbl_expense')->where('expense_id', (int) $row->id)->where('party', '>', 0)->orderBy('id')->value('party');
        }

        return $id > 0 ? DB::table('tbl_party')->where('id', $id)->first() : null;
    }
}
