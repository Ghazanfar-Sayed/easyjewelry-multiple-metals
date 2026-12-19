{{-- Added after the port: salesreportbynationality — one row per nationality of the documents' parties
     ($analysis->byNationality()); the button opens $repeatPage of that nationality --}}
@extends('layouts.app')

@php
    $figures = $analysis->withStones(['parties', 'documents', 'qty', 'gweight', 'pweight', 'gold', 'making', 'net', 'share']);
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
            <h1 class="text-bold text-primary"><i class="fas fa-globe mr-2"></i>{{ $metalTabs->title($analysis::NOUN.' Report By Nationality') }}</h1>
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
          Grouped by the nationality recorded on each {{ $analysis::DOCUMENT }}'s {{ strtolower($analysis::ROLE) }} (as typed on the party).
          {{ $analysis::NET_LABEL }} are VAT free in {{ fetchcurrencyabb(1) }}; the metal value counts on Fix {{ $analysis::DOCUMENT }}s only.
        </p>

        <hr class="my-3">

        <table class="table table-bordered table-striped table-hover shadow-sm" id="table" width="100%">
            <thead class="bg-gradient-info text-white text-center">
                <tr>
                    <th>Nationality</th>
                    @include('pages.trade-analysis.cells', ['head' => true, 'names' => $figures])
                    <th>{{ $analysis::ROLE }}s</th>
                </tr>
            </thead>

            <tbody>
                @foreach ($report['rows'] as $row)
                    <tr>
                        <td>@if ($row['id'] !== '')<b>{{ $row['label'] }}</b>@else<i>{{ $row['label'] }}</i>@endif</td>
                        @include('pages.trade-analysis.cells', ['row' => $row, 'names' => $figures])
                        <td align="center">
                          @if ($repeatPage && $row['id'] !== '')
                          <a type="button" class="btn btn-info btn-sm shadow-sm" href="{{ url('/'.$repeatPage).'?'.http_build_query(['fromdate' => request('fromdate'), 'todate' => request('todate'), 'nationality' => $row['id'], 'mininvoices' => 1, 'metal' => request('metal')]) }}" title="{{ $analysis::ROLE }}s"><i class="fas fa-users"></i> {{ $analysis::ROLE }}s</a>
                          @endif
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
  @include('pages.trade-analysis.script', ['title' => $metalTabs->title($analysis::NOUN.' Report By Nationality'), 'columns' => range(0, count($figures))])
@endpush
