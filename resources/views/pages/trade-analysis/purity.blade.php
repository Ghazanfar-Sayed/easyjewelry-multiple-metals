{{-- Added after the port: salesreportbypurity / purchasereportbypurity — one row per karat ($analysis->byPurity()) --}}
@extends('layouts.app')

@php($prefix = strtolower($analysis::NOUN).'report')
@php($figures = $analysis->withStones(['qty', 'gweight', 'pweight', 'gold', 'making', 'making_per_g', 'net', 'share']))
@php($figures = $allMetals ? array_values(array_diff($figures, \App\Services\TradeAnalysis::GRAM_FIGURES)) : $figures)
{{-- "All metals": a Metal column instead of the purity moved (a gram ratio) --}}
@php($lead = 2)

@section('content')
  <!-- Content Wrapper. Contains page content -->
  <div class="content-wrapper bg-light">
    <!-- Content Header (Page header) -->
    <section class="content-header">
      <div class="container-fluid">
        <div class="row mb-2">
          <div class="col-sm-12">
            <h1 class="text-bold text-primary"><i class="fas fa-gem mr-2"></i>{{ $metalTabs->title($analysis::NOUN.' Report By Purity') }}</h1>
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
          Grouped by the metal and the karat of the item; Purity is the purity actually moved (P.Weight ÷ G.Weight).
          {{ $analysis::NET_LABEL }} are VAT free in {{ fetchcurrencyabb(1) }}; the metal value counts on Fix {{ $analysis::DOCUMENT }}s only, an Unfix {{ $analysis::DOCUMENT }} counts its making only.
        </p>

        <hr class="my-3">

        <table class="table table-bordered table-striped table-hover shadow-sm" id="table" width="100%">
            <thead class="bg-gradient-info text-white text-center">
                <tr>
                    @if ($allMetals)
                    <th>Metal</th>
                    @endif
                    <th>Karat</th>
                    @unless ($allMetals)
                    <th>Purity</th>
                    @endunless
                    @include('pages.trade-analysis.cells', ['head' => true, 'names' => $figures])
                    <th>Items</th>
                </tr>
            </thead>

            <tbody>
                @foreach ($report['rows'] as $row)
                    <tr>
                        @if ($allMetals)
                        <td data-sort="{{ $row['metal_order'] }}">{{ $row['metal_label'] }}</td>
                        @endif
                        <td><b>{{ $row['label'] }}</b></td>
                        @unless ($allMetals)
                        <td data-sort="{{ $row['purity'] }}">{{ number_format($row['purity'], 3) }}</td>
                        @endunless
                        @include('pages.trade-analysis.cells', ['row' => $row, 'names' => $figures])
                        <td align="center">
                          <a type="button" class="btn btn-info btn-sm shadow-sm" href="{{ url('/'.$prefix.'byitemsummary').'?'.http_build_query(['fromdate' => request('fromdate'), 'todate' => request('todate'), 'karat' => $row['id'], 'metal' => $allMetals ? \App\Support\MetalTabs::key($row['metal']) : request('metal')]) }}" title="Items"><i class="fas fa-list"></i> Items</a>
                        </td>
                    </tr>
                @endforeach
            </tbody>

            <tfoot class="bg-gradient-secondary text-white font-weight-bold">
                <tr>
                    <td class="text-right" @if ($allMetals) colspan="2" @endif>Grand Total:</td>
                    @unless ($allMetals)
                    <td>{{ number_format($report['totals']['purity'], 3) }}</td>
                    @endunless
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
  @include('pages.trade-analysis.script', ['title' => $metalTabs->title($analysis::NOUN.' Report By Purity'), 'columns' => range(0, $lead + count($figures) - 1)])
@endpush
