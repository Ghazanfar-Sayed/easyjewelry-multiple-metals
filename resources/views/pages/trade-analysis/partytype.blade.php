{{-- Added after the port: salesreportbycustomertype / purchasereportbysuppliertype — one row per party type
     ($analysis->byPartyType()); the button opens $partyPage (the per-party page) of that type --}}
@extends('layouts.app')

@php($figures = $analysis->withStones(['qty', 'gweight', 'pweight', 'gold', 'making', 'net', 'share']))
@php($figures = $allMetals ? array_values(array_diff($figures, \App\Services\TradeAnalysis::GRAM_FIGURES)) : $figures)

@section('content')
  <!-- Content Wrapper. Contains page content -->
  <div class="content-wrapper bg-light">
    <!-- Content Header (Page header) -->
    <section class="content-header">
      <div class="container-fluid">
        <div class="row mb-2">
          <div class="col-sm-12">
            <h1 class="text-bold text-primary"><i class="fas fa-users mr-2"></i>{{ $metalTabs->title($analysis::NOUN.' Report By '.$analysis::ROLE.' Type') }}</h1>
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
          Grouped by the party type of each {{ $analysis::DOCUMENT }}'s {{ strtolower($analysis::ROLE) }}.
          {{ $analysis::NET_LABEL }} are VAT free in {{ fetchcurrencyabb(1) }}; the metal value counts on Fix {{ $analysis::DOCUMENT }}s only, an Unfix {{ $analysis::DOCUMENT }} counts its making only.
        </p>

        <hr class="my-3">

        <table class="table table-bordered table-striped table-hover shadow-sm" id="table" width="100%">
            <thead class="bg-gradient-info text-white text-center">
                <tr>
                    <th>{{ $analysis::ROLE }} Type</th>
                    @include('pages.trade-analysis.cells', ['head' => true, 'names' => ['parties', ...$figures]])
                    <th>{{ $analysis::ROLE }}s</th>
                </tr>
            </thead>

            <tbody>
                @foreach ($report['rows'] as $row)
                    <tr>
                        <td><b>{{ $row['label'] }}</b></td>
                        @include('pages.trade-analysis.cells', ['row' => $row, 'names' => ['parties', ...$figures]])
                        <td align="center">
                          @if ($partyPage)
                          <a type="button" class="btn btn-info btn-sm shadow-sm" href="{{ url('/'.$partyPage).'?'.http_build_query(['fromdate' => request('fromdate'), 'todate' => request('todate'), 'type' => $row['id'], 'metal' => request('metal')]) }}" title="{{ $analysis::ROLE }}s"><i class="fas fa-users"></i> {{ $analysis::ROLE }}s</a>
                          @endif
                        </td>
                    </tr>
                @endforeach
            </tbody>

            <tfoot class="bg-gradient-secondary text-white font-weight-bold">
                <tr>
                    <td class="text-right">Grand Total:</td>
                    @include('pages.trade-analysis.cells', ['row' => $report['totals'], 'names' => ['parties', ...$figures]])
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
  @include('pages.trade-analysis.script', ['title' => $metalTabs->title($analysis::NOUN.' Report By '.$analysis::ROLE.' Type'), 'columns' => range(0, count($figures) + 1)])
@endpush
