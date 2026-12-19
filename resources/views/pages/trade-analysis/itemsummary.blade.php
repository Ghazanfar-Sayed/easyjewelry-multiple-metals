{{-- Added after the port: salesreportbyitemsummary / purchasereportbyitemsummary — one row per item, optionally of one
     supplier / karat ($analysis->byItem()) --}}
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
            <h1 class="text-bold text-primary"><i class="fas fa-boxes mr-2"></i>{{ $metalTabs->title($analysis::NOUN.' Report Item Summary') }}</h1>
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
          Biggest first. {{ $analysis::NET_LABEL }} are VAT free in {{ fetchcurrencyabb(1) }}; the metal value counts on Fix {{ $analysis::DOCUMENT }}s only, an Unfix {{ $analysis::DOCUMENT }} counts its making only.
        </p>

        <hr class="my-3">

        <table class="table table-bordered table-striped table-hover shadow-sm" id="table" width="100%">
            <thead class="bg-gradient-info text-white text-center">
                <tr>
                    <th>Item Code</th>
                    <th>Item Description</th>
                    <th>Karat</th>
                    @include('pages.trade-analysis.cells', ['head' => true, 'names' => $figures])
                    <th>View</th>
                </tr>
            </thead>

            <tbody>
                @foreach ($report['rows'] as $row)
                    <tr>
                        <td><b>{{ $row['label'] }}</b></td>
                        <td>{{ $row['description'] }}</td>
                        <td>{{ $row['karat'] }}</td>
                        @include('pages.trade-analysis.cells', ['row' => $row, 'names' => $figures])
                        <td align="center">
                          <a type="button" class="btn btn-info btn-sm shadow-sm" href="{{ url('/'.$prefix.'byitemdetail').'?'.http_build_query(['id' => $row['id'], 'fromdate' => request('fromdate'), 'todate' => request('todate'), 'metal' => request('metal')]) }}" title="View Details"><i class="fas fa-eye"></i> View</a>
                        </td>
                    </tr>
                @endforeach
            </tbody>

            <tfoot class="bg-gradient-secondary text-white font-weight-bold">
                <tr>
                    <td colspan="3" class="text-right">Grand Total:</td>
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
  @include('pages.trade-analysis.script', ['title' => $metalTabs->title($analysis::NOUN.' Report Item Summary'), 'columns' => range(0, count($figures) + 2)])
@endpush
