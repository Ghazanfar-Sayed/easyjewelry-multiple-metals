{{-- Port of accountstatement.php --}}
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
          <h3 class="card-title">Account Balance</h3>
          <h3 class="card-title" style="float:right"><b>{{ $branchname }}</b> : {{ $rowaccount->name }} ({{ $currencyabb }})</h3>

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
            <button type="button" class="btn btn-danger" style="width:100%" onclick="window.location = window.location.pathname+'?id={{ $id }}';">Clear</button>
        </div>

        </div>
        </div>

        <br>
        <br>

        <table class="table table-bordered" id="table" width="100%" >

            <thead>
                <tr>
                    <th>Date</th>
                    <th>Type</th>
                    <th>Party Name / Account Name</th>
                    <th>ID</th>
                    <th>Memo</th>

                    <th>Currency Debit</th>
                    <th>Currency Credit</th>
                    <th>Currency Balance</th>
                    <th>Edit</th>

                </tr>
            </thead>

            <tbody>
                  <tr>
                            <td data-sort="0"><font color="red">-</font></td>
                            <td>Opening Balance</td>
                            <td>-</td>
                            <td>-</td>
                            <td>-</td>

                            <td class="currencydebit"><font color="green">{{ number_format($opening['currency_debit'], $amount_accuracy) }} <b>{{ $currencyabb }}</b></font></td>
                            <td class="currencycredit"><font color="red">{{ number_format($opening['currency_credit'], $amount_accuracy) }} <b>{{ $currencyabb }}</b></font></td>
                            <td class="currencybalance"><font>{{ number_format($opening['currency_balance'], $amount_accuracy) }} <b>{{ $currencyabb }}</b></font></td>
                            <td></td>
                            </tr>

                @foreach ($rows as $r)
                  <tr>
                            <td data-sort="{{ strtotime($r['date']) }}"><font color="red"><b>{{ date("d/M/Y", strtotime($r['date'])) }}<b></font></td>
                            <td>{{ $r['type'] }}</td>
                            <td>{{ $r['name'] }}</td>
                            <td><b>{{ $r['id'] }}</b></td>
                            <td>{{ $r['memo'] }}</td>

                            <td class="currencydebit"><font color="green">{{ number_format($r['currency_debit'], $amount_accuracy) }} <b>{{ $currencyabb }}</b></font></td>
                            <td class="currencycredit"><font color="red">{{ number_format($r['currency_credit'], $amount_accuracy) }} <b>{{ $currencyabb }}</b></font></td>
                            <td class="currencybalance"></td>
                            @if ($r['edit'] !== null)
                                <td>{!! $r['edit'] !!}</td>
                            @endif

                            </tr>
                @endforeach



            </tbody>
            <tfoot>


                    <tr>
                    <th colspan="7"></th>
                    <th colspan="1" style="text-align:center">{{ number_format($balance[1], $amount_accuracy) }} <b>{{ $currencyabb }}</b></th>
                    <th></th>

                    </tr>


            </tfoot>


        </table>

        <input type="hidden" class="accountcurrency" value=" {{ $currencyabb }}">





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
        buttons: [
    { extend: 'copy', className: 'btn btn-primary glyphicon glyphicon-duplicate', exportOptions: {columns: [0,1,2,3,4,5,6,7]}, title : "{{ $title }}", footer : true },
    { extend: 'csv', className: 'btn btn-primary glyphicon glyphicon-save-file', exportOptions: {columns: [0,1,2,3,4,5,6,7]}, title : "{{ $title }}", footer : true  },
    { extend: 'excel', className: 'btn btn-primary glyphicon glyphicon-list-alt', exportOptions: {columns: [0,1,2,3,4,5,6,7]}, title : "{{ $title }}", footer : true },
    { extend: 'pdf', className: 'btn btn-primary glyphicon glyphicon-file', exportOptions: {columns: [0,1,2,3,4,5,6,7]}, title : "{{ $title }}", footer : true },
    { extend: 'print', className: 'btn btn-primary glyphicon glyphicon-print', exportOptions: {columns: [0,1,2,3,4,5,6,7]}, title : "{{ $title }}", footer : true  }
]
    });

    $('#fromdate,#todate').datepicker({
       todayBtn: "linked",
       autoclose: true,
       todayHighlight: true,
       format: 'dd/mm/yyyy',

   })

   $("#filterbydate").on("click", function () {

    window.location = window.location.pathname+"?id={{ $id }}"+"&fromdate="+$('#fromdate').val()+"&todate="+$('#todate').val();

   });

   var amount_accuracy = {{ $amount_accuracy }};


   $('tr').each(function() {

       var tr = $(this);
             if(tr.index() == 0){
                 return;
             }
       var prevtr = tr.prev();



       var prevbalancecurrency = prevtr.find(".currencybalance").text().replace($(".accountcurrency").val(), "").replaceAll(",","");
       var currencydebit = tr.find(".currencydebit").text().replace($(".accountcurrency").val(), "").replaceAll(",","");
       var currencycredit = tr.find(".currencycredit").text().replace($(".accountcurrency").val(), "").replaceAll(",","");


       // previous + debit − credit (Premium & Discount: previous + credit − debit, sell − buy)
       var currencymove = Number(currencydebit) - Number(currencycredit);
       var currencybalance = (Number(prevbalancecurrency) + ({{ $creditPositive ? '-1' : '1' }} * currencymove)).toFixed(amount_accuracy)



       tr.find('.currencybalance').html("<font>"+Intl.NumberFormat('en-US').format(currencybalance)+" <b>"+$(".accountcurrency").val()+"</b></font>")



 });






});
</script>
@endpush
