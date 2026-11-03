{{-- Port of xreport.php --}}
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
          <h3 class="card-title">X Report</h3>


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
            <button type="button" class="btn btn-danger" style="width:100%" onclick="window.location = window.location.pathname+'?id={{ $getid }}';">Clear</button>
        </div>

        </div>
        </div>

        <br>
        <br>

        <table class="table table-bordered" id="table" width="100%" >

            <thead>
                <tr>
                    <th>Date &amp; Time</th>
                    <th>Ref</th>
                    <th>VAT</th>
                    <th>ID</th>
                    <th>Party</th>
                    <th>Total</th>

                    <th>Edit</th>
                </tr>
            </thead>

            <tbody>
                @foreach ($rows as $row)
                @php($rowinvoice = $row['invoice'])
                       <tr style="background-color:#ffe6e6	">
                       <td data-sort="{{ strtotime($rowinvoice->date) }}"><font color="red"><b>{{ report_datetime($rowinvoice->date, $rowinvoice->created_at) }}<b></font></td>
                       <td>{{ $rowinvoice->invoicerefnumber }}</td>
                       <td>{{ number_format((float) $rowinvoice->total - (float) $rowinvoice->subtotal, $amount_accuracy) }} <b>{{ fetchcurrencyabb($rowinvoice->currency) }}</b></td>
                       <td><b>{{ $rowinvoice->id }}<b></td>
                       <td>{{ $partynames[(int) $rowinvoice->party] ?? fetchpartyname($rowinvoice->party) }}</td>

                       <td>{{ number_format((float) $rowinvoice->total, $amount_accuracy) }} <b>{{ fetchcurrencyabb($rowinvoice->currency) }}</b></td>

                       <td>
                       <button type="button" id="{{ $rowinvoice->id }}"  class="btn btn-warning btnprintsalesreportbybranchdetail" style="width:100%" {{ $disabled }}><i  style="color:#ffffff" class="fas fa-pen"></i></button>
                       </td>
                      </tr>

                      @foreach ($row['details'] as $rowinvoicedetails)
                        <tr>
                        <td></td>
                        <td></td>
                        <td>{{ number_format((float) $rowinvoicedetails->total - (float) $rowinvoicedetails->subtotal, $amount_accuracy) }} <b>{{ fetchcurrencyabb($rowinvoice->currency) }}</b></td>
                        <td><b>{{ $rowinvoicedetails->item_details_id }}<b></td>
                        <td>{{ fetchitemcode($rowinvoicedetails->item_id) }}</td>

                        <td>{{ number_format((float) $rowinvoicedetails->total, $amount_accuracy) }} <b>{{ fetchcurrencyabb($rowinvoice->currency) }}</b></td>

                        <td></td>

                       </tr>
                      @endforeach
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
<script>
$(document).ready (function (){


  $('.btnprintsalesreportbybranchdetail').on('click', function() {

      location.href="{{ url('/editinvoice') }}?id="+$(this).attr("id");

  });


    var table = $('#table').DataTable( {
        "scrollX": true,
        dom: 'Bfrtip',
        paging : false,
        "ordering": false,
        buttons: [
    { extend: 'copy', className: 'btn btn-primary glyphicon glyphicon-duplicate', exportOptions: {columns: [0,1,2,3,4,5]}, title : 'X Report', footer : true  },
    { extend: 'csv', className: 'btn btn-primary glyphicon glyphicon-save-file', exportOptions: {columns: [0,1,2,3,4,5]}, title : 'X Report', footer : true   },
    { extend: 'excel', className: 'btn btn-primary glyphicon glyphicon-list-alt', exportOptions: {columns: [0,1,2,3,4,5]}, title : 'X Report', footer : true  },
    { extend: 'pdf', className: 'btn btn-primary glyphicon glyphicon-file', exportOptions: {columns: [0,1,2,3,4,5]}, title : 'X Report', footer : true   },
    { extend: 'print', className: 'btn btn-primary glyphicon glyphicon-print', exportOptions: {columns: [0,1,2,3,4,5]}, title : 'X Report', footer : true   }
]
    });

    $('#fromdate,#todate').datepicker({
       todayBtn: "linked",
       autoclose: true,
       todayHighlight: true,
       format: 'dd/mm/yyyy',

   })

   $("#filterbydate").on("click", function () {

    window.location = window.location.pathname+"?id={{ $getid }}"+"&fromdate="+$('#fromdate').val()+"&todate="+$('#todate').val();

   });




});
</script>
@endpush
