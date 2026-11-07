{{-- Port-era feature, no legacy file — Metal Revaluation ("Revalue Metal") --}}
@extends('layouts.app')

@php($branch = $pagebranch ?? $branch)

@section('content')

  <div class="content-wrapper">

    <section class="content-header">
      <div class="container-fluid">
        <div class="row mb-2">
          <div class="col-sm-6">
            <h1>Revalue Metal</h1>
          </div>
          <div class="col-sm-6">
            <a href="{{ url('/viewmetalrevaluations') }}" class="btn btn-default btn-flat" style="float:right">
              <i class="fas fa-list"></i> View Revaluations
            </a>
          </div>
        </div>
      </div>
    </section>

    <section class="content">

      {{-- Step 2: a GET form, so Load is a plain navigation and the browser Back button works --}}
      <div class="card">
        <div class="card-header">
          <h3 class="card-title">Load stock</h3>
        </div>

        <form method="get" action="{{ url('/metalrevaluation') }}">
          <input type="hidden" name="branch" value="{{ $branch }}">
          <input type="hidden" name="loaded" value="1">

          <div class="card-body">
            <div class="row">

              <div class="col-md-3">
                <label>Branch</label>
                <input type="text" class="form-control" value="{{ fetchbranchname($branch) }}" readonly>
              </div>

              <div class="col-md-3">
                <label>Karat</label>
                <select class="form-control" name="karat">
                  <option value="">All karats</option>
                  @foreach ($karats as $k)
                    <option value="{{ $k }}" @if ($karat === (string) $k) selected @endif>{{ $k }}</option>
                  @endforeach
                </select>
              </div>

              <div class="col-md-3">
                <label>Item code</label>
                <select class="form-control select2" name="item">
                  <option value="0">All items</option>
                  @foreach ($items as $it)
                    <option value="{{ $it->id }}" @if ($itemId === (int) $it->id) selected @endif>{{ $it->item_code }}</option>
                  @endforeach
                </select>
              </div>

              <div class="col-md-3">
                <label>Location</label>
                <select class="form-control" name="location">
                  <option value="0">All locations</option>
                  @foreach ($locations as $loc)
                    <option value="{{ $loc->id }}" @if ($location === (int) $loc->id) selected @endif>{{ $loc->code }}</option>
                  @endforeach
                </select>
              </div>

            </div>
          </div>

          <div class="card-footer">
            <button type="submit" class="btn btn-primary btn-flat" style="float:right">
              <i class="fas fa-sync"></i> Load
            </button>
          </div>
        </form>
      </div>

      @if ($overCap)
        <div class="callout callout-warning">
          <h5>Too many pieces to load at once</h5>
          <p>
            {{ number_format($matchCount) }} pieces match this filter, and at most
            {{ number_format($maxRows) }} rows can be loaded at once. Narrow the filter by karat,
            item code or location.
          </p>
        </div>
      @endif

      @if ($loaded && ! $overCap && count($rows) === 0)
        <div class="callout callout-info">
          <h5>Nothing to revalue</h5>
          <p>No in-stock piece matches this filter in {{ fetchbranchname($branch) }}.</p>
        </div>
      @endif

      @if (count($rows) > 0)

        {{-- Steps 3-6: the grid itself --}}
        <form method="post" action="{{ url('/metalrevaluation?branch='.$branch) }}">
          @csrf
          <input type="hidden" name="savemetalrevaluation" value="1">
          <input type="hidden" name="revaluationid" value="{{ $draft->id ?? 0 }}">
          <x-edit-guard doc="metal_revaluation" :id="$draft->id ?? 0" />
          <input type="hidden" name="metalrevaluationbranch" value="{{ $branch }}">
          <input type="hidden" name="filter_karat" value="{{ $karat }}">
          <input type="hidden" name="filter_item_id" value="{{ $itemId }}">
          <input type="hidden" name="filter_location" value="{{ $location }}">

          <div class="card">
            <div class="card-header">
              <h3 class="card-title">
                @if ($draft) Draft #{{ $draft->id }} @else Revaluation @endif
              </h3>
            </div>

            <div class="card-body">

              {{-- Step 1: the session's own details --}}
              <div class="row">
                <div class="col-md-3">
                  <label>Revaluation #</label>
                  <input type="text" class="form-control"
                         value="{{ $draft->id ?? ($rowrevaluationid->Auto_increment ?? '') }}" readonly>
                </div>

                <div class="col-md-3">
                  <label>Reference</label> <i class="fas fa-chevron-circle-right" style="color:red"></i>
                  <input type="text" class="form-control" name="reference" id="reference" autocomplete="off"
                         value="{{ $draft->reference ?? '' }}">
                </div>

                <div class="col-md-3">
                  <label>Date</label> <i class="fas fa-chevron-circle-right" style="color:red"></i>
                  <input type="text" class="form-control" name="date" id="date" autocomplete="off"
                         placeholder="dd/mm/yyyy"
                         value="{{ $draft ? date('d/m/Y', strtotime((string) $draft->date)) : '' }}">
                </div>

                <div class="col-md-3">
                  <label>Description</label>
                  <input type="text" class="form-control" name="description" autocomplete="off"
                         value="{{ $draft->description ?? '' }}">
                </div>
              </div>

              <hr>

              {{-- The headline tool: raise or lower making across many pieces at once --}}
              <div class="row align-items-end">
                <div class="col-md-2">
                  <label>Change making by</label>
                  <input type="text" class="form-control" id="bulkvalue" autocomplete="off" placeholder="e.g. 10">
                </div>

                <div class="col-md-2">
                  <label>How</label>
                  <select class="form-control" id="bulkmode">
                    <option value="percent">Percentage (%)</option>
                    <option value="fixed">Fixed amount</option>
                  </select>
                </div>

                <div class="col-md-2" id="bulkbasiswrap" style="display:none">
                  <label>Applied</label>
                  <select class="form-control" id="bulkbasis">
                    <option value="gram">per gram (the rate)</option>
                    <option value="item">per item (the total)</option>
                  </select>
                </div>

                <div class="col-md-2">
                  <label>To</label>
                  <select class="form-control" id="bulkscope">
                    <option value="selected">Ticked rows</option>
                    <option value="visible">All rows shown</option>
                  </select>
                </div>

                <div class="col-md-2">
                  <button type="button" class="btn btn-warning btn-flat" id="bulkapply" style="width:100%">
                    <i class="fas fa-percent"></i> Apply
                  </button>
                </div>

                <div class="col-md-2">
                  <label>Search barcode / item</label>
                  <input type="text" class="form-control" id="rvsearch" autocomplete="off" placeholder="type to filter">
                </div>
              </div>

              <div class="callout callout-info" style="margin:10px 0">
                A negative figure lowers making. Leave a row's New columns empty to leave that piece
                alone — saving stores a draft only, and stock does not change until the revaluation
                is approved and posted. <b>Making can be changed on its own; a new weight is optional.</b>
              </div>

              <div class="table-responsive">
                <table class="table table-bordered table-striped table-sm" id="table">
                  <thead>
                    <tr>
                      <th style="width:1%">
                        <input type="checkbox" id="rvcheckall" title="Tick every row shown">
                      </th>
                      <th>Barcode</th>
                      <th>Item Code</th>
                      <th>Purity</th>
                      <th>G.Weight</th>
                      <th>G.Weight Tag</th>
                      <th>Unit Making</th>
                      <th>P.Weight</th>
                      <th>Making Amount</th>
                      <th style="background-color:#fff3cd">New G.Weight</th>
                      <th style="background-color:#fff3cd">New G.Weight Tag</th>
                      <th style="background-color:#ffe8a1">New Unit Making</th>
                      <th style="background-color:#ffe8a1">New Amount</th>
                      <th>Weight Difference</th>
                      <th>Amount Difference</th>
                    </tr>
                  </thead>
                  <tbody>
                    @foreach ($rows as $row)
                      @php($line = $draftLines[(int) $row->id] ?? null)
                      <tr data-search="{{ strtolower($row->barcode.' '.$row->item_code.' '.$row->description) }}">
                        <td><input type="checkbox" class="rvpick"></td>
                        <td style="white-space:nowrap">
                          {{ $row->barcode }}
                          @if ((int) $row->shopifyid !== 0)
                            <span class="badge badge-warning" title="Listed on Shopify: changing the tag weight will show as a weight mismatch until the next product update">Shopify</span>
                          @endif
                          <input type="hidden" name="revalbarcodeid[]" value="{{ $row->id }}">
                        </td>
                        <td>{{ $row->item_code }}</td>
                        <td>{{ $row->purity }}</td>
                        <td><input class="form-control autonumericweight rvoldgweight" value="{{ $row->gweight }}" readonly tabindex="-1"></td>
                        <td><input class="form-control autonumericweight rvoldgweighttag" value="{{ $row->gweighttag }}" readonly tabindex="-1"></td>
                        <td><input class="form-control autonumericamount rvoldunitmaking" value="{{ $row->unitmaking }}" readonly tabindex="-1"></td>
                        <td><input class="form-control autonumericweight rvoldpweight" value="{{ $row->pweight }}" readonly tabindex="-1"></td>
                        <td><input class="form-control autonumericamount rvoldmaking" value="{{ $row->making }}" readonly tabindex="-1"></td>
                        <td style="background-color:#fffdf5">
                          <input class="form-control autonumericweight rvnewgweight" name="revalnewgweight[]"
                                 value="{{ $line->new_gweight ?? '' }}" placeholder="New G.Weight" autocomplete="off">
                        </td>
                        <td style="background-color:#fffdf5">
                          <input class="form-control autonumericweight rvnewgweighttag" name="revalnewgweighttag[]"
                                 value="{{ $line->new_gweighttag ?? '' }}" placeholder="New G.Weight Tag" autocomplete="off">
                        </td>
                        <td style="background-color:#fffbe8">
                          <input class="form-control autonumericamount rvnewunitmaking" name="revalnewunitmaking[]"
                                 value="{{ $line && (int) $line->making_overridden === 1 ? $line->new_unitmaking : '' }}" placeholder="New Unit Making" autocomplete="off">
                        </td>
                        <td style="background-color:#fffbe8">
                          <input class="form-control autonumericamount rvnewamount" name="revalnewamount[]"
                                 value="{{ $line && (int) $line->making_overridden === 1 ? $line->new_making : '' }}" placeholder="New Amount" autocomplete="off">
                        </td>
                        <td><input class="form-control autonumericweightsigned rvweightdiff" value="{{ $line->weight_difference ?? 0 }}" readonly tabindex="-1"></td>
                        <td><input class="form-control autonumericamountsigned rvamountdiff" value="{{ $line->amount_difference ?? 0 }}" readonly tabindex="-1"></td>
                      </tr>
                    @endforeach
                  </tbody>
                </table>
              </div>

              <div id="rvnomatch" class="callout callout-warning" style="display:none">
                No loaded piece matches that search.
              </div>

            </div>
            <!-- /.card-body -->

            {{-- Step 6: the summary --}}
            <div class="card-footer">
              <div class="row">
                <div class="col-md-2">
                  <label>Rows changed</label>
                  <input type="text" class="form-control" id="totalrows" value="0" readonly>
                </div>
                <div class="col-md-2">
                  <label>Old G.Weight</label>
                  <input type="text" class="form-control autonumericweight" id="totaloldgweight" value="0" readonly>
                </div>
                <div class="col-md-2">
                  <label>New G.Weight</label>
                  <input type="text" class="form-control autonumericweight" id="totalnewgweight" value="0" readonly>
                </div>
                <div class="col-md-2">
                  <label>Old Making</label>
                  <input type="text" class="form-control autonumericamount" id="totaloldmaking" value="0" readonly>
                </div>
                <div class="col-md-2">
                  <label>New Making</label>
                  <input type="text" class="form-control autonumericamount" id="totalnewmaking" value="0" readonly>
                </div>
                <div class="col-md-2">
                  <label>Amount Difference</label>
                  <input type="text" class="form-control autonumericamountsigned" id="totalamountdiff" value="0" readonly>
                </div>
              </div>

              <br>

              <button type="submit" class="btn btn-success btn-flat" id="savemetalrevaluationbtn"
                      style="float:right" disabled>
                <i class="fas fa-save"></i> Save Draft
              </button>
            </div>
            <!-- /.card-footer-->

          </div>
          <!-- /.card -->
        </form>

      @endif

    </section>
  </div>

@endsection

@push('scripts')
<script>
$(document).ready(function () {

  var branch = {{ (int) $branch }};

  if (branch == 0) {
    $('#togopagemodalchoosebranch').val("{{ url('/metalrevaluation') }}?branch=");
    $('#choosebranchmodal').modal({ backdrop: 'static', keyboard: false });
  }

  $('#date').datepicker({
    todayBtn: "linked",
    autoclose: true,
    todayHighlight: true,
    format: 'dd/mm/yyyy',
  });

  @if (! $draft)
    if ($('#date').length && $('#date').val() === '') {
      $('#date').datepicker('setDate', new Date());
    }
  @endif

  var WACC = {{ (int) $weight_accuracy }};
  var AACC = {{ (int) $amount_accuracy }};

  const autonumericweight = {
    modifyValueOnWheel: false, unformatOnSubmit: true, minimumValue: 0, decimalPlaces: WACC,
  };
  const autonumericamount = {
    modifyValueOnWheel: false, unformatOnSubmit: true, minimumValue: 0, decimalPlaces: AACC,
  };
  // only the difference boxes may go negative
  const autonumericweightsigned = {
    modifyValueOnWheel: false, unformatOnSubmit: true, decimalPlaces: WACC,
  };
  const autonumericamountsigned = {
    modifyValueOnWheel: false, unformatOnSubmit: true, decimalPlaces: AACC,
  };

  // Initialised ONCE per class over the whole table rather than once per row: every row is
  // rendered server-side in one shot here, unlike the legacy pages that append rows one at a time.
  AutoNumeric.multiple(".autonumericweight", null, autonumericweight);
  AutoNumeric.multiple(".autonumericamount", null, autonumericamount);
  AutoNumeric.multiple(".autonumericweightsigned", null, autonumericweightsigned);
  AutoNumeric.multiple(".autonumericamountsigned", null, autonumericamountsigned);

  function num(el) {
    if (!el) { return null; }
    var v = $(el).val();
    if (v === null) { return null; }
    v = String(v).trim().replace(/,/g, '');
    return v === '' ? null : Number(v);
  }

  function set(el, value) {
    if (!el) { return; }
    var instance = AutoNumeric.getAutoNumericElement(el);
    if (instance) { instance.set(value); } else { $(el).val(value); }
  }

  function r(v, acc) {
    var f = Math.pow(10, acc);
    return Math.round((v + Number.EPSILON) * f) / f;
  }

  /** The effective figures of one row: a blank New column means "keep what stock has". */
  function effective(tr) {
    var oldG = num(tr.find('.rvoldgweight').get(0)) || 0;
    var oldUnit = num(tr.find('.rvoldunitmaking').get(0)) || 0;
    var oldMaking = num(tr.find('.rvoldmaking').get(0)) || 0;

    var typedG = num(tr.find('.rvnewgweight').get(0));
    var typedUnit = num(tr.find('.rvnewunitmaking').get(0));
    var typedAmount = num(tr.find('.rvnewamount').get(0));

    var g = typedG === null ? oldG : typedG;
    var unit = oldUnit;

    // the rate is the authority - it is the only thing stock keeps
    if (typedUnit !== null) {
      unit = typedUnit;
    } else if (typedAmount !== null) {
      unit = g === 0 ? 0 : r(typedAmount / g, AACC);
    }

    return {
      oldG: oldG, oldUnit: oldUnit, oldMaking: oldMaking,
      g: g, unit: unit, making: r(unit * g, AACC),
      touched: typedG !== null || typedUnit !== null || typedAmount !== null
        || num(tr.find('.rvnewgweighttag').get(0)) !== null,
    };
  }

  function recalcRow(tr) {
    var e = effective(tr);
    var wNode = tr.find('.rvweightdiff').get(0);
    var aNode = tr.find('.rvamountdiff').get(0);

    if (!e.touched) {
      set(wNode, 0);
      set(aNode, 0);
      return;
    }

    set(wNode, r(e.g - e.oldG, WACC));
    set(aNode, r(e.making - e.oldMaking, AACC));
  }

  function totalcalc() {
    var rows = 0, oldG = 0, newG = 0, oldM = 0, newM = 0;

    // scoped to #table, never a bare $('tbody') - the layout has other tbody elements
    $('#table').find('tbody').find('tr').each(function () {
      var tr = $(this);
      var e = effective(tr);
      if (!e.touched) { return; }

      rows++;
      oldG += e.oldG;
      newG += e.g;
      oldM += e.oldMaking;
      newM += e.making;
    });

    $('#totalrows').val(rows);
    set($('#totaloldgweight').get(0), r(oldG, WACC));
    set($('#totalnewgweight').get(0), r(newG, WACC));
    set($('#totaloldmaking').get(0), r(oldM, AACC));
    set($('#totalnewmaking').get(0), r(newM, AACC));
    set($('#totalamountdiff').get(0), r(newM - oldM, AACC));

    $('#savemetalrevaluationbtn').prop('disabled', rows === 0);
  }

  // ---- row editing: rate and amount are bound both ways -------------------------------------

  $('#table').on('change keyup', '.rvnewgweight', function () {
    var tr = $(this).closest('tr');
    var g = num(this);

    if (g !== null) {
      // a NEW weight mirrors the printed tag (the house idiom)
      set(tr.find('.rvnewgweighttag').get(0), g);

      // keep the amount consistent with whatever rate is in force
      var e = effective(tr);
      set(tr.find('.rvnewamount').get(0), r(e.unit * g, AACC));
    }

    recalcRow(tr);
    totalcalc();
  });

  $('#table').on('change keyup', '.rvnewunitmaking', function () {
    var tr = $(this).closest('tr');
    var unit = num(this);

    if (unit !== null) {
      var e = effective(tr);
      set(tr.find('.rvnewamount').get(0), r(unit * e.g, AACC));
    }

    recalcRow(tr);
    totalcalc();
  });

  $('#table').on('change keyup', '.rvnewamount', function () {
    var tr = $(this).closest('tr');
    var amount = num(this);

    if (amount !== null) {
      var e = effective(tr);
      set(tr.find('.rvnewunitmaking').get(0), e.g === 0 ? 0 : r(amount / e.g, AACC));
    }

    recalcRow(tr);
    totalcalc();
  });

  $('#table').on('change keyup', '.rvnewgweighttag', function () {
    recalcRow($(this).closest('tr'));
    totalcalc();
  });

  // ---- search -------------------------------------------------------------------------------

  // Hidden rows stay in the DOM, so an untouched hidden row still posts its (blank) inputs and
  // is simply skipped by the writer - filtering never loses anything already typed.
  $('#rvsearch').on('change keyup', function () {
    var q = String($(this).val() || '').trim().toLowerCase();
    var shown = 0;

    $('#table').find('tbody').find('tr').each(function () {
      var match = q === '' || String($(this).data('search') || '').indexOf(q) !== -1;
      $(this).toggle(match);
      if (match) { shown++; }
    });

    $('#rvnomatch').toggle(shown === 0);
  });

  // ---- selection ----------------------------------------------------------------------------

  $('#rvcheckall').on('change', function () {
    var on = $(this).prop('checked');
    $('#table').find('tbody').find('tr:visible').find('.rvpick').prop('checked', on);
  });

  // ---- the bulk making adjustment -----------------------------------------------------------

  $('#bulkmode').on('change', function () {
    // a percentage on the rate is the same percentage on the amount, so the basis is irrelevant
    $('#bulkbasiswrap').toggle($(this).val() === 'fixed');
  }).trigger('change');

  /** Mirror of MetalRevaluationWriter::bulkRate(). */
  function bulkRate(oldUnit, g, mode, value, basis) {
    var n;

    if (mode === 'percent') {
      n = oldUnit * (1 + (value / 100));
    } else if (basis === 'item') {
      n = g === 0 ? oldUnit : oldUnit + (value / g);
    } else {
      n = oldUnit + value;
    }

    return Math.max(0, r(n, AACC));
  }

  $('#bulkapply').on('click', function () {
    var value = num($('#bulkvalue').get(0));

    if (value === null || isNaN(value)) {
      swal({ title: 'Enter a figure', text: 'Type how much to change making by first.', icon: 'warning' });
      return;
    }

    var mode = $('#bulkmode').val();
    var basis = $('#bulkbasis').val();
    var scope = $('#bulkscope').val();
    var applied = 0;

    $('#table').find('tbody').find('tr').each(function () {
      var tr = $(this);

      if (scope === 'selected' && !tr.find('.rvpick').prop('checked')) { return; }
      if (scope === 'visible' && !tr.is(':visible')) { return; }

      var e = effective(tr);
      // apply to the rate the piece has now, so clicking Apply twice is not compounded silently
      var rate = bulkRate(e.oldUnit, e.g, mode, value, basis);

      set(tr.find('.rvnewunitmaking').get(0), rate);
      set(tr.find('.rvnewamount').get(0), r(rate * e.g, AACC));

      recalcRow(tr);
      applied++;
    });

    totalcalc();

    if (applied === 0) {
      swal({
        title: 'No rows chosen',
        text: scope === 'selected' ? 'Tick the rows to change, or switch to "All rows shown".' : 'No rows are shown.',
        icon: 'warning',
      });
      return;
    }

    swal({
      title: 'Applied to ' + applied + (applied === 1 ? ' row' : ' rows'),
      text: 'Review the New Amount column, then Save Draft. Nothing has been written yet.',
      icon: 'success',
    });
  });

  totalcalc();

});
</script>
@endpush
