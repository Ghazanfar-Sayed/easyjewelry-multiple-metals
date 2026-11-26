{{-- Added after the port — Year-End Statement (App\Services\YearEndStatementService) --}}
@extends('layouts.app')

@push('head')
<style>
  @media print {
    .main-header, .main-sidebar, .main-footer, .content-header, .card-header, .ye-filter { display: none !important; }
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
          <h3 class="card-title">{{ $metalTabs->title('Year-End Statement') }}
            <small class="d-block text-muted" style="font-weight:400">The year's Profit &amp; Loss, Balance Sheet at the year end, trading summary and metal, ready to print</small>
          </h3>
        </div>
        <div class="card-body">

          <div class="row ye-filter mb-4">
            <div class="col-md-3">
              <div class="input-group">
                <div class="input-group-prepend">
                  <span class="input-group-text"><b>Year</b></span>
                </div>
                <select class="form-control" id="year">
                  @foreach ($years as $value => $label)
                    <option value="{{ $value }}" @selected($year === $value)>{{ $label }}</option>
                  @endforeach
                </select>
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

            <div class="col-md-5">
              <button type="button" class="btn btn-default" onclick="window.print();"><i class="fas fa-print"></i> Print</button>
              @if ($metalTabs->show() && ! $full)
                {{-- the whole pack: All metals, then every metal, one after another --}}
                <a class="btn btn-default" target="_blank"
                   href="{{ url()->current().'?'.http_build_query(array_merge(request()->query(), ['full' => 1, 'print' => 1])) }}"><i class="fas fa-print"></i> Print all metals</a>
              @endif
            </div>
          </div>

          @unless ($full)
            @include('partials.metal-tabs', ['metalTabs' => $metalTabs])
          @endunless

          @include('partials.year-end-statement', [
              'ye' => $ye,
              'parts' => $ye['parts'],
              'accuracy' => $amount_accuracy,
              'weight' => $weight_accuracy,
              'printedBy' => $rowuser->username ?? null,
              'link' => fn (array $line) => \App\Http\Controllers\Pages\TrialbalanceController::link($line, $ye, $branch),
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

  $("#year,#branch").on("change", function () {
    window.location = window.location.pathname + "?year=" + encodeURIComponent($("#year").val())
      + "&branch=" + encodeURIComponent($("#branch").val())
      + "&metal=" + encodeURIComponent("{{ $metalTabs->current }}");
  });

  @if (request()->boolean('print'))
    window.setTimeout(function () { window.print(); }, 600);
  @endif

});
</script>
@endpush
