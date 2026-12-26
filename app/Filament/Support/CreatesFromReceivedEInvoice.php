<?php

namespace App\Filament\Support;

use App\Services\EInvoice\Inbound\InboundMatcher;
use App\Support\EInvoiceReceivedForm;
use App\Support\EInvoiceReceivedUi;
use Illuminate\Contracts\Support\Htmlable;
use Illuminate\Support\Facades\Blade;
use Illuminate\Support\HtmlString;
use Livewire\Attributes\Locked;

/**
 * E-invoicing W3: a panel create page opened from a received e-invoice (?einvoice_inbound=ID, VAT Filing › Received
 * e-invoices › Create). The header is filled in after the form's own defaults (afterFill: party — in the form's
 * branch —, its currency and rate, date, supplier / customer ref, due date, memo / reason details, original
 * document), the banner "Creating from received e-invoice …" is the subheading, and after the record is created
 * (afterCreate, inside the page's transaction) it is linked to the received document
 * (EInvoiceReceivedUi::linkAfterSave). The lines are the user's.
 *
 * A page sets receivedEInvoiceType() and may map the fields with receivedEInvoiceState().
 */
trait CreatesFromReceivedEInvoice
{
    /** The received document this form was opened from (kept across Livewire requests). */
    #[Locked]
    public ?int $einvoiceInbound = null;

    /** [inbound id, prefill] of this request. */
    protected ?array $receivedEInvoiceMemo = null;

    /** The PostedDocument type the page creates (bill, expense, purchasereturn, invoice, salesreturn). */
    abstract protected static function receivedEInvoiceType(): string;

    /** The prefill while the page can still use it (memoised per request). */
    public function receivedEInvoicePrefill(): ?array
    {
        if ($this->einvoiceInbound === null) {
            return null;
        }
        if ($this->receivedEInvoiceMemo === null || $this->receivedEInvoiceMemo[0] !== $this->einvoiceInbound) {
            $this->receivedEInvoiceMemo = [$this->einvoiceInbound, EInvoiceReceivedUi::prefillFor($this->einvoiceInbound, static::receivedEInvoiceType())];
        }

        return $this->receivedEInvoiceMemo[1];
    }

    /** CreateRecord::fillForm() hook: the received document's header on top of the defaults (mount only). */
    protected function afterFill(): void
    {
        $id = (int) request()->query(EInvoiceReceivedUi::PARAM);
        if ($id <= 0 || EInvoiceReceivedUi::prefillFor($id, static::receivedEInvoiceType()) === null) {
            return;
        }
        $this->einvoiceInbound = $id;
        $prefill = $this->receivedEInvoicePrefill();
        $state = $this->form->getRawState();
        $this->form->fill($this->receivedEInvoiceState($prefill, $state));
    }

    /** The form state with the received header (override for other field names). */
    protected function receivedEInvoiceState(array $prefill, array $state): array
    {
        $fields = $prefill['type_fields'] ?? [];
        $party = EInvoiceReceivedForm::partyForBranch($prefill['party_id'] ?? null, $state['branch'] ?? null);
        if ($party !== null) {
            [$currency, $rate] = EInvoiceReceivedForm::currencyAndRate($party, $prefill);
            $state['party'] = $party;
            if (array_key_exists('currency', $state)) {
                $state['currency'] = $currency;
            }
            if (array_key_exists('exchangerate', $state)) {
                $state['exchangerate'] = $rate;
            }
        }
        if (! empty($fields['date'])) {
            $state['date'] = $fields['date'];
        }
        // the memo of a sales invoice is printed on it ("Message on invoice"): only the expense's memo is filled
        $keys = ['billrefnumber', 'purchasereturnrefnumber', 'invoicerefnumber', 'salesreturnrefnumber', 'reason_details', 'due_date'];
        if (static::receivedEInvoiceType() === 'expense') {
            $keys[] = 'memo';
        }
        foreach ($keys as $key) {
            if (array_key_exists($key, $fields) && $fields[$key] !== null && $fields[$key] !== '' && array_key_exists($key, $state)) {
                $state[$key] = $fields[$key];
            }
        }
        foreach (['original_bill_id', 'original_invoice_id'] as $key) {
            if (! empty($fields[$key]) && array_key_exists($key, $state) && $party !== null) {
                $state[$key] = (int) $fields[$key];
            }
        }

        return $state;
    }

    /** The banner above the form. */
    public function getSubheading(): string|Htmlable|null
    {
        $prefill = $this->receivedEInvoicePrefill();
        if ($prefill === null) {
            return parent::getSubheading();
        }
        $known = EInvoiceReceivedForm::partyForBranch($prefill['party_id'] ?? null, $this->data['branch'] ?? null) !== null;

        return new HtmlString(Blade::render(
            '<span class="ej-einvoice-received-banner" style="display:inline-flex;gap:.5rem;align-items:center;flex-wrap:wrap">'
            .'<x-filament::badge color="info" icon="heroicon-o-arrow-down-tray">{{ $banner }}</x-filament::badge>'
            .'<span style="font-size:.85em">The header is filled in from the e-invoice; enter the lines as usual. Saving links it to the received e-invoice.'
            .'@unless ($known) <b>{{ $missing }}</b>@endunless</span></span>',
            ['banner' => $prefill['banner'], 'known' => $known, 'missing' => static::receivedEInvoiceType() === 'expense'
                ? EInvoiceReceivedForm::CHEQUE_WITHOUT_SUPPLIER
                : 'Choose the '.InboundMatcher::partyWord($prefill['kind']).'.'],
        ));
    }

    /** CreateRecord hook, inside the save transaction: link the new record. */
    protected function afterCreate(): void
    {
        if ($this->einvoiceInbound !== null && $this->getRecord() !== null) {
            EInvoiceReceivedForm::panelLinked($this->einvoiceInbound, static::receivedEInvoiceType(), (int) $this->getRecord()->getKey());
        }
    }
}
