{{--
  "Don't use gold value" of a wholesale invoice / bill page (App\Support\NoGoldValue), under Rate (Ounce).
  Shown only on Unfix W/O Hedge (window.ejShowNoGoldValue() in layouts/app.blade.php, which also turns it on
  whenever the Type / Hedge selects change to Unfix W/O Hedge). Ticked, every line carries the making only
  (window.ejNoGoldValue()) while Rate (Ounce) / Rate (g) are kept and printed for information.
  Variables: $noGoldValueChecked (bool, the stored value on edit / view; default on), $noGoldValueReadonly (view page).
--}}
<div class="ej-no-gold-value mt-1" style="display:none">
  <div class="custom-control custom-switch">
    <input type="checkbox" class="custom-control-input" name="{{ \App\Support\NoGoldValue::FIELD }}" id="no_gold_value" value="1"
           @if ($noGoldValueChecked ?? true) checked @endif
           @if ($noGoldValueReadonly ?? false) disabled data-readonly="1" @endif>
    <label class="custom-control-label" for="no_gold_value">Don't use gold value</label>
  </div>
  <small class="text-muted">Lines carry the making only; the gold rate is printed for information.</small>
</div>
