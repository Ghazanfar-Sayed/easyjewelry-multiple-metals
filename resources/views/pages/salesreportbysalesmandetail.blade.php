{{-- Port of salesreportbysalesmandetail.php --}}
@extends('layouts.app')

@section('content')
  <!-- Content Wrapper. Contains page content -->
  <div class="content-wrapper">
    <!-- Content Header (Page header) -->
    <section class="content-header">
      <div class="container-fluid">
        <div class="row mb-2">
          <div class="col-sm-6">
            <h1>Report</h1>
          </div>
        </div>
      </div><!-- /.container-fluid -->
    </section>

    <!-- Main content -->
    <section class="content">

      <!-- Default box -->
      <div class="card">
        <div class="card-header">
          <h3 class="card-title">{{ $metalTabs->title('Sales Report By Salesman Detail') }}</h3>
          <h3 class="card-title" style="float:right">{{ $rowsalesman->name ?? '' }}</h3>


        </div>
        <div class="card-body">

        @include('partials.trade-metal-tabs')

        <div class="daterangefilter">

        <div class="row">

        <div class="col-md-5">
        <div class="input-group">
            <div class="input-group-prepend">
                    <span class="input-group-text"><b>From</b></span>
                </div>
                <input type="text" class="form-control"  id="fromdate" value="{{ request('fromdate') }}"  autocomplete="off" placeholder="dd/mm/yyyy" required>
                <div class="input-group-prepend">
                    <span class="input-group-text"><i class="fas fa-calendar" style="color:black"></i></span>
                </div>

        </div>
        </div>

        <div class="col-md-5">
        <div class="input-group">

                <div class="input-group-prepend">
                    <span class="input-group-text"><i class="fas fa-calendar" style="color:black"></i></span>
                </div>
                <input type="text" class="form-control"  id="todate" value="{{ request('todate') }}"  autocomplete="off" placeholder="dd/mm/yyyy" required>
                <div class="input-group-append">
                    <span class="input-group-text"><b>To&nbsp;&nbsp;</b></span>
                </div>
        </div>
        </div>

        <div class="col-md-1">
            <button type="button" class="btn btn-warning" style="width:100%" id="filterbydate">Filter</button>
        </div>
        <div class="col-md-1">
            <button type="button" class="btn btn-danger" style="width:100%" onclick="window.location = window.location.pathname+'?id={{ request('id') }}';">Clear</button>
        </div>

        </div>
        </div>

        <br>
        <br>

        <table class="table table-bordered" id="table" width="100%" >

            <thead>
                <tr>
                  <th>Date &amp; Time</th>
                    <th>Type</th>
                    <th>Invoice ID</th>
                    <th>Party Name</th>
                    @if ($showgrams)
                    <th>G.Weight Amount Unfix</th>
                    @endif
                    @if ($showgrams)
                    <th>P.Weight Amount Unfix</th>
                    @endif
                    @if ($showgrams)
                    <th>G.Weight Amount Fix</th>
                    @endif
                    @if ($showgrams)
                    <th>P.Weight Amount Fix</th>
                    @endif
                    <th>Currency Amount</th>
                    <th>Total Amount</th>
                    <th>Salesman</th>
                    <th>Creator</th>
                    <th>Branch</th>
                    <th>Print</th>
                </tr>
            </thead>

            <tbody>
                @foreach ($rows as $row)
                @php($rowinvoice = $row['rowinvoice'])
                <tr>
                       <td data-sort="{{ strtotime($rowinvoice->date) }}"><font color="red"><b>{{ report_datetime($rowinvoice->date, $rowinvoice->created_at) }}<b></font></td>
                       <td>{!! $row['type'] !!}</td>
                       <td><b>{{ $rowinvoice->id }}<b></td>
                       <td>{{ fetchpartyname($rowinvoice->party) }}</td>
                       @if ($showgrams)
                       <td>{{ number_format($row['gweight'], $weight_accuracy) }} <b>g</b></td>
                       @endif
                       @if ($showgrams)
                       <td>{{ number_format($row['pweight'], $weight_accuracy) }} <b>g</b></td>
                       @endif
                       @if ($showgrams)
                       <td>{{ number_format($row['gweightfix'], $weight_accuracy) }} <b>g</b></td>
                       @endif
                       @if ($showgrams)
                       <td>{{ number_format($row['pweightfix'], $weight_accuracy) }} <b>g</b></td>
                       @endif
                       <td>{{ number_format($row['currencysales'], $amount_accuracy) }} <b>{{ fetchcurrencyabb($rowinvoice->currency) }}</b></td>
                       <td>{{ number_format($row['totalsales'], $amount_accuracy) }} <b>{{ fetchcurrencyabb($rowinvoice->currency) }}</b></td>
                       <td><b>{{ fetchsalesmanname($rowinvoice->salesman) }}</b></td>
                       <td>{{ fetchusername($rowinvoice->creator) }}</td>
                       <td><b>{{ fetchbranchname($rowinvoice->branch) }}</b></td>
                       <td>
                       <button type="button" id="{{ $rowinvoice->id }}"  class="btn btn-success btnprintsalesreportbybranchdetail" style="width:100%" {{ $disabled }}><i  style="color:#ffffff" class="fas fa-print"></i></button>
                       </td>
                </tr>
                @endforeach
            </tbody>

            <tfoot>
                    {{-- Legacy footer has 8 cells for 14 columns (fix-weight totals are not printed). Kept as is. --}}
                    <tr>
                    <th colspan="4"></th>
                    @if ($showgrams)
                    <th>{{ number_format($totalgweight, $weight_accuracy) }} <b>g</b></th>
                    @endif
                    @if ($showgrams)
                    <th>{{ number_format($totalpweight, $weight_accuracy) }} <b>g</b></th>
                    @endif
                    <th>{{ number_format($totalcurrencysales, $amount_accuracy) }} <b>{{ fetchcurrencyabb(1) }}</b></th>
                    <th>{{ number_format($totaltotalsales, $amount_accuracy) }} <b>{{ fetchcurrencyabb(1) }}</b></th>
                    <th colspan="4"></th>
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
$(document).ready (function (){


  $('.btnprintsalesreportbybranchdetail').on('click', function() {

      location.href="{{ url('/invoice') }}?id="+$(this).attr("id");

  });


    var table = $('#table').DataTable( {
        "scrollX": true,
        dom: 'Bfrtip',
        paging : false,
        buttons: [
    { extend: 'copy', className: 'btn btn-primary glyphicon glyphicon-duplicate', exportOptions: {columns: {!! json_encode(\App\Services\TradeReportMetal::exportColumns([0,1,2,3,4,5,6,7,8,9,10,11,12], [4,5,6,7], $showgrams)) !!}}, title : @json($rowsalesman->name ?? ''), footer : true  },
    { extend: 'csv', className: 'btn btn-primary glyphicon glyphicon-save-file', exportOptions: {columns: {!! json_encode(\App\Services\TradeReportMetal::exportColumns([0,1,2,3,4,5,6,7,8,9,10,11,12], [4,5,6,7], $showgrams)) !!}}, title : @json($rowsalesman->name ?? ''), footer : true   },
    { extend: 'excel', className: 'btn btn-primary glyphicon glyphicon-list-alt', exportOptions: {columns: {!! json_encode(\App\Services\TradeReportMetal::exportColumns([0,1,2,3,4,5,6,7,8,9,10,11,12], [4,5,6,7], $showgrams)) !!}}, title : @json($rowsalesman->name ?? ''), footer : true  },
    { extend: 'pdf', className: 'btn btn-primary glyphicon glyphicon-file', exportOptions: {columns: {!! json_encode(\App\Services\TradeReportMetal::exportColumns([0,1,2,3,4,5,6,7,8,9,10,11,12], [4,5,6,7], $showgrams)) !!}}, title : @json($rowsalesman->name ?? ''), footer : true   },
    { extend: 'print', className: 'btn btn-primary glyphicon glyphicon-print', exportOptions: {columns: {!! json_encode(\App\Services\TradeReportMetal::exportColumns([0,1,2,3,4,5,6,7,8,9,10,11,12], [4,5,6,7], $showgrams)) !!}}, title : @json($rowsalesman->name ?? ''), footer : true   }
]
    });

    $('#fromdate,#todate').datepicker({
       todayBtn: "linked",
       autoclose: true,
       todayHighlight: true,
       format: 'dd/mm/yyyy',

   })

   $("#filterbydate").on("click", function () {

    window.location = window.location.pathname+"?id={{ request('id') }}"+"&fromdate="+$('#fromdate').val()+"&todate="+$('#todate').val()+@json($metalquery);

   });





});
</script>
@endpush
