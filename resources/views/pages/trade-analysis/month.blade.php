{{-- Added after the port: salesreportbymonth / purchasereportbymonth — every month of the range against the month before
     and last year ($analysis->byMonth()) --}}
@extends('layouts.app')

@php
    $prefix = strtolower($analysis::NOUN).'report';
    $figures = $analysis->withStones(['qty', 'gweight', 'pweight', 'gold', 'making', 'net']);
    $figures = $allMetals ? array_values(array_diff($figures, \App\Services\TradeAnalysis::GRAM_FIGURES)) : $figures;
    $measure = $report['measure'];
    // the Last Year cell in the unit of the figure compared on
    $measured = fn (float $value) => match ($measure) {
        'qty' => number_format($value, 0).' <b>PC(s)</b>',
        'gweight', 'pweight' => number_format($value, $weight_accuracy).' <b>g</b>',
        default => number_format($value, $amount_accuracy).' <b>'.e(fetchcurrencyabb(1)).'</b>',
    };
    $trend = fn (?float $change) => match ($change <=> 0) { 1 => 'text-success', -1 => 'text-danger', default => '' };
    $narrow = array_filter(['supplier' => request('supplier'), 'karat' => request('karat'), 'metal' => request('metal')], 'filled');
@endphp

@section('content')
  <!-- Content Wrapper. Contains page content -->
  <div class="content-wrapper bg-light">
    <!-- Content Header (Page header) -->
    <section class="content-header">
      <div class="container-fluid">
        <div class="row mb-2">
          <div class="col-sm-12">
            <h1 class="text-bold text-primary"><i class="fas fa-calendar-alt mr-2"></i>{{ $metalTabs->title($analysis::NOUN.' Report By Month') }}</h1>
          </div>
        </div>
      </div>
    </section>

    <!-- Main content -->
    <section class="content">

      <!-- Default box -->
      <div class="card card-outline card-primary shadow-lg">
        <div class="card-header bg-gradient-primary text-white">
          <h3 class="card-title"><i class="fas fa-filter mr-1"></i> Filter {{ $analysis::NOUN }} Report</h3>
        </div>
        <div class="card-body bg-white">

        @include('pages.trade-analysis.filter-bar')

        <p class="text-muted small mt-3 mb-0">
          {{ date('d/m/Y', strtotime($report['from'])) }} – {{ date('d/m/Y', strtotime($report['to'])) }}@if (! request('fromdate')) (empty From = the last 12 months)@endif.
          Each month is compared on {{ $analysis::measures()[$measure] }} with the month before and with the same days last year;
          a part month (its days in brackets) is compared with the same days. {{ $analysis::NET_LABEL }} are VAT free in {{ fetchcurrencyabb(1) }};
          the metal value counts on Fix {{ $analysis::DOCUMENT }}s only, an Unfix {{ $analysis::DOCUMENT }} counts its making only.
        </p>

        <hr class="my-3">

        <table class="table table-bordered table-striped table-hover shadow-sm" id="table" width="100%">
            <thead class="bg-gradient-info text-white text-center">
                <tr>
                    <th>Month</th>
                    @include('pages.trade-analysis.cells', ['head' => true, 'names' => $figures])
                    <th>vs Prev. Month</th>
                    <th>Last Year</th>
                    <th>vs Last Year</th>
                    <th>Items</th>
                </tr>
            </thead>

            <tbody>
                @foreach ($report['rows'] as $row)
                    <tr>
                        <td data-sort="{{ $row['id'] }}"><b>{{ $row['label'] }}</b></td>
                        @include('pages.trade-analysis.cells', ['row' => $row, 'names' => $figures])
                        <td data-sort="{{ $row['previous_change'] ?? '' }}" class="{{ $trend($row['previous_change']) }}">{{ $analysis::changeLabel($row['previous_change'], $row[$measure]) }}</td>
                        <td data-sort="{{ $row['last_year'] }}">{!! $measured($row['last_year']) !!}</td>
                        <td data-sort="{{ $row['last_year_change'] ?? '' }}" class="{{ $trend($row['last_year_change']) }}">{{ $analysis::changeLabel($row['last_year_change'], $row[$measure]) }}</td>
                        <td align="center">
                          <a type="button" class="btn btn-info btn-sm shadow-sm" href="{{ url('/'.$prefix.'byitemsummary').'?'.http_build_query(['fromdate' => date('d/m/Y', strtotime($row['from'])), 'todate' => date('d/m/Y', strtotime($row['to']))] + $narrow) }}" title="Items"><i class="fas fa-list"></i> Items</a>
                        </td>
                    </tr>
                @endforeach
            </tbody>

            @if ($report['rows'] !== [])
            @php
                $totals = $report['totals'];
            @endphp
            <tfoot class="bg-gradient-secondary text-white font-weight-bold">
                <tr>
                    <td class="text-right">Grand Total:</td>
                    @include('pages.trade-analysis.cells', ['row' => $totals, 'names' => $figures])
                    <td></td>
                    <td>{!! $measured($totals['last_year']) !!}</td>
                    <td>{{ $analysis::changeLabel($totals['last_year_change'], $totals[$measure]) }}</td>
                    <td></td>
                </tr>
            </tfoot>
            @endif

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
  @include('pages.trade-analysis.script', ['title' => $metalTabs->title($analysis::NOUN.' Report By Month'), 'columns' => range(0, count($figures) + 3)])
@endpush
