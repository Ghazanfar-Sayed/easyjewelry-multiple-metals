{{-- Added after the port: salesreportrepeatcustomers — the parties with at least $min documents, optionally of one nationality
     ($analysis->byParty(…, 'documents', $min, ?nationality)); "View" opens the legacy By Party detail --}}
@extends('layouts.app')

@php
    $prefix = strtolower($analysis::NOUN).'report';
    $figures = $analysis->withStones(['qty', 'gweight', 'net', 'average']);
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
            <h1 class="text-bold text-primary"><i class="fas fa-redo mr-2"></i>{{ $metalTabs->title($analysis::NOUN.' Report — Repeat '.$analysis::ROLE.'s') }}</h1>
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

        @include('pages.trade-analysis.filter-bar', ['numbers' => ['mininvoices' => ['At least', '2']]])

        <p class="text-muted small mt-3 mb-0">
          The {{ strtolower($analysis::ROLE) }}s with at least {{ $min }} {{ $analysis::DOCUMENT }}s in the period, most {{ $analysis::DOCUMENT }}s first.
          {{ $analysis::NET_LABEL }} are VAT free in {{ fetchcurrencyabb(1) }}; Avg = {{ strtolower($analysis::NET_LABEL) }} ÷ {{ $analysis::DOCUMENT }}s.
        </p>

        <hr class="my-3">

        <table class="table table-bordered table-striped table-hover shadow-sm" id="table" width="100%">
            <thead class="bg-gradient-info text-white text-center">
                <tr>
                    <th>{{ $analysis::ROLE }}</th>
                    <th>Nationality</th>
                    <th>Type</th>
                    @include('pages.trade-analysis.cells', ['head' => true, 'names' => ['documents']])
                    <th>First</th>
                    <th>Last</th>
                    @include('pages.trade-analysis.cells', ['head' => true, 'names' => $figures])
                    <th>View</th>
                </tr>
            </thead>

            <tbody>
                @foreach ($report['rows'] as $row)
                    <tr>
                        <td><b>{{ $row['label'] }}</b></td>
                        <td>{{ $row['nationality'] }}</td>
                        <td>{{ $row['type'] }}</td>
                        @include('pages.trade-analysis.cells', ['row' => $row, 'names' => ['documents']])
                        <td data-sort="{{ $row['first'] }}">{{ date('d/m/Y', strtotime($row['first'])) }}</td>
                        <td data-sort="{{ $row['last'] }}">{{ date('d/m/Y', strtotime($row['last'])) }}</td>
                        @include('pages.trade-analysis.cells', ['row' => $row, 'names' => $figures])
                        <td align="center">
                          <a type="button" class="btn btn-info btn-sm shadow-sm" href="{{ url('/'.$prefix.'bypartydetail').'?'.http_build_query(['id' => $row['id'], 'fromdate' => request('fromdate'), 'todate' => request('todate'), 'metal' => request('metal')]) }}" title="View Details"><i class="fas fa-eye"></i> View</a>
                        </td>
                    </tr>
                @endforeach
            </tbody>

            <tfoot class="bg-gradient-secondary text-white font-weight-bold">
                <tr>
                    <td colspan="3" class="text-right">Grand Total:</td>
                    @include('pages.trade-analysis.cells', ['row' => $report['totals'], 'names' => ['documents']])
                    <td colspan="2"></td>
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
  @include('pages.trade-analysis.script', ['title' => $metalTabs->title($analysis::NOUN.' Report — Repeat '.$analysis::ROLE.'s'), 'columns' => range(0, count($figures) + 5)])
@endpush
