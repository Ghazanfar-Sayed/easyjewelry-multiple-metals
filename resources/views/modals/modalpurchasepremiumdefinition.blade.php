{{--
  New (no legacy file): the Premium Rate Definition modal of the Purchase Fixing form
  (WinGold Next screenshot 3). The premium is signed: a positive rate adds to the metal value,
  a negative one subtracts. View-only like modalentersubdetails; .pfdefinitionsave
  (data-prefix="pfmodalpremium") stashes the fields into the page's hidden inputs.
--}}
<div class="modal fade" id="pfpremiumdefinitionmodal" tabindex="-1" role="dialog" aria-hidden="true">
  <div class="modal-dialog modal-notify info modal-dialog-scrollable" role="document">
    <div class="modal-content">
      <div class="modal-header">
        <i class="fas fa-plus-minus fa-3x" style="color:white"></i>
        <h4 class="modal-title w-100">Premium Rate Definition</h4>
        <button type="button" class="close btn-danger" data-dismiss="modal" aria-label="Close">
          <span aria-hidden="true" style="color:red;">&times;</span>
        </button>
      </div>
      <div class="modal-body">
        <div class="alert alert-info">
          A positive premium adds to the metal value, a negative premium subtracts from the total.
        </div>
        <div class="row">
          <div class="col-md-6">
            <label>UOM</label>
            <select class="form-control" id="pfmodalpremiumuom">
              @foreach ($uoms as $value => $label)
                <option value="{{ $value }}" @selected($value === ($pfRow !== null ? $pfRow->premium_uom : 'OZ'))>{{ $value }} / {{ $label }}</option>
              @endforeach
            </select>
          </div>
          <div class="col-md-6">
            <label>Currency</label>
            <select class="form-control" id="pfmodalpremiumcurrency">
              @foreach ($currencies as $value => $label)
                <option value="{{ $value }}" @selected((int) ($pfRow !== null ? $pfRow->premium_currency : $pfPrimaryCurrency) === (int) $value)>{{ $label }}</option>
              @endforeach
            </select>
          </div>
        </div>
        <br>
        <div class="row">
          <div class="col-md-6">
            <label>Rate</label>
            <input type="text" class="form-control" id="pfmodalpremiumrate" autocomplete="off"
              value="{{ $pfRow !== null ? number_format((float) $pfRow->premium_rate, 8, '.', '') : number_format(0, 8, '.', '') }}">
          </div>
          <div class="col-md-6">
            <label>@ Exchange Rate</label>
            <input type="text" class="form-control" id="pfmodalpremiumexch" autocomplete="off"
              value="{{ number_format((float) ($pfRow !== null ? $pfRow->premium_exch : (float) $usd_aed_rate), 8, '.', '') }}">
          </div>
        </div>
      </div>
      <div class="modal-footer">
        <button type="button" class="btn btn-success btn-flat pfdefinitionsave" data-prefix="pfmodalpremium" data-dismiss="modal">Select</button>
      </div>
    </div>
  </div>
</div>
