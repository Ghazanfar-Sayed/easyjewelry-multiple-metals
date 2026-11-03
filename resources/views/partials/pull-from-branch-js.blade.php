{{--
  PORT-ERA ADDITION (createinvoice / createinvoicewholesale): a barcode typed in a line's item box that is
  not in this branch but in stock in another one is offered as "… in <branch> · transfer on save". Picked,
  the page fills the line as usual and the line is marked; saving lists the marked lines and, once the
  user agrees, posts transferbarcodes=1: the controller records one multiple transfer of them to the
  invoice branch with the invoice (App\Services\BranchStockPull). Cancelled: nothing is saved.

  Each line's selectize: .selectize({ ..., onType: ejPullFromBranch.onType(branch), onChange: ejPullFromBranch.onChange() })
  The form: ejPullFromBranch.guard(form, branchName)
--}}
@if (\App\Support\LegacyAccess::can('transfer_metal.create'))
<script>
var ejPullFromBranch = (function () {
    var timer = null;
    var marked = {}; // tbl_item_barcode id => {barcode, branchname}

    function find(selectize, str, branch) {
        str = $.trim(str || '');
        if (str === '' || !branch) {
            return;
        }
        // the branch has it: nothing to offer
        for (var key in selectize.options) {
            if ($.trim(selectize.options[key].text) === str) {
                return;
            }
        }
        $.ajax({
            url: "{{ url('/ajax/ajaxfindbarcodeelsewhere') }}",
            method: 'get',
            data: {barcode: str, branch: branch},
            success: function (rows) {
                if (!rows || !rows.length) {
                    return;
                }
                $.each(rows, function (i, row) {
                    marked[row.value] = {barcode: row.barcode, branchname: row.branchname};
                    if (!selectize.options[row.value]) {
                        selectize.addOption({value: row.value, text: row.text});
                    }
                });
                selectize.refreshOptions(true);
            }
        });
    }

    /** the barcodes of other branches on the form's lines */
    function pending(form) {
        var rows = [];
        $(form).find('select.pid').each(function () {
            var row = marked[$(this).val()];
            if (row) {
                rows.push(row.barcode + ' (' + row.branchname + ')');
            }
        });
        return rows;
    }

    return {
        onType: function (branch) {
            return function (str) {
                var selectize = this;
                clearTimeout(timer);
                timer = setTimeout(function () { find(selectize, str, branch); }, 400);
            };
        },
        /** mark the line of a barcode of another branch */
        onChange: function () {
            return function (value) {
                var row = marked[value];
                this.$wrapper.parent().find('.ej-transfer-mark').remove();
                if (row) {
                    this.$wrapper.after('<span class="badge badge-warning ej-transfer-mark" style="white-space:normal">In ' + $('<div>').text(row.branchname).html() + ' · transfer on save</span>');
                }
            };
        },
        /** saving with marked lines: ask, then save again with transferbarcodes=1 */
        guard: function (form, branchName) {
            $(form).on('submit', function (e) {
                var rows = pending(form);
                if (!rows.length || form.getAttribute('data-transfer-ok') === '1') {
                    return;
                }
                e.preventDefault();
                var submitter = (e.originalEvent && e.originalEvent.submitter) || $(form).find('[type="submit"]').get(0);

                swal({
                    title: 'Transfer ' + rows.length + ' item(s) to ' + branchName + '?',
                    text: 'Not in this branch: ' + rows.join(', ') + '. Saving records a transfer of them to ' + branchName + ', dated like the invoice, and sells them on this invoice.',
                    icon: 'warning',
                    buttons: ['Cancel', 'Transfer and save'],
                }).then(function (ok) {
                    if (!ok) {
                        return;
                    }
                    $(form).find('input[name="transferbarcodes"]').remove();
                    $('<input type="hidden" name="transferbarcodes" value="1">').appendTo(form);
                    form.setAttribute('data-transfer-ok', '1');
                    $(submitter).click();
                    form.removeAttribute('data-transfer-ok');
                });
            });
        }
    };
})();
</script>
@else
<script>
var ejPullFromBranch = {
    onType: function () { return function () {}; },
    onChange: function () { return function () {}; },
    guard: function () {}
};
</script>
@endif
