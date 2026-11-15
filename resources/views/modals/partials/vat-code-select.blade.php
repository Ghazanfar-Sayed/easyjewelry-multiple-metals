{{--
    The VAT Code select of the Add / Edit Item modals ($suffix: additem / edititem; App\Models\VatCode).
    A code sets the Taxable select (rate above 0 = taxable) and locks it; a karat preset, after it has
    set Taxable, picks the preset code for it (SR / ZR). The POST handlers apply the same rule.
--}}
@php
    // the "item" codes only: RC / IG are set by the tax-code rules, OA / IA are VAT return corrections (FTA plan F4)
    $vatCodes = DB::table('tbl_vat_code')
        ->when(\Illuminate\Support\Facades\Schema::hasColumn('tbl_vat_code', 'kind'), fn ($q) => $q->where('kind', \App\Models\VatCode::KIND_ITEM))
        ->orderBy('code')->get();
    $vatPresets = [1 => \App\Models\VatCode::presetFor(1), 2 => \App\Models\VatCode::presetFor(2)];
@endphp
    <div class="col-md-6">

                <label>VAT Code</label>
                              <div class="input-group mb-3">

                <select  class="form-control" name="vatcode{{ $suffix }}" id="vatcode{{ $suffix }}" autocomplete="off">
                    <option value="" selected>No VAT Code</option>
                    @foreach ($vatCodes as $vatCode)
                    <option value="{{ $vatCode->id }}" data-taxable="{{ \App\Models\VatCode::taxableOf($vatCode->rate) }}" @if (in_array((int) $vatCode->id, $vatPresets, true)) data-preset="{{ array_search((int) $vatCode->id, $vatPresets, true) }}" @endif>{{ \App\Models\VatCode::label($vatCode) }}</option>
                    @endforeach
                </select>

                <div class="input-group-append">
                <div class="input-group-text">
                  <span class="fas fa-percent"></span>
                </div>
                </div>
                </div>

    </div>

{{-- inline, like the modals' own scripts --}}
<script>
$(document).ready(function () {
    var $code = $('#vatcode{{ $suffix }}');
    var $taxable = $('#taxable{{ $suffix }}');
    var editable = {{ $suffix === 'additem' ? 'true' : 'false' }};

    // the code decides Taxable; without a code the add form leaves it to the user
    function follow() {
        var taxable = $code.find(':selected').data('taxable');
        if (taxable) {
            $taxable.val(String(taxable));
        }
        if (editable) {
            $taxable.css('pointer-events', taxable ? 'none' : '').attr('tabindex', taxable ? '-1' : null);
        }
    }

    $code.on('change', follow);

    // once the karat preset has set Taxable (the modal's own handler, bound after this one)
    $('#karat{{ $suffix }}').on('change', function () {
        setTimeout(function () {
            var preset = $code.find('option[data-preset="' + $taxable.val() + '"]').val();
            if (preset) {
                $code.val(preset);
                follow();
            }
        }, 0);
    });

    // the edit modal is filled over ajax: lock Taxable to the code it was given
    $('#{{ $suffix }}modal').on('shown.bs.modal', follow);
});
</script>
