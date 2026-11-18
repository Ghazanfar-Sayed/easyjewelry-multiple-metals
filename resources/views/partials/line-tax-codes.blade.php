{{--
    FTA plan R1.1: per-line tax code override on the Classic document pages (App\Support\TaxCodeOverride).

    @include('partials.line-tax-codes', ['kind' => 'invoice', 'taxField' => 'invoicetax', 'overrides' => [...]])

    kind       invoice / salesreturn / bill / purchasereturn
    taxField   the id of the page's Tax / Tax-Free select
    overrides  edit pages: TaxCodeOverride::existing($kind, $id) — the lines whose code a user chose

    Every line row (the <tr> holding item_id[]) carries two hidden inputs, line_tax_code[] and
    line_tax_reason[] (blank = the rules decide), kept in step with the rows so the server reads them by
    the index of item_id[]. A role with the permission gets a "Line tax codes" button: pick a code and give
    the reason for any line. The server checks the choice and works the VAT out again when the page is saved.
--}}
@php
    $ejTaxCodes = \App\Support\TaxCodeOverride::codes($kind);
    $ejTaxCanEdit = \App\Support\TaxCodeOverride::allowed();
    $ejTaxInitial = array_values(array_map(fn ($o) => ['item_id' => $o['item_id'], 'code' => $o['code'], 'reason' => $o['reason'], 'rank' => $o['rank'] ?? null], $overrides ?? []));
@endphp

@if ($ejTaxCanEdit)
<button type="button" class="btn btn-outline-secondary btn-flat" id="ejLineTaxCodesBtn" style="float:right;margin-right:8px" title="Change the tax code of a line (with a reason)">
    <i class="fas fa-percent"></i> Line tax codes <span class="badge badge-warning" id="ejLineTaxCodesCount" style="display:none"></span>
</button>
@endif

@push('modals')
<div class="modal fade" id="ejLineTaxCodesModal" tabindex="-1" role="dialog" aria-labelledby="ejLineTaxCodesTitle" aria-hidden="true">
  <div class="modal-dialog modal-lg" role="document">
    <div class="modal-content">
      <div class="modal-header">
        <h5 class="modal-title" id="ejLineTaxCodesTitle">Tax code of each line</h5>
        <button type="button" class="close" data-dismiss="modal" aria-label="Close"><span aria-hidden="true">&times;</span></button>
      </div>
      <div class="modal-body">
        <p class="text-muted" style="margin-bottom:8px">
          The rules choose the code of every line (Settings &gt; General "VAT rules", the item, the party). Choose another code only
          when the rules are wrong for a line, and say why: the change is kept in the audit log. The VAT of the line follows the code
          (the VAT rate for SR, none for any other code) and is worked out again on the server when you save.
        </p>
        <div class="alert alert-danger" id="ejLineTaxCodesError" style="display:none"></div>
        <table class="table table-sm table-bordered" style="margin-bottom:0">
          <thead><tr><th style="width:40px">#</th><th>Line</th><th style="width:220px">Tax code</th><th>Reason</th></tr></thead>
          <tbody id="ejLineTaxCodesRows"></tbody>
        </table>
      </div>
      <div class="modal-footer">
        <button type="button" class="btn btn-secondary btn-flat" data-dismiss="modal">Cancel</button>
        <button type="button" class="btn btn-primary btn-flat" id="ejLineTaxCodesApply">Apply</button>
      </div>
    </div>
  </div>
</div>
@endpush

@push('scripts')
<script>
(function ($) {
    var codes = @json($ejTaxCodes);
    var initial = @json($ejTaxInitial);
    var taxField = @json($taxField);
    var initialised = false;

    function rows() {
        return $('[name="item_id[]"]').map(function () { return $(this).closest('tr')[0]; }).get();
    }

    // every row carries the two hidden inputs, so line_tax_code[i] belongs to item_id[i]
    function ensure(tr) {
        var $tr = $(tr);
        if (!$tr.find('input[name="line_tax_code[]"]').length) {
            var $cell = $tr.find('[name="item_id[]"]').closest('td');
            $cell.append('<input type="hidden" name="line_tax_code[]" value=""><input type="hidden" name="line_tax_reason[]" value="">');
        }
        return $tr;
    }

    function ensureAll() { rows().forEach(ensure); }

    function lineText(tr) {
        var $tr = $(tr);
        var desc = $.trim($tr.find('[name="productdesc[]"]').val() || '');
        if (desc === '') {
            var $sel = $tr.find('select').first();
            desc = $.trim($sel.find('option:selected').text() || '');
        }
        return desc || 'Line';
    }

    // the page's own VAT formula reads the row's taxable flag: make it follow the chosen code
    function reflect(tr, refresh) {
        var $tr = ensure(tr);
        var code = $tr.find('input[name="line_tax_code[]"]').val();
        var $taxable = $tr.find('.ptaxable');
        if ($taxable.length) {
            if ($tr.data('ejTaxable') === undefined) { $tr.data('ejTaxable', $taxable.val()); }
            $taxable.val(code ? (code === 'SR' ? 1 : 2) : $tr.data('ejTaxable'));
        }
        $tr.find('.ej-taxcode-badge').remove();
        if (code) {
            $tr.find('[name="item_id[]"]').closest('td').prepend(
                $('<span class="badge badge-warning ej-taxcode-badge" style="display:block;margin-bottom:2px"></span>')
                    .text(code).attr('title', 'Tax code chosen: ' + $tr.find('input[name="line_tax_reason[]"]').val())
            );
        }
        if (refresh) {
            var $input = $tr.find('.psubtotal:not([readonly]), .ptotalmaking:not([readonly]), .punitmaking:not([readonly])').first();
            if ($input.length) { $input.trigger('change'); }
        }
    }

    function count() {
        var n = $('input[name="line_tax_code[]"]').filter(function () { return $(this).val() !== ''; }).length;
        var $count = $('#ejLineTaxCodesCount');
        if ($count.length && $count.text() !== String(n)) { $count.text(n).toggle(n > 0); }
    }

    // edit pages: the lines whose code was chosen get it back, matched by item and the place of the line
    // among the lines of that item (the 2nd chain line stays the 2nd), then by item in line order — as the
    // server does for the pages without this control (TaxCodeOverride::match())
    function init() {
        if (initialised) { return; }
        initialised = true;
        var pending = initial.slice();
        var seen = {};
        var list = rows().map(function (tr) {
            var item = String(ensure(tr).find('[name="item_id[]"]').val() || '');
            seen[item] = (seen[item] === undefined ? -1 : seen[item]) + 1;
            return { tr: tr, item: item, rank: seen[item], done: false };
        });
        [true, false].forEach(function (sameRank) {
            list.forEach(function (row) {
                if (row.done) { return; }
                for (var k = 0; k < pending.length; k++) {
                    if (String(pending[k].item_id) !== row.item) { continue; }
                    if (sameRank && pending[k].rank !== null && pending[k].rank !== row.rank) { continue; }
                    var $tr = $(row.tr);
                    $tr.find('input[name="line_tax_code[]"]').val(pending[k].code);
                    $tr.find('input[name="line_tax_reason[]"]').val(pending[k].reason);
                    pending.splice(k, 1);
                    row.done = true;
                    reflect(row.tr, false);
                    break;
                }
            });
        });
        count();
    }

    $(window).on('load', function () { setTimeout(init, 300); });

    if (window.MutationObserver) {
        var timer = null;
        new MutationObserver(function () {
            clearTimeout(timer);
            timer = setTimeout(function () { ensureAll(); count(); }, 50);
        }).observe(document.body, { childList: true, subtree: true });
    }

    $(document).on('submit', 'form', function () { init(); ensureAll(); });
    $(document).on('click', 'form [type="submit"]', function () { init(); ensureAll(); });

    $('#ejLineTaxCodesBtn').on('click', function () {
        init();
        ensureAll();
        var $body = $('#ejLineTaxCodesRows').empty();
        $('#ejLineTaxCodesError').hide();
        rows().forEach(function (tr, i) {
            var $tr = $(tr);
            var code = $tr.find('input[name="line_tax_code[]"]').val();
            var $select = $('<select class="form-control form-control-sm ej-tc-code"><option value="">The rules decide</option></select>');
            $.each(codes, function (value, label) { $select.append($('<option>').val(value).text(label)); });
            $select.val(code);
            var $reason = $('<input type="text" class="form-control form-control-sm ej-tc-reason" maxlength="255" placeholder="Why this line has another code">')
                .val($tr.find('input[name="line_tax_reason[]"]').val());
            $body.append($('<tr>').data('row', tr)
                .append($('<td>').text(i + 1))
                .append($('<td>').text(lineText(tr)))
                .append($('<td>').append($select))
                .append($('<td>').append($reason)));
        });
        if (!rows().length) {
            $body.append('<tr><td colspan="4" class="text-muted">Add a line first.</td></tr>');
        }
        $('#ejLineTaxCodesModal').modal('show');
    });

    $('#ejLineTaxCodesApply').on('click', function () {
        var error = '';
        var taxFree = String($('#' + taxField).val()) === '2';
        $('#ejLineTaxCodesRows tr').each(function (i) {
            var code = $(this).find('.ej-tc-code').val();
            var reason = $.trim($(this).find('.ej-tc-reason').val() || '');
            if (code && reason.length < 3 && !error) { error = 'Line ' + (i + 1) + ': give the reason for the tax code ' + code + '.'; }
            if (code === 'SR' && taxFree && !error) { error = 'Line ' + (i + 1) + ': a tax-free document charges no VAT, so a line cannot be SR — switch it to Tax first.'; }
        });
        if (error) { $('#ejLineTaxCodesError').text(error).show(); return; }

        $('#ejLineTaxCodesRows tr').each(function () {
            var tr = $(this).data('row');
            if (!tr) { return; }
            var code = $(this).find('.ej-tc-code').val() || '';
            var $tr = ensure(tr);
            var before = $tr.find('input[name="line_tax_code[]"]').val();
            $tr.find('input[name="line_tax_code[]"]').val(code);
            $tr.find('input[name="line_tax_reason[]"]').val(code ? $.trim($(this).find('.ej-tc-reason').val()) : '');
            reflect(tr, before !== code);
        });
        count();
        $('#ejLineTaxCodesModal').modal('hide');
    });
})(jQuery);
</script>
@endpush
