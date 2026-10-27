{{-- Added after the port — Trial Balance (App\Services\TrialBalanceService) --}}
@extends('layouts.app')

@push('head')
<style>
  .tb-options label { font-weight: 400; margin-right: 1.25rem; cursor: pointer; }
  @media print {
    .main-header, .main-sidebar, .main-footer, .content-header, .card-header, .daterangefilter, .tb-options, .tb-sheets { display: none !important; }
    .content-wrapper { margin-left: 0 !important; background: #fff !important; }
    .card { box-shadow: none !important; border: 0 !important; }
  }
</style>
@endpush

@section('content')
  <!-- Content Wrapper. Contains page content -->
  <div class="content-wrapper">
    <!-- Content Header (Page header) -->
    <section class="content-header">
      <div class="container-fluid">
        <div class="row mb-2">
          <div class="col-sm-6">
            <h1>Report</h1>
          </div>
        </div>
      </div><!-- /.container-fluid -->
    </section>

    <!-- Main content -->
    <section class="content">

      <!-- Default box -->
      <div class="card">
        <div class="card-header">
          <h3 class="card-title">Trial Balance
            <small class="d-block text-muted" style="font-weight:400">Every balance of the books on one date, Debit against Credit</small>
          </h3>
        </div>
        <div class="card-body">

        <div class="daterangefilter">
          <div class="row">

          <div class="col-md-3">
            <div class="input-group">
              <div class="input-group-prepend">
                <span class="input-group-text"><b>Dates</b></span>
              </div>
              <select class="form-control" id="dates">
                @foreach ($presets as $value => $label)
                  <option value="{{ $value }}" @selected($dates === $value)>{{ $label }}</option>
                @endforeach
              </select>
            </div>
          </div>

          <div class="col-md-2">
            <div class="input-group">
                <div class="input-group-prepend">
                      <span class="input-group-text"><b>From</b></span>
                    </div>
                    <input type="text" class="form-control" id="fromdate" value="{{ $getfromdate }}" autocomplete="off" placeholder="dd/mm/yyyy">
            </div>
          </div>

          <div class="col-md-2">
            <div class="input-group">
                    <div class="input-group-prepend">
                      <span class="input-group-text"><b>To</b></span>
                    </div>
                    <input type="text" class="form-control" id="todate" value="{{ $gettodate }}" autocomplete="off" placeholder="dd/mm/yyyy">
            </div>
          </div>

          <div class="col-md-2">
            <select class="form-control" id="branch">
            @if ((int) $rowuser->branch == 0)
                <option value="0">All</option>
                {!! fetchselectoption('tbl_branch', 'id', 'name') !!}
            @else
                <option value="{{ $rowuser->branch }}" selected>{{ fetchbranchname($rowuser->branch) }}</option>
            @endif
            </select>
          </div>

          <div class="col-md-1">
              <button type="button" class="btn btn-warning" style="width:100%" id="refresh">Refresh</button>
          </div>
          <div class="col-md-1">
              <button type="button" class="btn btn-danger" style="width:100%" onclick="window.location = window.location.pathname;">Clear</button>
          </div>
          <div class="col-md-1">
              <button type="button" class="btn btn-default" style="width:100%" onclick="window.print();"><i class="fas fa-print"></i> Print</button>
          </div>

          </div>

          {{-- these two only shape the currency sheet --}}
          <div class="tb-options mt-2" @if ($sheet !== 'currency') style="display:none" @endif>
            <label><input type="checkbox" id="zero" @checked($zero)> Show zero balances</label>
            <label><input type="checkbox" id="parties" @checked($parties)> Each party on its own line</label>
          </div>
        </div>

        <br>

        {{-- the sheets, like the tabs of a workbook: the same dates and branch on each --}}
        <ul class="nav nav-tabs tb-sheets mb-3">
          @foreach ($sheets as $key => [$label])
            <li class="nav-item">
              <a class="nav-link @if ($sheet === $key) active @endif"
                 href="{{ url('/trialbalance').'?'.http_build_query(array_merge(request()->query(), ['sheet' => $key])) }}">{{ $label }}</a>
            </li>
          @endforeach
        </ul>

        @if ($sheet === 'currency')
          @include('partials.trial-balance', [
              'tb' => $tb,
              'accuracy' => $amount_accuracy,
              'all' => $all,
              'link' => fn (array $row) => \App\Http\Controllers\Pages\TrialbalanceController::link($row, $tb, $branch),
          ])
        @else
          @include('partials.metal-ledger', [
              'ledger' => $ledger,
              'accuracy' => $weight_accuracy,
              'all' => $all,
          ])
        @endif

        </div>
        <!-- /.card-body -->

      </div>
      <!-- /.card -->

    </section>
    <!-- /.content -->
  </div>
  <!-- /.content-wrapper -->
@endsection

@push('scripts')
<script>
$(document).ready(function () {

  var branch = "{{ $branch }}";

  if (branch == "branch") {
    $("#branch").val(0);
  } else {
    $("#branch").val(branch);
  }

  $('#fromdate,#todate').datepicker({
     todayBtn: "linked",
     autoclose: true,
     todayHighlight: true,
     format: 'dd/mm/yyyy',
  });

  function refresh() {
    var query = "?dates=" + encodeURIComponent($("#dates").val());

    // only Custom sends dates; every other entry is worked out on the server and comes back in the boxes
    if ($("#dates").val() === "custom") {
      query += "&fromdate=" + encodeURIComponent($('#fromdate').val())
             + "&todate=" + encodeURIComponent($('#todate').val());
    }

    query += "&branch=" + encodeURIComponent($('#branch').val());

    // stay on the sheet that is open
    query += "&sheet={{ $sheet }}";

    if ($("#zero").is(":checked")) {
      query += "&zero=1";
    }
    if ($("#parties").is(":checked")) {
      query += "&parties=1";
    }

    window.location = window.location.pathname + query;
  }

  // as in QuickBooks: picking an entry runs the report, Custom waits for the From / To boxes
  $("#dates").on("change", function () {
    if ($(this).val() !== "custom") {
      refresh();
    } else {
      $("#fromdate").focus();
    }
  });

  // a date typed into either box is a custom range
  $("#fromdate,#todate").on("changeDate change", function () {
    $("#dates").val("custom");
  });

  $("#branch,#zero,#parties").on("change", refresh);
  $("#refresh").on("click", refresh);

});
</script>
@endpush
