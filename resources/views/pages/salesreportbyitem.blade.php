{{-- Port of salesreportbyitem.php --}}
@extends('layouts.app')

@section('content')
  <!-- Content Wrapper. Contains page content -->
  <div class="content-wrapper bg-light">
    <!-- Content Header (Page header) -->
    <section class="content-header">
      <div class="container-fluid">
        <div class="row mb-2">
          <div class="col-sm-6">
            <h1 class="text-bold text-primary"><i class="fas fa-chart-line mr-2"></i>Sales Report By Item & Month</h1>
          </div>
        </div>
      </div>
    </section>

    <!-- Main content -->
    <section class="content">

      <!-- Default box -->
      <div class="card card-outline card-primary shadow-lg">
        <div class="card-header bg-gradient-primary text-white">
          <h3 class="card-title"><i class="fas fa-filter mr-1"></i> Filter Sales Report</h3>
        </div>
        <div class="card-body bg-white">

        @include('partials.trade-metal-tabs')

        <div class="daterangefilter">
          <div class="row">
            <div class="col-md-5">
              <div class="input-group">
                  <div class="input-group-prepend">
                    <span class="input-group-text bg-primary text-white"><b>From</b></span>
                  </div>
                  <input type="text" class="form-control" id="fromdate" value="{{ request('fromdate') ?? '' }}" autocomplete="off" placeholder="dd/mm/yyyy" required>
                  <div class="input-group-append">
                    <span class="input-group-text bg-gradient-light"><i class="fas fa-calendar text-primary"></i></span>
                  </div>
              </div>
            </div>

            <div class="col-md-5">
              <div class="input-group">
                  <div class="input-group-prepend">
                    <span class="input-group-text bg-gradient-light"><i class="fas fa-calendar text-primary"></i></span>
                  </div>
                  <input type="text" class="form-control" id="todate" value="{{ request('todate') ?? '' }}" autocomplete="off" placeholder="dd/mm/yyyy" required>
                  <div class="input-group-append">
                    <span class="input-group-text bg-primary text-white"><b>To</b></span>
                  </div>
              </div>
            </div>

            <div class="col-md-1">
                <button type="button" class="btn bg-gradient-warning btn-block text-white font-weight-bold" id="filterbydate"><i class="fas fa-search"></i> Filter</button>
            </div>
            <div class="col-md-1">
                <button type="button" class="btn bg-gradient-danger btn-block font-weight-bold" onclick="window.location = window.location.pathname;"><i class="fas fa-redo"></i> Clear</button>
            </div>
          </div>
        </div>

        <br><hr class="my-3"><br>

        <table class="table table-bordered table-striped table-hover shadow-sm" id="table" width="100%">
            <thead class="bg-gradient-info text-white text-center">
                <tr>
                    <th>Date &amp; Time</th>
                    <th>Invoice ID</th>
                    <th>Item Code</th>
                    <th>Item Description</th>
                    <th>Quantity</th>
                    @if ($showgrams)
                    <th>G.Weight</th>
                    @endif
                    @if ($showgrams)
                    <th>P.Weight</th>
                    @endif
                    <th>Amount</th>
                    <th>View</th>
                    <th>Edit</th>
                </tr>
            </thead>

            <tbody>
                @php
                    $current_month = "";
                @endphp
                @foreach ($rows as $rowsales)
                    @if ($current_month != $rowsales->sales_month)
                        @php
                            $current_month = $rowsales->sales_month;
                            $m_qty = $month_totals[$current_month]['qty'];
                            $m_gw = $month_totals[$current_month]['gweight'];
                            $m_pw = $month_totals[$current_month]['pweight'];
                            $m_amt = $month_totals[$current_month]['amount'];
                        @endphp
                        <tr class="bg-gradient-secondary text-white font-weight-bold">
                                <td colspan="4"><i class="fas fa-calendar-alt mr-2"></i> {{ $rowsales->formatted_month }}</td>
                                <td>{{ number_format((float) $m_qty, 0) }} <b>PC(s)</b></td>
                                @if ($showgrams)
                                <td>{{ number_format((float) $m_gw, $weight_accuracy) }} <b>g</b></td>
                                @endif
                                @if ($showgrams)
                                <td>{{ number_format((float) $m_pw, $weight_accuracy) }} <b>g</b></td>
                                @endif
                                <td>{{ number_format((float) $m_amt, $amount_accuracy) }} <b>{{ fetchcurrencyabb(1) }}</b></td>
                                <td colspan="2"></td>
                        </tr>
                    @endif

                    @php
                        $qty = $rowsales->sqty ?? 0;
                        $pweight = $rowsales->spweight ?? 0;
                        $gweight = $rowsales->sgweight ?? 0;
                        $stotal = $rowsales->stotal ?? 0;
                    @endphp

                    <tr>
                        <td data-sort="{{ strtotime($rowsales->invoice_date) }}"><b>{{ report_datetime($rowsales->invoice_date, $rowsales->invoice_created_at) }}</b></td>
                        <td align="center"><b>{{ $rowsales->invoice_id }}</b></td>
                        <td><b>{{ $rowsales->item_code }}</b></td>
                        <td>{{ $rowsales->description }}</td>
                        <td data-sort="{{ $qty }}">{{ number_format((float) $qty, 0) }} <b>PC(s)</b></td>
                        @if ($showgrams)
                        <td data-sort="{{ $gweight }}">{{ number_format((float) $gweight, $weight_accuracy) }} <b>g</b></td>
                        @endif
                        @if ($showgrams)
                        <td data-sort="{{ $pweight }}">{{ number_format((float) $pweight, $weight_accuracy) }} <b>g</b></td>
                        @endif
                        <td data-sort="{{ $stotal }}">{{ number_format((float) $stotal, $amount_accuracy) }} <b>{{ fetchcurrencyabb(1) }}</b></td>
                        <td align="center">
                          <a type="button" class="btn btn-info btn-sm shadow-sm" href="{{ url('/salesreportbyitemdetail?id='.$rowsales->item_id.$metalquery) }}" title="View Details"><i class="fas fa-eye"></i> View</a>
                        </td>
                        <td align="center">
                          <a type="button" class="btn btn-success btn-sm shadow-sm" href="{{ url('/editinvoice?id='.$rowsales->invoice_id) }}" title="Edit Invoice"><i class="fas fa-edit"></i> Edit</a>
                        </td>
                      </tr>
                @endforeach
            </tbody>

            <tfoot class="bg-gradient-secondary text-white font-weight-bold">
                    <tr>
                    <th colspan="4" class="text-right">Grand Total:</th>
                    <td>{{ number_format($totalqty, 0) }} <b>PC(s)</b></td>
                    @if ($showgrams)
                    <th>{{ number_format($totalgweight, $weight_accuracy) }} <b>g</b></th>
                    @endif
                    @if ($showgrams)
                    <th>{{ number_format($totalpweight, $weight_accuracy) }} <b>g</b></th>
                    @endif
                    <th>{{ number_format($totalamount, $amount_accuracy) }} <b>{{ fetchcurrencyabb(1) }}</b></th>
                    <th colspan="2"></th>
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
<script>
$(document).ready(function(){

    var table = $('#table').DataTable({
        "scrollX": true,
        dom: 'Bfrtip',
        paging: false,
        "order": [],
        buttons: [
            { extend: 'copy', className: 'btn btn-secondary', exportOptions: {columns: {!! json_encode(\App\Services\TradeReportMetal::exportColumns([0,1,2,3,4,5,6,7], [5,6], $showgrams)) !!}}, title: @json($metalTabs->title('Sales Report By Item')), footer: true },
            { extend: 'csv', className: 'btn btn-secondary', exportOptions: {columns: {!! json_encode(\App\Services\TradeReportMetal::exportColumns([0,1,2,3,4,5,6,7], [5,6], $showgrams)) !!}}, title: @json($metalTabs->title('Sales Report By Item')), footer: true },
            { extend: 'excel', className: 'btn btn-secondary', exportOptions: {columns: {!! json_encode(\App\Services\TradeReportMetal::exportColumns([0,1,2,3,4,5,6,7], [5,6], $showgrams)) !!}}, title: @json($metalTabs->title('Sales Report By Item')), footer: true },
            { extend: 'pdf', className: 'btn btn-secondary', exportOptions: {columns: {!! json_encode(\App\Services\TradeReportMetal::exportColumns([0,1,2,3,4,5,6,7], [5,6], $showgrams)) !!}}, title: @json($metalTabs->title('Sales Report By Item')), footer: true },
            { extend: 'print', className: 'btn btn-secondary', exportOptions: {columns: {!! json_encode(\App\Services\TradeReportMetal::exportColumns([0,1,2,3,4,5,6,7], [5,6], $showgrams)) !!}}, title: @json($metalTabs->title('Sales Report By Item')), footer: true }
        ]
    });

    $('#fromdate,#todate').datepicker({
       todayBtn: "linked",
       autoclose: true,
       todayHighlight: true,
       format: 'dd/mm/yyyy',
    });

   $("#filterbydate").on("click", function () {
    window.location = window.location.pathname + "?fromdate=" + $('#fromdate').val() + "&todate=" + $('#todate').val()+@json($metalquery);
   });

});
</script>
@endpush
