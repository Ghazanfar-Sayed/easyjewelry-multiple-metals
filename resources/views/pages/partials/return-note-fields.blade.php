{{-- Credit Note (Metal Sales Return) / Debit Note (Metal Purchase Return) fields of the classic return
     pages — the "Credit Note" / "Debit Note" section of the Filament forms (App\Support\ReturnNote).

     @include('pages.partials.return-note-fields', [
         'document' => 'invoice' (sales return) | 'bill' (purchase return),
         'row' => the return being edited / viewed, null on the enter pages,
         'readonly' => true on the view pages,
     ])

     The original-document select lists the party's invoices / bills and reloads through
     /ajax/ajaxreturnoriginaldocuments whenever the .party select changes. --}}
@use('App\Support\ReturnNote')

@php
    $isInvoice = $document === 'invoice';
    $originalColumn = $isInvoice ? 'original_invoice_id' : 'original_bill_id';
    $selectedOriginal = (int) ($row->{$originalColumn} ?? 0);
    $reasons = $isInvoice ? ReturnNote::SALES_REASONS : ReturnNote::PURCHASE_REASONS;
    $selectedReason = $row ? (string) ($row->reason ?? '') : $reasons[0];
    // E-invoicing W0: the credit note reason code (BTAE-03) of a sales return; a new return suggests the code
    // of its reason, an existing one without a code suggests it too until the user picks one
    $selectedCode = old('credit_note_reason_code', (string) ($row->credit_note_reason_code ?? '') ?: (string) \App\Support\EInvoiceCodes::suggestedReason($selectedReason));
    $codeRequired = ! $readonly && \App\Support\PostedDocument::enabled();  // for customers with a TRN / (W0b) suppliers with a self-billing agreement (ReturnNote::reasonCodeRequired)
    // E-invoicing W0b: a purchase return has the code too (its self-billed credit note); its view page shows it only when set
    $showCode = $isInvoice || ! $readonly || (string) ($row->credit_note_reason_code ?? '') !== '';

    $originals = $row ? ($isInvoice ? ReturnNote::invoiceOptions($row->party) : ReturnNote::billOptions($row->party)) : [];
    // the linked document may be older than the newest 50 the list holds
    if ($selectedOriginal > 0 && ! isset($originals[$selectedOriginal])) {
        $label = $isInvoice ? ReturnNote::invoiceLabel($selectedOriginal) : ReturnNote::billLabel($selectedOriginal);
        $originals = ($label ? [$selectedOriginal => $label] : []) + $originals;
    }
@endphp

        <div class="row">

          <div class="col-md-12">
            <label>{{ $isInvoice ? 'Credit Note' : 'Debit Note' }}</label>
            <small class="text-muted">&nbsp;printed on the {{ $isInvoice ? 'credit note given to the customer' : 'debit note sent to the supplier' }}</small>
          </div>

          <div class="col-md-4">
            <label>{{ $isInvoice ? 'Original Invoice' : 'Original Bill' }}</label>
                <div class="input-group">
                  <select class="form-control" name="{{ $originalColumn }}" id="originaldocument" autocomplete="off" @disabled($readonly)>
                    <option value="">-</option>
                    @foreach ($originals as $originalId => $originalLabel)
                      <option value="{{ $originalId }}" @selected($originalId === $selectedOriginal)>{{ $originalLabel }}</option>
                    @endforeach
                  </select>
                  <div class="input-group-append">
                    <span class="input-group-text"><i class="fas fa-file-invoice" style="color:black"></i></span>
                  </div>
                </div>
          </div>

          <div class="col-md-3">
            <label>Reason</label>   <i class="fas fa-chevron-circle-right" style="color:red"></i>
                <div class="input-group">
                  <select class="form-control" name="reason" id="returnreason" autocomplete="off" @disabled($readonly) @required(! $readonly)>
                    <option value="" disabled @selected($selectedReason === '')>Select Reason</option>
                    @foreach ($reasons as $reasonOption)
                      <option value="{{ $reasonOption }}" @selected($reasonOption === $selectedReason)>{{ $reasonOption }}</option>
                    @endforeach
                  </select>
                  <div class="input-group-append">
                    <span class="input-group-text"><i class="fas fa-question-circle" style="color:black"></i></span>
                  </div>
                </div>
          </div>

          @if ($showCode)
          <div class="col-md-5">
            <label>Credit Note Reason Code</label> @if ($codeRequired)<i class="fas fa-chevron-circle-right" style="color:red"></i>@endif
                <div class="input-group">
                  <select class="form-control" name="credit_note_reason_code" id="creditnotereasoncode" autocomplete="off" @disabled($readonly)
                          data-follow="{{ ($row->credit_note_reason_code ?? '') === '' ? 1 : 0 }}" title="The legal reason of the credit note (e-invoicing)">
                    <option value="">-</option>
                    @foreach (\App\Support\EInvoiceCodes::CREDIT_NOTE_REASONS as $reasonCode => $reasonCodeLabel)
                      <option value="{{ $reasonCode }}" @selected($reasonCode === $selectedCode)>{{ $reasonCodeLabel }}</option>
                    @endforeach
                  </select>
                  <div class="input-group-append">
                    <span class="input-group-text"><i class="fas fa-balance-scale" style="color:black"></i></span>
                  </div>
                </div>
                @if ($codeRequired)<small class="text-muted">Required for {{ $isInvoice ? 'a customer with a TRN' : 'a supplier with a self-billing agreement' }} while e-invoicing is on (from {{ date('d/m/Y', strtotime(\App\Support\PostedDocument::startDate())) }}).</small>@endif
          </div>
          @endif

          <div class="{{ $showCode ? 'col-md-12' : 'col-md-5' }}">
            <label>Reason Details</label>
                <div class="input-group">
                  <input type="text" class="form-control" name="reason_details" id="reasondetails" maxlength="500" value="{{ $row->reason_details ?? '' }}" autocomplete="off" @disabled($readonly)>
                  <div class="input-group-append">
                    <span class="input-group-text"><i class="fas fa-comment" style="color:black"></i></span>
                  </div>
                </div>
          </div>

        </div>

        <br>

@unless ($readonly)
@push('scripts')
<script>
  // Original Invoice / Bill: the selected party's documents (App\Support\ReturnNote)
  function loadoriginaldocuments(party) {
    var select = $('#originaldocument');
    select.find('option').not(':first').remove();
    if (!party) {
      return;
    }
    $.ajax({
      url: "{{ url('/ajax/ajaxreturnoriginaldocuments') }}",
      method: "get",
      data: {document: "{{ $document }}", party: party},
      dataType: "json",
      success: function (data) {
        $.each(data, function (i, d) {
          select.append($('<option>').val(d.id).text(d.label));
        });
      }
    });
  }

  $(document).on('change', 'select.party', function () {
    loadoriginaldocuments($(this).val());
  });

  // E-invoicing W0: the reason code follows the reason (App\Support\EInvoiceCodes::REASON_SUGGESTIONS)
  // until the user picks one
  var reasoncodesuggestions = @json(\App\Support\EInvoiceCodes::REASON_SUGGESTIONS);
  $(document).on('change', '#returnreason', function () {
    var code = $('#creditnotereasoncode');
    if (code.length && String(code.data('follow')) === '1') {
      code.val(reasoncodesuggestions[$(this).val()] || '');
    }
  });
  $(document).on('change', '#creditnotereasoncode', function () { $(this).data('follow', 0); });

  // a page that picked the party before this script ran (entersalesreturn1 ?party=)
  $(document).ready(function () {
    var party = $('select.party').val();
    if (party && $('#originaldocument option').length === 1) {
      loadoriginaldocuments(party);
    }
  });
</script>
@endpush
@endunless
