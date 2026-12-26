{{-- E-invoicing W3: a Classic create form opened from a received e-invoice (?einvoice_inbound=ID from VAT Filing ›
     Received e-invoices › Create). Shows "Creating from received e-invoice …", posts the id back (hidden
     einvoice_inbound: the controller links the saved document, App\Support\EInvoiceReceivedForm::classicLinked) and
     pre-fills the HEADER only — party (its change handler brings the currency and rate), date, supplier / customer
     ref, due date, memo, reason details, original document, and the document's rate when the party's currency is
     its currency. The lines are the user's. Include it inside the <form>:

     @include('partials.einvoice-received-banner', ['receivedPrefill' => $receivedPrefill ?? null, 'receivedType' => 'bill',
         'receivedBranch' => $branch, 'receivedRate' => '#exchangerateenterbill'])
--}}
@if (! empty($receivedPrefill))
  @php
    $ejrFields = $receivedPrefill['type_fields'] ?? [];
    $ejrParty = \App\Support\EInvoiceReceivedForm::partyForBranch($receivedPrefill['party_id'] ?? null, $receivedBranch ?? null);
    [, $ejrRate] = \App\Support\EInvoiceReceivedForm::currencyAndRate($ejrParty, $receivedPrefill);
    // prefill key => the input of the Classic forms (same ids on every create page)
    $ejrMap = ($receivedMap ?? []) + [
        'billrefnumber' => '#billrefnumber', 'purchasereturnrefnumber' => '#purchasereturnrefnumber',
        'invoicerefnumber' => '#invoicerefnumber', 'salesreturnrefnumber' => '#salesreturnrefnumber',
        'memo' => '#memo', 'reason_details' => '#reasondetails',
    ];
    $ejrText = [];
    foreach ($ejrMap as $key => $selector) {
        if ($selector !== null && array_key_exists($key, $ejrFields) && $ejrFields[$key] !== null && $ejrFields[$key] !== '') {
            $ejrText[$selector] = (string) $ejrFields[$key];
        }
    }
    $ejrDates = array_filter([
        '#date' => \App\Support\EInvoiceReceivedForm::classicDate($ejrFields['date'] ?? ($receivedPrefill['date'] ?? null)),
        '#due_date' => array_key_exists('due_date', $ejrFields) ? \App\Support\EInvoiceReceivedForm::classicDate($ejrFields['due_date']) : '',
    ]);
    $ejrAfter = array_filter([
        'rate' => ($receivedRate ?? null) && $ejrParty !== null ? ['selector' => $receivedRate, 'value' => $ejrRate] : null,
        'original' => ! empty($ejrFields['original_bill_id'] ?? $ejrFields['original_invoice_id'] ?? null)
            ? (string) ($ejrFields['original_bill_id'] ?? $ejrFields['original_invoice_id']) : null,
    ]);
  @endphp
  <input type="hidden" name="{{ \App\Support\EInvoiceReceivedUi::PARAM }}" value="{{ (int) $receivedPrefill['inbound_id'] }}">
  <div class="alert alert-info ej-einvoice-received-banner" id="ejReceivedBanner" style="margin:.5rem 1rem">
    <i class="fas fa-file-import"></i> <strong>{{ $receivedPrefill['banner'] }}</strong>
    <div class="small">The header is filled in from the e-invoice; enter the lines as usual. When you save, this document is
      linked to the received e-invoice.
      @if ($ejrParty === null && ($receivedType ?? null) === 'expense')
        <b>{{ \App\Support\EInvoiceReceivedForm::CHEQUE_WITHOUT_SUPPLIER }}</b>
      @elseif ($ejrParty === null)
        <b>Choose the {{ \App\Services\EInvoice\Inbound\InboundMatcher::partyWord($receivedPrefill['kind']) }}</b>
        @if (! empty($receivedPrefill['new_party']))(not in your parties yet: add it from the Received e-invoices page first)@else(not listed in this branch)@endif.
      @endif
    </div>
  </div>
  @push('scripts')
  <script>
  // after every page script bound its handlers (window load runs after all ready handlers)
  $(window).on('load', function () {
    var banner = $('#ejReceivedBanner'), header = $('.content-wrapper .content-header').first();
    if (header.length) { banner.insertAfter(header); }
    var setValue = function (selector, value) {
      var el = $(selector);
      if (!el.length) { return; }
      var an = window.AutoNumeric && AutoNumeric.getAutoNumericElement(el[0]);
      if (an) { an.set(value); } else { el.val(value); }
      el.trigger('change');
    };
    $.each(@json($ejrDates), function (selector, value) {
      var el = $(selector);
      if (!el.length) { return; }
      if (el.data('datepicker')) { el.datepicker('update', value); } else { el.val(value); }
      el.trigger('change');
    });
    $.each(@json($ejrText), setValue);
    var after = @json($ejrAfter);
    var applyAfter = function () {
      if (after.rate) { setValue(after.rate.selector, after.rate.value); }
      if (after.original && $('#originaldocument option[value="' + after.original + '"]').length) { $('#originaldocument').val(after.original).trigger('change'); }
    };
    @if ($ejrParty !== null)
      var party = $('select.party, select#party').first();
      var listed = party.find('option[value="{{ $ejrParty }}"]').length > 0;
      if (listed) { party.val('{{ $ejrParty }}').trigger('change'); }
      // Enter Cheque does not ask for the party: it carries it in a hidden input
      if (listed || $('input#party').val() == '{{ $ejrParty }}') {
        // the party's handlers ask the server for its currency / rate / documents: apply ours once they answered
        if ($.active > 0) { $(document).one('ajaxStop', applyAfter); } else { applyAfter(); }
      }
    @endif
  });
  </script>
  @endpush
@endif
