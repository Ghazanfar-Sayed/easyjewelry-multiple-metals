{{-- Added after the port — Financial Statements (App\Services\FinancialStatementsService) --}}
@extends('layouts.app')

@push('head')
<style>
  .fs-options label { font-weight: 400; margin: .4rem 1.25rem 0 0; cursor: pointer; }
  @media print {
    .main-header, .main-sidebar, .main-footer, .content-header, .card-header, .fs-filter, .fs-tabs { display: none !important; }
    .content-wrapper { margin-left: 0 !important; background: #fff !important; padding: 0 !important; }
    .content, .card-body { padding: 0 !important; }
    .card { box-shadow: none !important; border: 0 !important; margin: 0 !important; }
  }
</style>
@endpush

@section('content')
  <div class="content-wrapper">
    <section class="content-header">
      <div class="container-fluid">
        <div class="row mb-2">
          <div class="col-sm-6">
            <h1>Report</h1>
          </div>
        </div>
      </div>
    </section>

    <section class="content">
      <div class="card">
        <div class="card-header">
          <h3 class="card-title">Financial Statements
            <small class="d-block text-muted" style="font-weight:400">Profit &amp; Loss, Balance Sheet, Cash Flows and Changes in Equity for any period, ready to print</small>
          </h3>
        </div>
        <div class="card-body">

          <div class="fs-filter mb-3">
            <div class="row">
              <div class="col-md-2">
                <div class="input-group">
                  <div class="input-group-prepend"><span class="input-group-text"><b>From</b></span></div>
                  <input type="text" class="form-control" id="fromdate" value="{{ $getfromdate }}" autocomplete="off" placeholder="dd/mm/yyyy">
                </div>
              </div>
              <div class="col-md-2">
                <div class="input-group">
                  <div class="input-group-prepend"><span class="input-group-text"><b>To</b></span></div>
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
              <div class="col-md-2">
                <div class="input-group">
                  <div class="input-group-prepend"><span class="input-group-text"><b>Compare</b></span></div>
                  <select class="form-control" id="compare">
                    @foreach ($compareOptions as $value => $label)
                      <option value="{{ $value }}" @selected($compare === $value)>{{ $label }}</option>
                    @endforeach
                  </select>
                </div>
              </div>
              <div class="col-md-1">
                <button type="button" class="btn btn-warning" style="width:100%" id="refresh">Refresh</button>
              </div>
              <div class="col-md-1">
                <button type="button" class="btn btn-danger" style="width:100%" onclick="window.location = window.location.pathname;">Clear</button>
              </div>
              <div class="col-md-2">
                <div class="btn-group" style="width:100%">
                  <button type="button" class="btn btn-default" onclick="window.print();"><i class="fas fa-print"></i> Print</button>
                  @unless ($all)
                    <a class="btn btn-default" target="_blank"
                       href="{{ url()->current().'?'.http_build_query(array_merge(request()->query(), ['all' => 1, 'print' => 1])) }}"><i class="fas fa-print"></i> Print all statements</a>
                  @endunless
                </div>
              </div>
            </div>
            <div class="fs-options">
              <label @if ($tab !== 'pnl' && ! $all) style="display:none" @endif><input type="checkbox" id="pct" @checked($pct)> % of Income</label>
            </div>
          </div>

          @if ($all)
            <p class="fs-tabs"><a href="{{ url()->current().'?'.http_build_query(array_diff_key(request()->query(), ['all' => 1, 'print' => 1])) }}">&larr; Back to the statements</a></p>
          @else
            <ul class="nav nav-tabs fs-tabs mb-3">
              @foreach ($tabs as $key => $label)
                <li class="nav-item">
                  <a class="nav-link @if ($tab === $key) active @endif"
                     href="{{ url()->current().'?'.http_build_query(array_merge(request()->query(), ['tab' => $key])) }}">{{ $label }}</a>
                </li>
              @endforeach
            </ul>
          @endif

          @include('partials.financial-statements', [
              'fs' => $fs,
              'accuracy' => $amount_accuracy,
              'show' => $all ? array_keys($statements) : [$tab],
              'pack' => $all,
              'printedBy' => $rowuser->username ?? null,
              'link' => fn (array $line) => \App\Http\Controllers\Pages\TrialbalanceController::link($line, $fs, $branch),
          ])

        </div>
      </div>
    </section>
  </div>
@endsection

@push('scripts')
<script>
$(document).ready(function () {

  var branch = "{{ $branch }}";
  $("#branch").val(branch == "branch" ? 0 : branch);

  $('#fromdate,#todate').datepicker({
     todayBtn: "linked",
     autoclose: true,
     todayHighlight: true,
     format: 'dd/mm/yyyy',
  });

  function refresh() {
    var query = "?fromdate=" + encodeURIComponent($("#fromdate").val())
      + "&todate=" + encodeURIComponent($("#todate").val())
      + "&branch=" + encodeURIComponent($("#branch").val())
      + "&compare=" + encodeURIComponent($("#compare").val())
      + "&tab={{ $tab }}";
    if ($("#pct").is(":checked")) {
      query += "&pct=1";
    }
    @if ($all)
      query += "&all=1";
    @endif
    window.location = window.location.pathname + query;
  }

  $("#branch,#compare,#pct").on("change", refresh);
  $("#refresh").on("click", refresh);

  @if (request()->boolean('print'))
    window.setTimeout(function () { window.print(); }, 600);
  @endif

});
</script>
@endpush
