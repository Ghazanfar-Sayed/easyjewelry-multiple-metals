{{-- Added after the port: salesreportbypurity / purchasereportbypurity — one row per karat ($analysis->byPurity()) --}}
@extends('layouts.app')

@php($prefix = strtolower($analysis::NOUN).'report')
@php($figures = ['qty', 'gweight', 'pweight', 'gold', 'making', 'making_per_g', 'net', 'share'])

@section('content')
  <!-- Content Wrapper. Contains page content -->
  <div class="content-wrapper bg-light">
    <!-- Content Header (Page header) -->
    <section class="content-header">
      <div class="container-fluid">
        <div class="row mb-2">
          <div class="col-sm-12">
            <h1 class="text-bold text-primary"><i class="fas fa-gem mr-2"></i>{{ $analysis::NOUN }} Report By Purity</h1>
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
          Grouped by the karat of the item; Purity is the purity actually moved (P.Weight ÷ G.Weight).
          {{ $analysis::NET_LABEL }} are VAT free in {{ fetchcurrencyabb(1) }}; the gold value counts on Fix {{ $analysis::DOCUMENT }}s only, an Unfix {{ $analysis::DOCUMENT }} counts its making only.
        </p>

        <hr class="my-3">

        <table class="table table-bordered table-striped table-hover shadow-sm" id="table" width="100%">
            <thead class="bg-gradient-info text-white text-center">
                <tr>
                    <th>Karat</th>
                    <th>Purity</th>
                    @include('pages.trade-analysis.cells', ['head' => true, 'names' => $figures])
                    <th>Items</th>
                </tr>
            </thead>

            <tbody>
                @foreach ($report['rows'] as $row)
                    <tr>
                        <td><b>{{ $row['label'] }}</b></td>
                        <td data-sort="{{ $row['purity'] }}">{{ number_format($row['purity'], 3) }}</td>
                        @include('pages.trade-analysis.cells', ['row' => $row, 'names' => $figures])
                        <td align="center">
                          <a type="button" class="btn btn-info btn-sm shadow-sm" href="{{ url('/'.$prefix.'byitemsummary').'?'.http_build_query(['fromdate' => request('fromdate'), 'todate' => request('todate'), 'karat' => $row['id']]) }}" title="Items"><i class="fas fa-list"></i> Items</a>
                        </td>
                    </tr>
                @endforeach
            </tbody>

            <tfoot class="bg-gradient-secondary text-white font-weight-bold">
                <tr>
                    <td class="text-right">Grand Total:</td>
                    <td>{{ number_format($report['totals']['purity'], 3) }}</td>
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
  @include('pages.trade-analysis.script', ['title' => $analysis::NOUN.' Report By Purity', 'columns' => range(0, 9)])
@endpush
