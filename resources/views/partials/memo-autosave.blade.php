{{-- The invoice "Memo" box of invoice.php / invoice2.php (legacy ajax/ajaxupdateinvoicememo.php).

     The legacy pages bound the save to `change keyup`, so every single character typed wrote
     tbl_invoice *and* an "Edited" row in tbl_invoice_audit — a 20 character memo produced 20
     audit entries. The box is saved once it is left instead (change = blur or Enter), and only
     when the text really differs from what was last stored, so one memo edit is one audit entry.

     beforeprint / pagehide flush a pending edit when the user prints or leaves without
     blurring first; `keepalive` lets that last request outlive the page.

     The panel's print sheet (/admin/print/invoice/{id}) saves through the panel twin
     /admin/ajax/ajaxupdateinvoicememo, the classic /invoice through /ajax/ajaxupdateinvoicememo
     (both SharedAjaxController), so each UI keeps working with the other switched off. --}}
@once
@push('scripts')
<script>
(function () {
    var url = @json(request()->is('admin/*') ? route('admin.ajax.ajaxupdateinvoicememo') : url('/ajax/ajaxupdateinvoicememo'));
    var token = @json(csrf_token());
    var boxes = document.querySelectorAll('.memoinvoice');

    if (! boxes.length) {
        return;
    }

    var flush = [];

    boxes.forEach(function (input) {
        var stored = input.value;

        var save = function () {
            if (input.value === stored) {
                return;
            }

            stored = input.value;

            var body = new URLSearchParams();
            body.append('_token', token);
            body.append('id', input.getAttribute('id'));
            body.append('memo', input.value);

            fetch(url, { method: 'POST', body: body, keepalive: true });
        };

        input.addEventListener('change', save);
        flush.push(save);
    });

    var flushAll = function () {
        flush.forEach(function (save) {
            save();
        });
    };

    window.addEventListener('beforeprint', flushAll);
    window.addEventListener('pagehide', flushAll);
})();
</script>
@endpush
@endonce
