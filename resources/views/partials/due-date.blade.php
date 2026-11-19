{{--
    E-invoicing W0: the payment due date on the Classic invoice pages (tbl_invoice.due_date, IBT-009 of the
    e-invoice). Blank = the invoice date + Settings › Tax › E-invoicing "Default payment terms" days, filled
    in when the invoice is saved (App\Support\EInvoiceSettings::dueDate()). It is not printed.

    @include('partials.due-date', ['dueDate' => $roweditinvoice->due_date ?? null, 'col' => 'col-md-2'])
--}}
@php
    $ejDue = \App\Support\EInvoiceSettings::parseDate($dueDate ?? null);
    $ejDue = $ejDue !== null ? date('d/m/Y', strtotime($ejDue)) : '';
    $ejTerms = \App\Support\EInvoiceSettings::paymentTerms();
@endphp
<div class="{{ $col ?? 'col-md-2' }}">
    <label for="due_date">Due date</label>
    <div class="input-group">
        <input type="text" class="form-control" name="due_date" id="due_date" autocomplete="off" placeholder="dd/mm/yyyy"
               value="{{ old('due_date', $ejDue) }}"
               title="Blank = the invoice date + {{ $ejTerms }} days (Settings › Tax › E-invoicing)">
    </div>
    <small class="text-muted">Blank = date + {{ $ejTerms }} days.</small>
</div>

@push('scripts')
<script>
(function ($) {
    $(function () {
        $('#due_date').datepicker({ todayBtn: 'linked', autoclose: true, todayHighlight: true, format: 'dd/mm/yyyy', clearBtn: true });
    });
})(jQuery);
</script>
@endpush
