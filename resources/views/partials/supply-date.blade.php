{{--
    FTA plan R1.3: the date of supply on the Classic invoice pages (tbl_invoice.supply_date, printed on the
    tax invoice when it is not the invoice date).

    @include('partials.supply-date', ['supplyDate' => $roweditinvoice->supply_date ?? null])

    The field shows the invoice date and follows it until the user types another day (goods delivered on
    another day than the invoice date). The server checks it is a real date (ClassicDocumentInput::isDate)
    and stores it only when it differs from the invoice date (ClassicInvoiceInput::supplyDate()).
--}}
@php
    $ejSupply = ! empty($supplyDate) && ! str_starts_with((string) $supplyDate, '0000') ? date('d/m/Y', strtotime((string) $supplyDate)) : '';
@endphp
<div class="{{ $col ?? 'col-md-4' }}">
    <label for="supply_date">Date of supply</label>
    <div class="input-group">
        <input type="text" class="form-control" name="supply_date" id="supply_date" autocomplete="off" placeholder="dd/mm/yyyy"
               value="{{ old('supply_date', $ejSupply) }}" data-follow="{{ $ejSupply === '' ? 1 : 0 }}"
               title="The day the goods are delivered, when it is not the invoice date">
        <div class="input-group-append">
            <span class="input-group-text"><i class="fas fa-truck" style="color:black"></i></span>
        </div>
    </div>
    <small class="text-muted">Same as the invoice date unless the goods are delivered on another day.</small>
</div>

@push('scripts')
<script>
(function ($) {
    $(function () {
        var $supply = $('#supply_date');
        var $date = $('#date');
        var follow = String($supply.data('follow')) === '1';

        $supply.datepicker({ todayBtn: 'linked', autoclose: true, todayHighlight: true, format: 'dd/mm/yyyy' });

        function sync() {
            if (follow) { $supply.val($.trim($date.val() || '')); }
        }
        $date.on('change changeDate', sync);
        $(window).on('load', function () { setTimeout(sync, 200); });
        sync();

        $supply.on('change changeDate keyup', function () {
            var value = $.trim($supply.val() || '');
            follow = value === '' || value === $.trim($date.val() || '');
        });
    });
})(jQuery);
</script>
@endpush
