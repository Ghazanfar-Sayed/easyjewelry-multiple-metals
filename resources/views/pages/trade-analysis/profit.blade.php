{{-- Added after the port: salesreportprofitbycustomer — per customer, the making charged against the making cost of
     the pieces sold ($analysis->byParty(…, 'making_profit')); "View" opens the legacy By Party detail --}}
@extends('layouts.app')

@php
    $prefix = strtolower($analysis::NOUN).'report';
    $figures = ['qty', 'gweight', 'pweight', 'gold', 'making', 'making_cost', 'making_profit', 'margin'];
    $figures = $allMetals ? array_values(array_diff($figures, \App\Services\TradeAnalysis::GRAM_FIGURES)) : $figures;
@endphp

@section('content')
  <!-- Content Wrapper. Contains page content -->
  <div class="content-wrapper bg-light">
    <!-- Content Header (Page header) -->
    <section class="content-header">
      <div class="container-fluid">
        <div class="row mb-2">
          <div class="col-sm-12">
            <h1 class="text-bold text-primary"><i class="fas fa-hand-holding-usd mr-2"></i>{{ $metalTabs->title($analysis::NOUN.' Report Profit By '.$analysis::ROLE) }}</h1>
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
          Making profit = the making charged (VAT free, in {{ fetchcurrencyabb(1) }}) − the making cost of the pieces sold: the piece's making from its bill,
          the stock rate for a non-barcoded item — the Making Summary of the Profit &amp; Loss Statement, per customer. Margin = making profit ÷ making.
          The metal is not costed here: its value (Metal Value) is shown for reference only.
        </p>

        <hr class="my-3">

        <table class="table table-bordered table-striped table-hover shadow-sm" id="table" width="100%">
            <thead class="bg-gradient-info text-white text-center">
                <tr>
                    <th>{{ $analysis::ROLE }}</th>
                    <th>Type</th>
                    @include('pages.trade-analysis.cells', ['head' => true, 'names' => ['documents', ...$figures]])
                    <th>View</th>
                </tr>
            </thead>

            <tbody>
                @foreach ($report['rows'] as $row)
                    <tr>
                        <td>@if ($row['id'] > 0)<b>{{ $row['label'] }}</b>@else<i>{{ $row['label'] }}</i>@endif</td>
                        <td>{{ $row['type'] }}</td>
                        @include('pages.trade-analysis.cells', ['row' => $row, 'names' => ['documents', ...$figures]])
                        <td align="center">
                          @if ($row['id'] > 0)
                          <a type="button" class="btn btn-info btn-sm shadow-sm" href="{{ url('/'.$prefix.'bypartydetail').'?'.http_build_query(['id' => $row['id'], 'fromdate' => request('fromdate'), 'todate' => request('todate'), 'metal' => request('metal')]) }}" title="View Details"><i class="fas fa-eye"></i> View</a>
                          @endif
                        </td>
                    </tr>
                @endforeach
            </tbody>

            <tfoot class="bg-gradient-secondary text-white font-weight-bold">
                <tr>
                    <td colspan="2" class="text-right">Grand Total:</td>
                    @include('pages.trade-analysis.cells', ['row' => $report['totals'], 'names' => ['documents', ...$figures]])
                    <td></td>
                </tr>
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
  @include('pages.trade-analysis.script', ['title' => $metalTabs->title($analysis::NOUN.' Report Profit By '.$analysis::ROLE), 'columns' => range(0, count($figures) + 2)])
@endpush
