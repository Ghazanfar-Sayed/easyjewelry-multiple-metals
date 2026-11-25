{{--
  PORT-ERA ADDITION: Save & Close + Save & New (App\Support\SaveAndNew), in place of the legacy single Save button.

  @include('partials.save-buttons', ['name' => 'saveentertransaction', 'value' => '1', 'id' => 'saveentertransaction'])

  - both buttons post the legacy button name/value, so the controller's has('<name>') check is unchanged;
  - the hidden after_save field says which one was pressed (Enter = the first one = Save & Close);
  - Save & Close keeps the legacy id (page scripts that enable/disable "#id" keep working); Save & New
    is "#id_new" and both carry the class "save-buttons-<id>" for scripts that should switch both;
  - Ctrl+S = Save & Close, Ctrl+Shift+S = Save & New (as in the Filament panel).
--}}
@php
    $sbName = $name ?? 'submit';
    $sbValue = $value ?? '1';
    $sbId = $id ?? $sbName;
    $sbDisabled = ! empty($disabled);
    $sbStyle = $style ?? 'float:right';
@endphp
<span class="save-buttons" style="{{ $sbStyle }}">
    <input type="hidden" name="{{ \App\Support\SaveAndNew::FIELD }}" value="{{ \App\Support\SaveAndNew::CLOSE }}">
    <button type="submit" class="btn btn-primary btn-flat save-buttons-{{ $sbId }}" id="{{ $sbId }}" name="{{ $sbName }}" value="{{ $sbValue }}"
        data-after-save="{{ \App\Support\SaveAndNew::CLOSE }}" title="Save and go on to the voucher / list (Ctrl+S)" @disabled($sbDisabled)>Save &amp; Close</button>
    <button type="submit" class="btn btn-success btn-flat save-buttons-{{ $sbId }}" id="{{ $sbId }}_new" name="{{ $sbName }}" value="{{ $sbValue }}"
        data-after-save="{{ \App\Support\SaveAndNew::NEW }}" title="Save and open a new empty form (Ctrl+Shift+S)" @disabled($sbDisabled)>Save &amp; New</button>
</span>
@once
<script type="text/javascript">
(function () {
    if (window.__ejSaveButtons) { return; } // a modal rendered by AJAX brings this script again
    window.__ejSaveButtons = true;
    // which button was pressed: fill the form's hidden after_save before its submit handlers run
    document.addEventListener('click', function (e) {
        var b = e.target.closest ? e.target.closest('[data-after-save]') : null;
        if (!b || !b.form) { return; }
        var f = b.form.querySelector('input[name="{{ \App\Support\SaveAndNew::FIELD }}"]');
        if (f) { f.value = b.getAttribute('data-after-save'); }
    }, true);
    // Ctrl+S / Ctrl+Shift+S: click the button of the visible form (a modal on top wins)
    document.addEventListener('keydown', function (e) {
        if (!(e.ctrlKey || e.metaKey) || (e.key || '').toLowerCase() !== 's') { return; }
        var want = e.shiftKey ? '{{ \App\Support\SaveAndNew::NEW }}' : '{{ \App\Support\SaveAndNew::CLOSE }}';
        var scope = document.querySelector('.modal.in, .modal.show') || document;
        var buttons = scope.querySelectorAll('.save-buttons [data-after-save="' + want + '"]');
        for (var i = 0; i < buttons.length; i++) {
            if (buttons[i].offsetParent !== null) {
                e.preventDefault();
                if (!buttons[i].disabled) { buttons[i].click(); }
                return;
            }
        }
    });
})();
</script>
@endonce
