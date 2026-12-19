{{-- Added after the port: salesreportbysupplier / purchasereportbysupplier — one row per supplier ($analysis->bySupplier()) --}}
@extends('layouts.app')

@php($prefix = strtolower($analysis::NOUN).'report')
@php($figures = $analysis->withStones(['qty', 'gweight', 'pweight', 'gold', 'making', 'making_per_g', 'net', 'share']))
@php($figures = $allMetals ? array_values(array_diff($figures, \App\Services\TradeAnalysis::GRAM_FIGURES)) : $figures)

@section('content')
  <!-- Content Wrapper. Contains page content -->
  <div class="content-wrapper bg-light">
    <!-- Content Header (Page header) -->
    <section class="content-header">
      <div class="container-fluid">
        <div class="row mb-2">
          <div class="col-sm-12">
            <h1 class="text-bold text-primary"><i class="fas fa-truck mr-2"></i>{{ $metalTabs->title($analysis::NOUN.' Report By Supplier') }}</h1>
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
          {{ $analysis::SUPPLIER_RULE }}
          {{ $analysis::NET_LABEL }} are VAT free in {{ fetchcurrencyabb(1) }}; the metal value counts on Fix {{ $analysis::DOCUMENT }}s only, an Unfix {{ $analysis::DOCUMENT }} counts its making only.
        </p>

        <hr class="my-3">

        <table class="table table-bordered table-striped table-hover shadow-sm" id="table" width="100%">
            <thead class="bg-gradient-info text-white text-center">
                <tr>
                    <th>Supplier</th>
                    @include('pages.trade-analysis.cells', ['head' => true, 'names' => $figures])
                    <th>Items</th>
                </tr>
            </thead>

            <tbody>
                @foreach ($report['rows'] as $row)
                    <tr>
                        <td>@if ($row['id'] > 0)<b>{{ $row['label'] }}</b>@else<i>{{ $row['label'] }}</i>@endif</td>
                        @include('pages.trade-analysis.cells', ['row' => $row, 'names' => $figures])
                        <td align="center">
                          <a type="button" class="btn btn-info btn-sm shadow-sm" href="{{ url('/'.$prefix.'byitemsummary').'?'.http_build_query(['fromdate' => request('fromdate'), 'todate' => request('todate'), 'supplier' => $row['id'], 'metal' => request('metal')]) }}" title="Items"><i class="fas fa-list"></i> Items</a>
                        </td>
                    </tr>
                @endforeach
            </tbody>

            <tfoot class="bg-gradient-secondary text-white font-weight-bold">
                <tr>
                    <td class="text-right">Grand Total:</td>
                    @include('pages.trade-analysis.cells', ['row' => $report['totals'], 'names' => $figures])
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
  @include('pages.trade-analysis.script', ['title' => $metalTabs->title($analysis::NOUN.' Report By Supplier'), 'columns' => range(0, count($figures))])
@endpush
