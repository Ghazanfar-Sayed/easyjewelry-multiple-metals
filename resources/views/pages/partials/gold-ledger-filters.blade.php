{{--
  Gold Ledger reports (port-era, no legacy file — README "Gold ledger"): the filter bar every Classic
  gold-ledger page shares (App\Http\Controllers\Pages\GoldLedgerReportController::ledgerFilters()).

  @include('pages.partials.gold-ledger-filters', ['fields' => ['period', 'branch', ...]])

  A plain GET form: the period select filters straight away on a preset, "Custom Date" waits for
  the From / To boxes (the Profit & Loss Statement's behaviour); the branch select only shows for a
  user of every branch. Print prints the page (AdminLTE hides the menu and every .no-print).
--}}
@php
  $has = fn (string $field): bool => in_array($field, $fields, true);
@endphp
<form method="get" action="{{ url()->current() }}" id="glfilters" class="daterangefilter no-print">
  <div class="row">

    @if ($has('period'))
    <div class="col-md-2 mb-2">
      <label class="gl-label" for="period">Period</label>
      <select class="form-control" name="period" id="period">
        @foreach ($f['periods'] as $value => $label)
          <option value="{{ $value }}" @selected($f['period'] === $value)>{{ $label }}</option>
        @endforeach
      </select>
    </div>

    <div class="col-md-2 mb-2">
      <label class="gl-label" for="fromdate">From</label>
      <input type="text" class="form-control gldate" name="fromdate" id="fromdate" value="{{ $f['fromdate'] }}" autocomplete="off" placeholder="dd/mm/yyyy">
    </div>

    <div class="col-md-2 mb-2">
      <label class="gl-label" for="todate">To</label>
      <input type="text" class="form-control gldate" name="todate" id="todate" value="{{ $f['todate'] }}" autocomplete="off" placeholder="dd/mm/yyyy">
    </div>
    @endif

    @if ($has('asof'))
    <div class="col-md-2 mb-2">
      <label class="gl-label" for="todate">As of</label>
      <input type="text" class="form-control gldate" name="todate" id="todate" value="{{ $f['todate'] }}" autocomplete="off" placeholder="dd/mm/yyyy">
    </div>
    @endif

    @if ($has('branch'))
    <div class="col-md-2 mb-2">
      <label class="gl-label" for="glbranch">Branch @if ($has('physicalbranch'))<small class="text-muted">(physical stock)</small>@endif</label>
      <select class="form-control" name="branch" id="glbranch">
        @if ((int) $rowuser->branch == 0)
          <option value="0">All</option>
          @foreach ($branches as $b)
            <option value="{{ $b->id }}" @selected((int) $f['branch'] === (int) $b->id)>{{ $b->name }}</option>
          @endforeach
        @else
          <option value="{{ $rowuser->branch }}" selected>{{ fetchbranchname($rowuser->branch) }}</option>
        @endif
      </select>
    </div>
    @endif

    @if ($has('metal'))
    <div class="col-md-2 mb-2">
      <label class="gl-label" for="glmetal">Metal</label>
      <select class="form-control" name="metal" id="glmetal">
        @foreach ($f['metals'] as $value => $label)
          <option value="{{ $value }}" @selected((int) $f['metal'] === (int) $value)>{{ $label }}</option>
        @endforeach
      </select>
    </div>
    @endif

    @if ($has('kind'))
    <div class="col-md-2 mb-2">
      <label class="gl-label" for="glkind">Transaction type</label>
      <select class="form-control" name="kind" id="glkind">
        <option value="0">All</option>
        @foreach ($f['kinds'] as $kind)
          <option value="{{ $kind }}" @selected((int) $f['kind'] === (int) $kind)>{{ \App\Support\GoldLedger\EventKind::label($kind) }}</option>
        @endforeach
      </select>
    </div>
    @endif

    @if ($has('item'))
    <div class="col-md-2 mb-2">
      <label class="gl-label" for="glitem">Item</label>
      <select class="form-control" name="item" id="glitem">
        <option value="0">All items</option>
        @foreach ($items as $it)
          <option value="{{ $it->id }}" @selected((int) $f['item'] === (int) $it->id)>{{ $it->item_code }}</option>
        @endforeach
      </select>
    </div>
    @endif

    @if ($has('karat'))
    <div class="col-md-2 mb-2">
      <label class="gl-label" for="glkarat">Karat</label>
      <select class="form-control" name="karat" id="glkarat">
        <option value="">All karats</option>
        @foreach ($karats as $k)
          <option value="{{ $k }}" @selected($f['karat'] === (string) $k)>{{ $k }}</option>
        @endforeach
      </select>
    </div>
    @endif

    @if ($has('barcode'))
    <div class="col-md-2 mb-2">
      <label class="gl-label" for="glbarcode">Barcode</label>
      <input type="text" class="form-control" name="barcode" id="glbarcode" value="{{ $f['barcode'] }}" autocomplete="off" placeholder="Barcode">
    </div>
    @endif

    @if ($has('rate'))
    <div class="col-md-2 mb-2">
      <label class="gl-label" for="glrate">Pure rate / g <small class="text-muted">({{ $currency }})</small></label>
      <input type="number" step="any" min="0" class="form-control" name="rate" id="glrate" value="{{ $rateInput }}" autocomplete="off"
             data-override="{{ $f['rate'] !== '' ? 1 : 0 }}"
             title="The value of one pure gram used for the market value; it opens on the current rate of the navbar">
    </div>
    @endif

    <div class="col-md-2 mb-2 d-flex align-items-end">
      <button type="submit" class="btn btn-warning mr-1" style="flex:1" id="filterbydate">Filter</button>
      <button type="button" class="btn btn-danger mr-1" style="flex:1" onclick="window.location = window.location.pathname;">Clear</button>
      <button type="button" class="btn btn-primary" style="flex:1" onclick="window.print();" title="Print"><i class="fas fa-print"></i></button>
    </div>

  </div>
</form>

@push('scripts')
<script>
$(document).ready(function () {
  $('#glfilters .gldate').datepicker({
     todayBtn: "linked",
     autoclose: true,
     todayHighlight: true,
     format: 'dd/mm/yyyy',
  });

  // picking a preset filters straight away; "Custom Date" waits for the From / To boxes
  $('#glfilters #period').on('change', function () {
    if ($(this).val() !== 'custom') {
      $('#glfilters').trigger('submit');
    }
  });

  // the boxes always show the range the report used, so changing one means a custom range
  $('#glfilters #fromdate, #glfilters #todate').on('changeDate change', function () {
    $('#glfilters #period').val('custom');
  });

  // only "Custom Date" sends dates; every other preset is worked out on the server
  $('#glfilters').on('submit', function () {
    var $period = $('#glfilters #period');
    if ($period.length && $period.val() !== 'custom') {
      $('#glfilters #fromdate, #glfilters #todate').prop('disabled', true);
    }
    $(this).find('select, input').each(function () {
      if (this.name && (this.value === '' || (this.value === '0' && this.name !== 'period'))) {
        $(this).prop('disabled', true);
      }
    });
    // the rate box opens on the current rate: only a rate the user typed is sent as an override
    var $rate = $('#glfilters #glrate');
    if ($rate.length && String($rate.data('override')) !== '1' && $rate.val() === $rate.prop('defaultValue')) {
      $rate.prop('disabled', true);
    }
  });
});
</script>
@endpush
