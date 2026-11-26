{{-- Added after the port: purchasereportfixbarcodes / purchasereportunfixbarcodes — one row per barcoded piece of a
     Fix / Unfix bill with the supplier it came in from ($analysis->barcodesByBill()); $mode 'fix' or 'unfix',
     $availability a PurchaseAnalysisService::AVAILABILITY key. No totals row (the user's choice). --}}
@extends('layouts.app')

@php
    $title = ($mode === 'fix' ? 'Fix' : 'Unfix').' Barcodes';
    $figures = ['gweight', 'pweight', 'unitmaking', 'making'];
    $columns = 12 + count($figures); // exported: every column but History
@endphp

@section('content')
  <!-- Content Wrapper. Contains page content -->
  <div class="content-wrapper bg-light">
    <!-- Content Header (Page header) -->
    <section class="content-header">
      <div class="container-fluid">
        <div class="row mb-2">
          <div class="col-sm-12">
            <h1 class="text-bold text-primary"><i class="fas fa-barcode mr-2"></i>{{ $metalTabs->title($analysis::NOUN.' Report — '.$title) }}</h1>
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

        @include('pages.trade-analysis.filter-bar', ['choices' => ['available' => [$analysis::AVAILABILITY, $availability]]])

        <p class="text-muted small mt-3 mb-0">
          One row per barcoded piece bought on a {{ $mode === 'fix' ? 'Fix' : 'Unfix' }} bill dated in the period, with the {{ strtolower($analysis::ROLE) }} it came in from.
          @if ($mode === 'fix')
            Its metal was priced at the agreed rate.
          @else
            Only its making was paid; its pure weight stays open with the {{ strtolower($analysis::ROLE) }}.
          @endif
          A piece transferred to another branch is shown once, where it is now. Making = Unit Making × G.Weight, in {{ fetchcurrencyabb(1) }}.
          {{ number_format(count($report['rows'])) }} piece(s).
        </p>

        <hr class="my-3">

        <table class="table table-bordered table-striped table-hover shadow-sm" id="table" width="100%">
            <thead class="bg-gradient-info text-white text-center">
                <tr>
                    <th>Date &amp; Time</th>
                    <th>{{ ucfirst($analysis::DOCUMENT) }}</th>
                    <th>{{ $analysis::ROLE }}</th>
                    <th>Type</th>
                    <th>Barcode</th>
                    <th>Item Code</th>
                    <th>Karat</th>
                    <th>Purity</th>
                    @include('pages.trade-analysis.cells', ['head' => true, 'names' => $figures])
                    <th>Location</th>
                    <th>Branch</th>
                    <th>Available</th>
                    <th>Out</th>
                    <th>History</th>
                </tr>
            </thead>

            <tbody>
                @foreach ($report['rows'] as $row)
                    <tr>
                        <td data-sort="{{ $row['date'].' '.$row['created_at'] }}">{{ report_datetime($row['date'], $row['created_at'] ?: null) }}</td>
                        <td data-sort="{{ $row['bill'] }}"><a href="{{ url('/view'.$analysis::DOCUMENT.'?id='.$row['bill']) }}" target="_blank"><b>{{ $row['document'] }}</b></a></td>
                        <td>@if ($row['party'] > 0){{ $row['label'] }}@else<i>{{ $row['label'] }}</i>@endif</td>
                        <td>{{ $row['type'] }}</td>
                        <td><b>{{ $row['barcode'] }}</b></td>
                        <td>{{ $row['item_code'] }}</td>
                        <td>@if ($allMetals){{ $row['metal_label'] }} @endif{{ $row['karat'] }}</td>
                        <td data-sort="{{ $row['purity'] }}">{{ number_format($row['purity'], 3) }}</td>
                        @include('pages.trade-analysis.cells', ['row' => $row, 'names' => $figures])
                        <td>{{ $row['location'] }}</td>
                        <td>{{ $row['branch'] }}</td>
                        <td>@if ($row['available'])<span class="text-success font-weight-bold">YES</span>@else<span class="text-danger font-weight-bold">NO</span>@endif</td>
                        <td>{{ $row['out'] }}</td>
                        <td align="center">
                          <a type="button" class="btn btn-info btn-sm shadow-sm" href="{{ url('/barcodehistory?barcode='.urlencode($row['barcode'])) }}" target="_blank" title="Barcode History"><i class="fas fa-history"></i></a>
                        </td>
                    </tr>
                @endforeach
            </tbody>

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
  @include('pages.trade-analysis.script', ['title' => $metalTabs->title($analysis::NOUN.' Report — '.$title), 'columns' => range(0, $columns - 1)])
@endpush
