{{-- Port of makingpnlbybarcode.php --}}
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
          <h3 class="card-title">Making Pnl By Barcode</h3>


        </div>
        <div class="card-body">

        <div class="daterangefilter">

        <div class="row">

        <div class="col-md-5">
          <div class="input-group">
              <div class="input-group-prepend">
                    <span class="input-group-text"><b>From</b></span>
                  </div>
                  <input type="text" class="form-control"  id="fromdate" value="{{ $getfromdate }}"  autocomplete="off" placeholder="dd/mm/yyyy" required>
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
                  <input type="text" class="form-control"  id="todate" value="{{ $gettodate }}"  autocomplete="off" placeholder="dd/mm/yyyy" required>
                  <div class="input-group-append">
                    <span class="input-group-text"><b>To&nbsp;&nbsp;</b></span>
                  </div>
          </div>
        </div>

        <div class="col-md-1">
            <button type="button" class="btn btn-warning" style="width:100%" id="filterbydate">Filter</button>
        </div>
        <div class="col-md-1">
            <button type="button" class="btn btn-danger" style="width:100%" onclick="window.location = window.location.pathname;">Clear</button>
        </div>

        </div>
        </div>

        <br>
        <br>

        <table class="table table-bordered" id="table" width="100%" >

            <thead>
                <tr>
                <th>Date &amp; Time</th>
                <th>Barcode</th>
                <th>Item Code</th>
                <th>In Type</th>
                <th>In ID</th>
                <th>Invoice ID</th>



                    <th>Quantity</th>
                    <th>G.Weight </th>
                    <th>P.Weight </th>
                    <th>Cost</th>
                    <th>Price</th>
                    <th>PnL</th>

                </tr>
            </thead>

            <tbody>
                @foreach ($rows as $row)
                @php($rowbarcode = $row['barcode'])
                @php($rowitem = $row['item'])
                            <tr>
                              <td data-sort="{{ strtotime($rowitem->invoice_date) }}"><font color="red"><b>{{ report_datetime($rowitem->invoice_date, $rowitem->invoice_created_at) }}</b></font></td>
                              <td><b>{{ $rowbarcode->barcode }}</b></td>
                              <td>{{ fetchitemcode($rowbarcode->item_id) }}</td>

                              <td><b>{{ $row['name'] }}</b></td>
                              <td><a href="{{ url('/'.$row['inhreflink'].'?id='.$rowbarcode->in_ref_id) }}" target="_blank" >{{ $rowbarcode->in_ref_id }}</a></td>
                              <td><a href="{{ url('/editinvoice?id='.$rowbarcode->out_ref_id) }}" target="_blank" >{{ $rowbarcode->out_ref_id }}</a></td>

                              <td data-sort="{{ $row['qty'] }}">{{ number_format($row['qty'], 0) }} <b>PC(s)</b></td>
                              <td data-sort="{{ $row['gweight'] }}">{{ number_format($row['gweight'], $weight_accuracy) }} <b>g</b></td>
                              <td data-sort="{{ $row['pweight'] }}">{{ number_format($row['pweight'], $weight_accuracy) }} <b>g</b></td>
                              <td data-sort="{{ $row['cost'] }}">{{ number_format($row['cost'], $amount_accuracy) }} <b>{{ fetchcurrencyabb(1) }}</b></td>
                              <td data-sort="{{ $rowitem->totalmaking }}">{{ number_format($row['price'], $amount_accuracy) }} <b>{{ fetchcurrencyabb(1) }}</b></td>
                              <td data-sort="{{ $row['pnl'] }}">{{ number_format($row['pnl'], $amount_accuracy) }} <b>{{ fetchcurrencyabb(1) }}</b></td>


                          </tr>
                @endforeach
            </tbody>

            <tfoot>

                    <tr>
                    <th colspan="6"></th>
                    <td>{{ number_format((float) $totalqty, 0) }} <b>PC(s)</b></td>
                    <th>{{ number_format((float) $totalgweight, $weight_accuracy) }} <b>g</b></th>
                    <th>{{ number_format((float) $totalpweight, $weight_accuracy) }} <b>g</b></th>
                    <th>{{ number_format((float) $totalin, $amount_accuracy) }} <b>{{ fetchcurrencyabb(1) }}</b></th>
                    <th>{{ number_format((float) $totalout, $amount_accuracy) }} <b>{{ fetchcurrencyabb(1) }}</b></th>

                    <th>{{ number_format((float) $totalamount, $amount_accuracy) }} <b>{{ fetchcurrencyabb(1) }}</b></th>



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


    var table = $('#table').DataTable( {
        "scrollX": true,
        dom: 'Bfrtip',
        paging : false,
        "order": [],

        buttons: [
    { extend: 'copy', className: 'btn btn-primary glyphicon glyphicon-duplicate', exportOptions: {columns: [0,1,2,3,4,5,6,7,8,9,10,11]}, title : 'Purchase Report By Item Detail', footer : true  },
    { extend: 'csv', className: 'btn btn-primary glyphicon glyphicon-save-file', exportOptions: {columns: [0,1,2,3,4,5,6,7,8,9,10,11]}, title : 'Purchase Report By Item Detail', footer : true   },
    { extend: 'excel', className: 'btn btn-primary glyphicon glyphicon-list-alt', exportOptions: {columns: [0,1,2,3,4,5,6,7,8,9,10,11]}, title : 'Purchase Report By Item Detail', footer : true  },
    { extend: 'pdf', className: 'btn btn-primary glyphicon glyphicon-file', exportOptions: {columns: [0,1,2,3,4,5,6,7,8,9,10,11]}, title : 'Purchase Report By Item Detail', footer : true   },
    { extend: 'print', className: 'btn btn-primary glyphicon glyphicon-print', exportOptions: {columns: [0,1,2,3,4,5,6,7,8,9,10,11]}, title : 'Purchase Report By Item Detail', footer : true   }
]
    });

    $('#fromdate,#todate').datepicker({
       todayBtn: "linked",
       autoclose: true,
       todayHighlight: true,
       format: 'dd/mm/yyyy',

   })

   $("#filterbydate").on("click", function () {

    window.location = window.location.pathname+"?fromdate="+$('#fromdate').val()+"&todate="+$('#todate').val();

   });




});
</script>
@endpush
