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
          <input type="hidden" name="revaluationid" value="{{ $draft->id ?? 0 }}">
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

              <br>

              <div class="callout callout-info" style="margin-bottom:10px">
                Leave a row's <b>New G.Weight</b> empty to leave that piece alone. Saving stores a
                draft only — stock does not change until the revaluation is approved and posted.
              </div>

              <div class="table-responsive">
                <table class="table table-bordered table-striped table-sm" id="table">
                  <thead>
                    <tr>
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
                      <th style="background-color:#fff3cd">New Amount</th>
                      <th>Weight Difference</th>
                      <th>Amount Difference</th>
                    </tr>
                  </thead>
                  <tbody>
                    @foreach ($rows as $row)
                      @php($line = $draftLines[(int) $row->id] ?? null)
                      <tr>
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
                        <td><input class="form-control autonumericamount rvunitmaking" value="{{ $row->unitmaking }}" readonly tabindex="-1"></td>
                        <td><input class="form-control autonumericweight rvoldpweight" value="{{ $row->pweight }}" readonly tabindex="-1"></td>
                        <td><input class="form-control autonumericamount rvoldmaking" value="{{ $row->making }}" readonly tabindex="-1"></td>
                        <td style="background-color:#fffdf5">
                          <input class="form-control autonumericweight rvnewgweight" name="revalnewgweight[]"
                                 value="{{ $line->new_gweight ?? '' }}" autocomplete="off">
                        </td>
                        <td style="background-color:#fffdf5">
                          <input class="form-control autonumericweight rvnewgweighttag" name="revalnewgweighttag[]"
                                 value="{{ $line->new_gweighttag ?? '' }}" autocomplete="off">
                        </td>
                        <td style="background-color:#fffdf5">
                          <input class="form-control autonumericamount rvnewamount" name="revalnewamount[]"
                                 value="{{ $line->new_making ?? '' }}" autocomplete="off">
                        </td>
                        <td><input class="form-control autonumericweightsigned rvweightdiff" value="{{ $line->weight_difference ?? 0 }}" readonly tabindex="-1"></td>
                        <td><input class="form-control autonumericamountsigned rvamountdiff" value="{{ $line->amount_difference ?? 0 }}" readonly tabindex="-1"></td>
                      </tr>
                    @endforeach
                  </tbody>
                </table>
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
                  <label>Weight Difference</label>
                  <input type="text" class="form-control autonumericweightsigned" id="totalweightdiff" value="0" readonly>
                </div>
                <div class="col-md-2">
                  <label>Old Making</label>
                  <input type="text" class="form-control autonumericamount" id="totaloldmaking" value="0" readonly>
                </div>
                <div class="col-md-2">
                  <label>Amount Difference</label>
                  <input type="text" class="form-control autonumericamountsigned" id="totalamountdiff" value="0" readonly>
                </div>
              </div>

              <br>

              <button type="submit" class="btn btn-success btn-flat" id="savemetalrevaluation"
                      name="savemetalrevaluation" value="1" style="float:right" disabled>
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

  var weight_accuracy = {{ (int) $weight_accuracy }};
  var amount_accuracy = {{ (int) $amount_accuracy }};

  const autonumericweight = {
    modifyValueOnWheel: false,
    unformatOnSubmit: true,
    minimumValue: 0,
    decimalPlaces: weight_accuracy,
  };

  const autonumericamount = {
    modifyValueOnWheel: false,
    unformatOnSubmit: true,
    minimumValue: 0,
    decimalPlaces: amount_accuracy,
  };

  // the difference boxes are the only ones that may go negative
  const autonumericweightsigned = {
    modifyValueOnWheel: false,
    unformatOnSubmit: true,
    decimalPlaces: weight_accuracy,
  };

  const autonumericamountsigned = {
    modifyValueOnWheel: false,
    unformatOnSubmit: true,
    decimalPlaces: amount_accuracy,
  };

  // Initialised ONCE per class over the whole table rather than once per row: every row is
  // rendered server-side in one shot here, unlike the legacy pages that append rows one at a time.
  AutoNumeric.multiple(".autonumericweight", null, autonumericweight);
  AutoNumeric.multiple(".autonumericamount", null, autonumericamount);
  AutoNumeric.multiple(".autonumericweightsigned", null, autonumericweightsigned);
  AutoNumeric.multiple(".autonumericamountsigned", null, autonumericamountsigned);

  function num(el) {
    var v = $(el).val();
    return v === '' || v === null ? null : Number(String(v).replace(/,/g, ''));
  }

  function set(el, value) {
    var instance = AutoNumeric.getAutoNumericElement(el);
    if (instance) {
      instance.set(value);
    } else {
      $(el).val(value);
    }
  }

  /** Steps 5 and 6 — recompute one row, then the footer. */
  function recalcRow(tr) {
    var oldG = num(tr.find('.rvoldgweight').get(0)) || 0;
    var oldMaking = num(tr.find('.rvoldmaking').get(0)) || 0;
    var newG = num(tr.find('.rvnewgweight').get(0));
    var newAmt = num(tr.find('.rvnewamount').get(0));

    // a blank New G.Weight means "untouched", never zero
    if (newG === null) {
      set(tr.find('.rvweightdiff').get(0), 0);
      set(tr.find('.rvamountdiff').get(0), 0);
      return;
    }

    set(tr.find('.rvweightdiff').get(0), newG - oldG);
    set(tr.find('.rvamountdiff').get(0), (newAmt === null ? 0 : newAmt) - oldMaking);
  }

  function totalcalc() {
    var rows = 0, oldG = 0, newG = 0, wdiff = 0, oldM = 0, adiff = 0;

    // scoped to #table, never a bare $('tbody') — the layout has other tbody elements
    $('#table').find('tbody').find('tr').each(function () {
      var tr = $(this);
      var typed = num(tr.find('.rvnewgweight').get(0));

      if (typed === null) {
        return;
      }

      rows++;
      oldG += num(tr.find('.rvoldgweight').get(0)) || 0;
      newG += typed;
      wdiff += num(tr.find('.rvweightdiff').get(0)) || 0;
      oldM += num(tr.find('.rvoldmaking').get(0)) || 0;
      adiff += num(tr.find('.rvamountdiff').get(0)) || 0;
    });

    $('#totalrows').val(rows);
    set($('#totaloldgweight').get(0), oldG);
    set($('#totalnewgweight').get(0), newG);
    set($('#totalweightdiff').get(0), wdiff);
    set($('#totaloldmaking').get(0), oldM);
    set($('#totalamountdiff').get(0), adiff);

    $('#savemetalrevaluation').prop('disabled', rows === 0);
  }

  // Step 4: the New G.Weight drives the tag and the amount; both can then be overridden.
  $('#table').on('change keyup', '.rvnewgweight', function () {
    var tr = $(this).closest('tr');
    var newG = num(this);

    if (newG !== null) {
      set(tr.find('.rvnewgweighttag').get(0), newG);

      var unit = num(tr.find('.rvunitmaking').get(0)) || 0;
      set(tr.find('.rvnewamount').get(0), unit * newG);
    }

    recalcRow(tr);
    totalcalc();
  });

  $('#table').on('change keyup', '.rvnewamount, .rvnewgweighttag', function () {
    recalcRow($(this).closest('tr'));
    totalcalc();
  });

  totalcalc();

});
</script>
@endpush
