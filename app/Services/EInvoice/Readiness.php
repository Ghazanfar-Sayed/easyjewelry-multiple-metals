<?php

namespace App\Services\EInvoice;

use App\Support\EInvoiceCodes;
use App\Support\EInvoiceSettings;
use App\Support\PartyEInvoice;
use App\Support\PostedDocument;
use Illuminate\Support\Facades\DB;

/**
 * E-invoicing W0 "data readiness": would this document go out as an e-invoice, and is everything it needs
 * there? Provider-neutral: the checks are the PINT-AE rules (https://docs.peppol.eu/poac/ae/pint-ae/), and
 * the few checks only one provider needs are listed separately (PROVIDER_CHECKS) so another provider can
 * drop them.
 *
 * What is sent (sendTarget()):
 *  - a sales invoice / credit note (sales return) to a BUSINESS — the buyer has a TRN — as an invoice /
 *    a credit note (phase 1 of the UAE mandate is B2B);
 *  - the same to a walk-in customer (no TRN) only when Settings › Tax › E-invoicing "send walk-in (B2C)
 *    sales as reporting-only" is on, as reporting-only;
 *  - nothing for purchase bills, expenses and purchase returns (the supplier issues those e-invoices: we
 *    receive them) and, for now, sales debit notes (the provider has no debit-note type yet).
 *
 * check() lists what to fix, in words (empty = ready). It does NOT block posting (W1 will make Post check →
 * send → lock).
 */
class Readiness
{
    public const INVOICE = 'invoice';

    public const CREDIT_NOTE = 'credit_note';

    public const REPORTING_ONLY = 'reporting_only';

    /** sendTarget() => the "Sent as" column / badge. */
    public const TARGET_LABELS = [
        self::INVOICE => 'Tax invoice',
        self::CREDIT_NOTE => 'Tax credit note',
        self::REPORTING_ONLY => 'Reporting only (walk-in)',
    ];

    /** Why a document is not sent (sendTarget() null). */
    public const NOT_SENT_RECEIVED = 'Received from supplier';

    public const NOT_SENT_WALK_IN = 'Walk-in — not sent';

    public const NOT_SENT_DEBIT_NOTE = 'Debit note — waiting for the provider';

    /**
     * provider => the checks only that provider needs (PINT-AE does not):
     *  - due_date_always: the Wafeq API requires `due_date` on every invoice; PINT-AE IBR-127-AE only when an
     *    amount is due (https://wafeq-e-invoicing-asp.readme.io/reference/send_invoice_api_v1_invoices_post).
     */
    public const PROVIDER_CHECKS = [
        'wafeq' => ['due_date_always'],
    ];

    public const PROVIDER_NAMES = ['wafeq' => 'Wafeq'];

    public static function provider(): string
    {
        return strtolower((string) config('einvoice.provider', 'wafeq'));
    }

    // ---- what is sent ---------------------------------------------------------------------------

    /**
     * 'invoice' | 'credit_note' | 'reporting_only', or null when the document is not sent (see the class
     * comment; notSentReason() says why).
     *
     * @param  object  $row  the header row (tbl_invoice, tbl_sales_return, ...)
     */
    public static function sendTarget(string $type, object $row): ?string
    {
        $row = method_exists($row, 'getAttributes') ? (object) $row->getAttributes() : $row;
        $type = PostedDocument::typeOfRow($type, $row);
        if (! in_array($type, [PostedDocument::INVOICE, PostedDocument::SALES_RETURN], true)) {
            return null;
        }
        if (PartyEInvoice::isBusiness(self::party($row) ?? [])) {
            return $type === PostedDocument::INVOICE ? self::INVOICE : self::CREDIT_NOTE;
        }

        return EInvoiceSettings::sendB2c() ? self::REPORTING_ONLY : null;
    }

    /** Why sendTarget() is null: "Received from supplier" / "Walk-in — not sent" / "Debit note — …". */
    public static function notSentReason(string $type, object $row): ?string
    {
        $row = method_exists($row, 'getAttributes') ? (object) $row->getAttributes() : $row;
        $type = PostedDocument::typeOfRow($type, $row);

        return match ($type) {
            PostedDocument::BILL, PostedDocument::EXPENSE, PostedDocument::PURCHASE_RETURN => self::NOT_SENT_RECEIVED,
            PostedDocument::DEBIT_NOTE => self::NOT_SENT_DEBIT_NOTE,
            default => self::sendTarget($type, $row) === null ? self::NOT_SENT_WALK_IN : null,
        };
    }

    /** The "Sent as" text: the target's label, or why it is not sent. */
    public static function targetLabel(string $type, object $row): string
    {
        $target = self::sendTarget($type, $row);

        return $target !== null ? self::TARGET_LABELS[$target] : (string) self::notSentReason($type, $row);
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
        $party = self::party($row);

        // the buyer (IBT-044…IBT-055, IBR-128/149/101/010-AE) — a walk-in buyer's identification is the
        // provider's (reporting only)
        if ($party === null) {
            $messages[] = 'The document has no customer.';
        } elseif ($target !== self::REPORTING_ONLY && ($missing = PartyEInvoice::missing($party)) !== []) {
            $messages[] = 'Customer '.trim((string) $party->party_name).' is missing '.implode(', ', $missing).' (edit the party).';
        }

        // the lines: a VAT category each (IBT-151); reverse charge needs the GTIN (IBR-174-AE); exempt needs
        // an exemption reason (AE-Exempt)
        [$lines, $key] = $type === PostedDocument::SALES_RETURN
            ? ['tbl_sales_return_details', 'salesreturn_id']
            : ['tbl_invoice_details', 'invoice_id'];
        $codes = DB::table($lines)->where($key, (int) $row->id)->orderBy('id')->pluck('vat_code')->all();
        if ($codes === []) {
            $messages[] = 'The document has no lines.';
        }
        foreach ($codes as $i => $code) {
            $code = strtoupper(trim((string) $code));
            $n = $i + 1;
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

        // the settings: unit codes (IBT-130)
        foreach (EInvoiceSettings::units() as $column => $unit) {
            if (! isset(EInvoiceCodes::UNIT_CODES[$unit])) {
                $messages[] = 'Settings › Tax › E-invoicing: choose the unit code of '.strtolower(EInvoiceSettings::UNITS[$column]).'.';
            }
        }

        if ($type === PostedDocument::INVOICE) {
            // payment means (IBR-191-AE) and the IBAN with a credit transfer (IBR-192-AE)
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

        return $messages;
    }

    /**
     * The checks only the configured provider needs (PROVIDER_CHECKS), each prefixed with its name.
     *
     * @return list<string>
     */
    public static function providerChecks(string $type, object $row, string $target): array
    {
        $provider = self::provider();
        $name = self::PROVIDER_NAMES[$provider] ?? ucfirst($provider);
        $messages = [];

        foreach (self::PROVIDER_CHECKS[$provider] ?? [] as $check) {
            if ($check === 'due_date_always' && $type === PostedDocument::INVOICE && self::dueDate($row) === null) {
                $messages[] = $name.': the invoice needs a due date.';
            }
        }

        return $messages;
    }

    /** The invoice's due date (Y-m-d): the stored one, else its date + the payment terms (older rows). */
    public static function dueDate(object $row): ?string
    {
        return EInvoiceSettings::parseDate($row->due_date ?? null) ?? EInvoiceSettings::defaultDueDate($row->date ?? null);
    }

    /** The register's "Not ready" for a row: [messages] (empty = ready / not sent). */
    public static function forRegisterRow(object $row): array
    {
        return self::check((string) $row->doc_type, (int) $row->doc_id);
    }

    /** The party of a header row. */
    protected static function party(object $row): ?object
    {
        $id = (int) ($row->party ?? 0);

        return $id > 0 ? DB::table('tbl_party')->where('id', $id)->first() : null;
    }
}
