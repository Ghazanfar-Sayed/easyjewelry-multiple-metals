{{-- Added after the port: purchasereportfixunfix — per supplier, the Fix and the Unfix figures side by side
     ($analysis->byParty()); "View" opens the legacy By Party detail --}}
@extends('layouts.app')

@php
    $prefix = strtolower($analysis::NOUN).'report';
    $figures = ['fix_gweight', 'fix_pweight', 'fix_gold', 'fix_making', 'unfix_gweight', 'unfix_pweight', 'unfix_making', 'fixed_share'];
@endphp

@section('content')
  <!-- Content Wrapper. Contains page content -->
  <div class="content-wrapper bg-light">
    <!-- Content Header (Page header) -->
    <section class="content-header">
      <div class="container-fluid">
        <div class="row mb-2">
          <div class="col-sm-12">
            <h1 class="text-bold text-primary"><i class="fas fa-balance-scale mr-2"></i>{{ $analysis::NOUN }} Report Fix / Unfix</h1>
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
          A Fix {{ $analysis::DOCUMENT }} prices the gold at the agreed rate; an Unfix {{ $analysis::DOCUMENT }} settles only its making and leaves the pure weight
          as an open position with the {{ strtolower($analysis::ROLE) }}. Fixed % = Fix P.Weight ÷ P.Weight. VAT free, in {{ fetchcurrencyabb(1) }}.
        </p>

        <hr class="my-3">

        <table class="table table-bordered table-striped table-hover shadow-sm" id="table" width="100%">
            <thead class="bg-gradient-info text-white text-center">
                <tr>
                    <th>{{ $analysis::ROLE }}</th>
                    <th>Type</th>
                    @include('pages.trade-analysis.cells', ['head' => true, 'names' => $figures])
                    <th>View</th>
                </tr>
            </thead>

            <tbody>
                @foreach ($report['rows'] as $row)
                    <tr>
                        <td>@if ($row['id'] > 0)<b>{{ $row['label'] }}</b>@else<i>{{ $row['label'] }}</i>@endif</td>
                        <td>{{ $row['type'] }}</td>
                        @include('pages.trade-analysis.cells', ['row' => $row, 'names' => $figures])
                        <td align="center">
                          @if ($row['id'] > 0)
                          <a type="button" class="btn btn-info btn-sm shadow-sm" href="{{ url('/'.$prefix.'bypartydetail').'?'.http_build_query(['id' => $row['id'], 'fromdate' => request('fromdate'), 'todate' => request('todate')]) }}" title="View Details"><i class="fas fa-eye"></i> View</a>
                          @endif
                        </td>
                    </tr>
                @endforeach
            </tbody>

            <tfoot class="bg-gradient-secondary text-white font-weight-bold">
                <tr>
                    <td colspan="2" class="text-right">Grand Total:</td>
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
  @include('pages.trade-analysis.script', ['title' => $analysis::NOUN.' Report Fix / Unfix', 'columns' => range(0, 9)])
@endpush
