{{-- Added after the port: one page of "VAT Reports" ($register, a VatRegisterService::REGISTERS key) — vatreportsales,
     vatreportzerorated, vatreportsalesreturns, vatreportpurchases, vatreportpurchasereturns, vatreportexpenses,
     vatreportpaid, vatreportreceived (VatRegisterController) --}}
@extends('layouts.app')

@php
    $layout = $lines ? $meta['lines'] : ['text' => $meta['text'], 'weights' => [], 'figures' => $meta['figures']];
    $figures = $layout['figures'];
    $abb = e(fetchcurrencyabb(1));
    $money = fn (float $value): string => number_format($value, $amount_accuracy).' <b>'.$abb.'</b>';
    $hasReturns = in_array(-1, array_column($report['rows'], 'sign'), true);
    $footer = in_array(-1, array_column($shown['rows'], 'sign'), true) ? ['documents' => 'Documents', 'returns' => 'Returns', 'net' => 'Net'] : ['net' => 'Total'];
    $columns = 2 + count($layout['text']) + count($layout['weights']) + count($figures);
    $filters = array_filter(['fromdate' => request('fromdate'), 'todate' => request('todate'), 'branch' => request('branch')], 'filled');
    $period = date('d/m/Y', strtotime(todbdate(request('fromdate'), '1970-01-01'))).' to '.date('d/m/Y', strtotime(todbdate(request('todate'), date('Y-m-d'))));
    $documentCount = count(array_unique(array_map(fn (array $row): string => $row['kind'].'#'.$row['id'], $report['rows'])));
    $boxColors = ['bg-info', 'bg-success', 'bg-warning', 'bg-primary'];
@endphp

@section('content')
  <!-- Content Wrapper. Contains page content -->
  <div class="content-wrapper bg-light">
    <!-- Content Header (Page header) -->
    <section class="content-header">
      <div class="container-fluid">
        <div class="row mb-2">
          <div class="col-sm-8">
            <h1 class="text-bold text-primary"><i class="fas fa-percent mr-2"></i>{{ $meta['title'] }}</h1>
          </div>
          <div class="col-sm-4 text-right">
            <a class="btn btn-outline-primary" href="{{ url('/vatreport').($filters ? '?'.http_build_query($filters) : '') }}"><i class="fas fa-arrow-left mr-1"></i> VAT Report</a>
          </div>
        </div>
      </div>
    </section>

    <!-- Main content -->
    <section class="content">

      <!-- Default box -->
      <div class="card card-outline card-primary shadow-lg">
        <div class="card-header bg-gradient-primary text-white">
          <h3 class="card-title"><i class="fas fa-filter mr-1"></i> {{ $meta['title'] }}</h3>
        </div>
        <div class="card-body bg-white">

        <div class="text-center mb-3">
          @foreach ($quarters as $i => [$label, $from, $to])
            <button type="button" class="btn {{ ['btn-info', 'btn-success', 'btn-primary', 'btn-danger'][$i % 4] }} m-1 px-4 shadow-sm" onclick="setPresetDates('{{ $from }}', '{{ $to }}')">{{ $label }}</button>
          @endforeach
        </div>

        <div class="daterangefilter">
          <div class="row">
            <div class="col-md-4">
              <div class="input-group">
                  <div class="input-group-prepend">
                    <span class="input-group-text bg-primary text-white"><b>From</b></span>
                  </div>
                  <input type="text" class="form-control" id="fromdate" value="{{ request('fromdate') ?? '' }}" autocomplete="off" placeholder="dd/mm/yyyy">
              </div>
            </div>

            <div class="col-md-4">
              <div class="input-group">
                  <input type="text" class="form-control" id="todate" value="{{ request('todate') ?? '' }}" autocomplete="off" placeholder="dd/mm/yyyy">
                  <div class="input-group-append">
                    <span class="input-group-text bg-primary text-white"><b>To</b></span>
                  </div>
              </div>
            </div>

            @if ($branch == 0)
            <div class="col-md-2">
              <select class="form-control" id="branch" autocomplete="off">
                  <option value="0">All branches</option>
                  @foreach (\App\Filament\Support\LegacyOptions::branches() as $id => $name)
                      <option value="{{ $id }}" @selected((string) $id === (string) request('branch'))>{{ $name }}</option>
                  @endforeach
              </select>
            </div>
            @endif

            <div class="col-md-1">
                <button type="button" class="btn bg-gradient-warning btn-block text-white font-weight-bold" id="filterbydate"><i class="fas fa-search"></i> Filter</button>
            </div>
            <div class="col-md-1">
                <button type="button" class="btn bg-gradient-danger btn-block font-weight-bold" onclick="window.location = window.location.pathname;"><i class="fas fa-redo"></i> Clear</button>
            </div>
          </div>
        </div>

        <p class="text-muted small mt-3 mb-0">
          {{ $meta['note'] }} Amounts are VAT free unless headed VAT / Total, in {{ fetchcurrencyabb(1) }}.
        </p>

        <hr class="my-3">

        {{-- Summary: the totals, then by month and by each of the register's breakdown columns (Fix / Unfix, VAT Code, …) --}}
        <h5 class="text-bold mb-1">Summary</h5>
        <p class="text-muted small">
          {{ $period }}@if ($meta['line']) &mdash; adds up to <b>{{ $meta['line'] }}</b> on the VAT Report @endif
        </p>
        <div class="row">
          <div class="col-md-3 col-sm-6">
            <div class="small-box bg-secondary"><div class="inner"><h4>{{ number_format($documentCount) }}</h4><p>Documents</p></div></div>
          </div>
          @foreach ($meta['figures'] as $name => $label)
          <div class="col-md-3 col-sm-6">
            <div class="small-box {{ $boxColors[$loop->index % 4] }}"><div class="inner"><h4>{!! $money($report['totals']['net'][$name]) !!}</h4><p>{{ $label }}@if ($hasReturns) (net of returns)@endif</p></div></div>
          </div>
          @endforeach
        </div>

        <div class="row">
          @foreach ([['By Month', 'Month', $summary['months']], ...array_map(fn ($title, $groups) => ['By '.$title, $title, $groups], array_keys($summary['breakdowns']), $summary['breakdowns'])] as [$heading, $first, $groups])
          <div class="col-lg-6">
            <h6 class="text-bold">{{ $heading }}</h6>
            <table class="table table-sm table-bordered table-striped">
              <thead class="bg-light">
                <tr>
                  <th>{{ $first }}</th>
                  <th class="text-right">Documents</th>
                  @foreach ($meta['figures'] as $label)
                    <th class="text-right">{{ $label }}</th>
                  @endforeach
                </tr>
              </thead>
              <tbody>
                @forelse ($groups as $group)
                <tr>
                  <td>{{ $group['label'] }}</td>
                  <td class="text-right">{{ number_format($group['count']) }}</td>
                  @foreach (array_keys($meta['figures']) as $name)
                    <td class="text-right">{!! $money($group[$name]) !!}</td>
                  @endforeach
                </tr>
                @empty
                <tr><td colspan="{{ 2 + count($meta['figures']) }}" class="text-muted">Nothing in this period.</td></tr>
                @endforelse
              </tbody>
            </table>
          </div>
          @endforeach
        </div>

        <hr class="my-3">

        @isset ($meta['lines'])
        <ul class="nav nav-pills mb-3">
          <li class="nav-item"><a class="nav-link {{ $lines ? '' : 'active' }}" href="{{ url()->current().($filters ? '?'.http_build_query($filters) : '') }}">Documents</a></li>
          <li class="nav-item"><a class="nav-link {{ $lines ? 'active' : '' }}" href="{{ url()->current().'?'.http_build_query($filters + ['show' => 'lines']) }}">{{ $register === 'expenses' ? 'Lines (every account)' : 'Lines (every item)' }}</a></li>
        </ul>
        @endisset

        <table class="table table-bordered table-striped table-hover shadow-sm" id="table" width="100%">
            <thead class="bg-gradient-info text-white text-center">
                <tr>
                    <th>Date &amp; Time</th>
                    <th>Document</th>
                    @foreach ($layout['text'] as $label)
                        <th>{{ $label }}</th>
                    @endforeach
                    @foreach ($layout['weights'] as $label)
                        <th>{{ $label }}</th>
                    @endforeach
                    @foreach ($figures as $label)
                        <th>{{ $label }}</th>
                    @endforeach
                    <th>View</th>
                </tr>
            </thead>

            <tbody>
                @foreach ($shown['rows'] as $row)
                    @php
                        $link = \App\Http\Controllers\Pages\VatRegisterController::documentUrl($row['kind'], $row['id']);
                    @endphp
                    <tr>
                        <td data-sort="{{ $row['date'] }}">{{ report_datetime($row['date'], $row['created_at'] ?? null) }}</td>
                        <td>@if ($row['sign'] < 0)<i>{{ $row['document'] }}</i>@else<b>{{ $row['document'] }}</b>@endif</td>
                        @foreach (array_keys($layout['text']) as $name)
                            <td>{{ is_float($row[$name] ?? null) ? round($row[$name], 3) : ($row[$name] ?? '') }}</td>
                        @endforeach
                        @foreach (array_keys($layout['weights']) as $name)
                            <td data-sort="{{ $row[$name] }}" class="text-right">{{ number_format($row[$name], $weight_accuracy) }} <b>g</b></td>
                        @endforeach
                        @foreach (array_keys($figures) as $name)
                            <td data-sort="{{ $row[$name] }}" @class(['text-right', 'text-danger' => $row[$name] < 0])>{!! $money($row[$name]) !!}</td>
                        @endforeach
                        <td align="center">
                          @if ($link)
                          <a type="button" class="btn btn-info btn-sm shadow-sm" href="{{ $link }}" target="_blank" title="View"><i class="fas fa-eye"></i> View</a>
                          @endif
                        </td>
                    </tr>
                @endforeach
            </tbody>

            <tfoot class="bg-gradient-secondary text-white font-weight-bold">
                @foreach ($footer as $total => $label)
                <tr>
                    <td colspan="{{ 2 + count($layout['text']) + count($layout['weights']) }}" class="text-right">{{ $label }}:</td>
                    @foreach (array_keys($figures) as $name)
                        <td class="text-right">{!! $money($shown['totals'][$total][$name]) !!}</td>
                    @endforeach
                    <td></td>
                </tr>
                @endforeach
            </tfoot>

        </table>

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
function setPresetDates(from, to) {
    $('#fromdate').val(from);
    $('#todate').val(to);
}

$(document).ready(function(){

    $('#table').DataTable({
        "scrollX": true,
        dom: 'Bfrtip',
        paging: false,
        "order": [],
        buttons: ['copy', 'csv', 'excel', 'pdf', 'print'].map(function (extend) {
            return { extend: extend, className: 'btn btn-secondary', exportOptions: {columns: @json(range(0, $columns - 1))}, title: @json($meta['title'].' — '.$period), footer: true };
        })
    });

    $('#fromdate,#todate').datepicker({
       todayBtn: "linked",
       autoclose: true,
       todayHighlight: true,
       format: 'dd/mm/yyyy',
    });

   $("#filterbydate").on("click", function () {
    var query = {fromdate: $('#fromdate').val(), todate: $('#todate').val()};
    if ($('#branch').length) {
        query.branch = $('#branch').val();
    }
    @if ($lines)
    query.show = 'lines';
    @endif
    window.location = window.location.pathname + "?" + $.param(query);
   });

});
</script>
@endpush
