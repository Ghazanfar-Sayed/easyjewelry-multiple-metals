{{--
  New (no legacy file): the Metal Rate Definition modal of the Purchase Fixing form
  (WinGold Next screenshot 2, the app's AdminLTE modal style). View-only like modalentersubdetails:
  its Select button (.pfdefinitionsave, data-prefix="pfmodalrate") stashes the fields into the page's
  hidden inputs (pages/partials/purchasefixing-form) — no POST handler of its own.
--}}
<div class="modal fade" id="pfratedefinitionmodal" tabindex="-1" role="dialog" aria-hidden="true">
  <div class="modal-dialog modal-notify info modal-dialog-scrollable" role="document">
    <div class="modal-content">
      <div class="modal-header">
        <i class="fas fa-coins fa-3x" style="color:white"></i>
        <h4 class="modal-title w-100">Metal Rate Definition</h4>
        <button type="button" class="close btn-danger" data-dismiss="modal" aria-label="Close">
          <span aria-hidden="true" style="color:red;">&times;</span>
        </button>
      </div>
      <div class="modal-body">
        <div class="row">
          <div class="col-md-6">
            <label>UOM</label>
            <select class="form-control" id="pfmodalrateuom">
              @foreach ($uoms as $value => $label)
                <option value="{{ $value }}" @selected($value === ($pfRow !== null ? $pfRow->rate_uom : 'OZ'))>{{ $value }} / {{ $label }}</option>
              @endforeach
            </select>
          </div>
          <div class="col-md-6">
            <label>Currency</label>
            <select class="form-control" id="pfmodalratecurrency">
              @foreach ($currencies as $value => $label)
                <option value="{{ $value }}" @selected((int) ($pfRow !== null ? $pfRow->rate_currency : $pfPrimaryCurrency) === (int) $value)>{{ $label }}</option>
              @endforeach
            </select>
          </div>
        </div>
        <br>
        <div class="row">
          <div class="col-md-6">
            <label>Rate</label>
            <input type="text" class="form-control" id="pfmodalraterate" autocomplete="off"
              value="{{ $pfRow !== null ? number_format((float) $pfRow->metal_rate, 8, '.', '') : number_format(0, 8, '.', '') }}">
          </div>
          <div class="col-md-6">
            <label>@ Exchange Rate</label>
            <input type="text" class="form-control" id="pfmodalrateexch" autocomplete="off"
              value="{{ number_format((float) ($pfRow !== null ? $pfRow->metal_rate_exch : (float) $usd_aed_rate), 8, '.', '') }}">
          </div>
        </div>
      </div>
      <div class="modal-footer">
        <button type="button" class="btn btn-success btn-flat pfdefinitionsave" data-prefix="pfmodalrate" data-dismiss="modal">Select</button>
      </div>
    </div>
  </div>
</div>
