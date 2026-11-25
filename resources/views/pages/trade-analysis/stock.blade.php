{{-- Added after the port: purchasereportstockbysupplier — the stock on hand now by the party each piece came in from
     ($analysis->stockBySupplier()) --}}
@extends('layouts.app')

@php($figures = ['qty', 'gweight', 'pweight', 'making_cost', 'cost_per_g', 'share'])
@php($figures = $allMetals ? ['qty', 'making_cost'] : $figures)

@section('content')
  <!-- Content Wrapper. Contains page content -->
  <div class="content-wrapper bg-light">
    <!-- Content Header (Page header) -->
    <section class="content-header">
      <div class="container-fluid">
        <div class="row mb-2">
          <div class="col-sm-12">
            <h1 class="text-bold text-primary"><i class="fas fa-warehouse mr-2"></i>{{ $metalTabs->title($analysis::NOUN.' Report Stock By Supplier') }}</h1>
          </div>
        </div>
      </div>
    </section>

    <!-- Main content -->
    <section class="content">

      <!-- Default box -->
      <div class="card card-outline card-primary shadow-lg">
        <div class="card-header bg-gradient-primary text-white">
          <h3 class="card-title"><i class="fas fa-filter mr-1"></i> Filter Stock</h3>
        </div>
        <div class="card-body bg-white">

        @include('pages.trade-analysis.filter-bar', ['noDates' => true])

        <p class="text-muted small mt-3 mb-0">
          On hand now: the barcoded pieces not yet sold (as the branch stock page counts them), by the party each came in with —
          purchase bill or metal exchange, traced through branch transfers. Non-barcoded stock is pooled per item, so it is one row of its own.
          Making cost: the piece's making × its weight; the stock rate × the weight for non-barcoded stock. Share is of the pure weight.
        </p>

        <hr class="my-3">

        <table class="table table-bordered table-striped table-hover shadow-sm" id="table" width="100%">
            <thead class="bg-gradient-info text-white text-center">
                <tr>
                    <th>Supplier</th>
                    <th>Type</th>
                    @include('pages.trade-analysis.cells', ['head' => true, 'names' => $figures, 'labels' => ['qty' => 'Pieces']])
                </tr>
            </thead>

            <tbody>
                @foreach ($report['rows'] as $row)
                    <tr>
                        <td>@if ($row['id'] > 0)<b>{{ $row['label'] }}</b>@else<i>{{ $row['label'] }}</i>@endif</td>
                        <td>{{ $row['type'] }}</td>
                        @include('pages.trade-analysis.cells', ['row' => $row, 'names' => $figures])
                    </tr>
                @endforeach
            </tbody>

            <tfoot class="bg-gradient-secondary text-white font-weight-bold">
                <tr>
                    <td colspan="2" class="text-right">Grand Total:</td>
                    @include('pages.trade-analysis.cells', ['row' => $report['totals'], 'names' => $figures])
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
  @include('pages.trade-analysis.script', ['title' => $metalTabs->title('Stock By Supplier'), 'columns' => range(0, count($figures) + 1)])
@endpush
