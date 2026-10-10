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

          <div class="col-md-5">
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
