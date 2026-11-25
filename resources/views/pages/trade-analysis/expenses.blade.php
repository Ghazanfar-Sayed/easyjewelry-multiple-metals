{{-- Added after the port: salesreportexpensesbycustomer / purchasereportexpensesbysupplier — the expense cheques paid
     to each of the side's parties ($analysis->expensesByParty()); "Statement" opens the party statement --}}
@extends('layouts.app')

@php($figures = ['cheques', 'amount', 'vat', 'total', 'share'])

@section('content')
  <!-- Content Wrapper. Contains page content -->
  <div class="content-wrapper bg-light">
    <!-- Content Header (Page header) -->
    <section class="content-header">
      <div class="container-fluid">
        <div class="row mb-2">
          <div class="col-sm-12">
            <h1 class="text-bold text-primary"><i class="fas fa-file-invoice-dollar mr-2"></i>{{ $metalTabs->title($analysis::NOUN.' Report Expenses By '.$analysis::ROLE) }}</h1>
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

        @include('pages.trade-analysis.filter-bar', ['headerOnly' => true])

        <p class="text-muted small mt-3 mb-0">
          The cheque lines charged to an Expense account whose payee (the cheque's Party) is the {{ strtolower($analysis::ROLE) }}:
          {{ $analysis::PAYEE_RULE }} Expenses are VAT free in {{ fetchcurrencyabb(1) }} at the cheque's rate; cheques without a party are not listed.
        </p>

        <hr class="my-3">

        <table class="table table-bordered table-striped table-hover shadow-sm" id="table" width="100%">
            <thead class="bg-gradient-info text-white text-center">
                <tr>
                    <th>{{ $analysis::ROLE }}</th>
                    <th>Type</th>
                    @include('pages.trade-analysis.cells', ['head' => true, 'names' => $figures])
                    <th>Statement</th>
                </tr>
            </thead>

            <tbody>
                @foreach ($report['rows'] as $row)
                    <tr>
                        <td><b>{{ $row['label'] }}</b></td>
                        <td>{{ $row['type'] }}</td>
                        @include('pages.trade-analysis.cells', ['row' => $row, 'names' => $figures])
                        <td align="center">
                          <a type="button" class="btn btn-info btn-sm shadow-sm" href="{{ url('/partystatement').'?'.http_build_query(['id' => $row['id'], 'fromdate' => request('fromdate'), 'todate' => request('todate')]) }}" title="Party Statement"><i class="fas fa-file-alt"></i> Statement</a>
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
  @include('pages.trade-analysis.script', ['title' => $metalTabs->title($analysis::NOUN.' Report Expenses By '.$analysis::ROLE), 'columns' => range(0, 6)])
@endpush
