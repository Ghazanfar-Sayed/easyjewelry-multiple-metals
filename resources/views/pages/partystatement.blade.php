{{-- Port of partystatement.php --}}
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
          <h3 class="card-title">{{ $metalTabs->title('Party Statement') }}</h3>
          <h3 class="card-title" style="float:right"><b>{{ $branchname }}</b> : {{ $partyname }} ({{ $currencyabb }})
            {{-- added after the port: every document of the party, also the ones the statement does not post --}}
            @if (\App\Support\LegacyAccess::allows(['transactionsearch', 'viewparties']))
              <a class="btn btn-info btn-sm ml-2" href="{{ url('/transactionsearch?party='.$id) }}"><i class="fas fa-search"></i> Transaction search</a>
            @endif
          </h3>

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

        <input type="hidden" class="partycurrency" value=" {{ $currencyabb }}">

        <br>
        {{-- one tab per metal the party's branch trades, "All metals" first (App\Support\MetalTabs) --}}
        @include('partials.metal-tabs', ['metalTabs' => $metalTabs])

        @if ($tab !== null)
          @include('partials.partystatement-tab')
        @else
        <br>
        <button type="button" class="btn btn-secondary togglegrossbutton" style="float:right">Hide Gross Details</button>
        <br>
        <table id="statementtable" class="table table-bordered" id="table" width="100%" >

            <thead>
                <tr>
                    <th>Date</th>
                    <th>Type</th>
                    <th>ID</th>
                    <th>Reference</th>
                    <th class="grosscol">Gross Metal Debit</th>
                    <th>Pure Metal Debit</th>
                    <th class="grosscol">Gross Metal Credit</th>
                    <th>Pure Metal Credit</th>
                    <th class="grosscol">Gross Metal Balance</th>
                    <th>Pure Metal Balance</th>
                    <th>Currency Debit</th>
                    <th>Currency Credit</th>
                    <th>Currency Balance</th>
                    <th>Edit</th>

                </tr>
            </thead>

            <tbody>
                  <tr>
                                <td data-sort="0"><font color="green">-</font></td>
                                <td>Opening Balance</td>
                                <td>-</td>
                                <td>-</td>
                                <td class="gmetaldebit"><font color="green">{{ number_format($opening['g_metal_debit'], $weight_accuracy) }} <b>g</b></font></td>
                                <td class="metaldebit"><font color="green">{{ number_format($opening['metal_debit'], $weight_accuracy) }} <b>g</b></font></td>
                                <td class="gmetalcredit"><font color="red">{{ number_format($opening['g_metal_credit'], $weight_accuracy) }} <b>g</b></font></td>
                                <td class="metalcredit"><font color="red">{{ number_format($opening['metal_credit'], $weight_accuracy) }} <b>g</b></font></td>
                                <td class="gmetalbalance"><font >{{ number_format($opening['metal_balance'], $weight_accuracy) }} <b>g</b></font></td>
                                <td class="metalbalance"><font >{{ number_format($opening['metal_balance'], $weight_accuracy) }} <b>g</b></font></td>



                                <td class="currencydebit"><font color="green">{{ number_format($opening['currency_debit'], $amount_accuracy) }} <b>{{ $currencyabb }}</b></font></td>
                                <td class="currencycredit"><font color="red">{{ number_format($opening['currency_credit'], $amount_accuracy) }} <b>{{ $currencyabb }}</b></font></td>
                                <td class="currencybalance"><font>{{ number_format($opening['currency_balance'], $amount_accuracy) }} <b>{{ $currencyabb }}</b></font></td>

                                <td></td>




                                </tr>

                @foreach ($rows as $r)
                  <tr>
                            <td data-sort="{{ $r['date'] ? strtotime($r['date']) : 0 }}"><font color="green""><b>{{ $r['date'] ? date("d/M/Y", strtotime($r['date'])) : '-' }}<b></font></td>
                            <td>{{ $r['type'] }}</td>
                            <td><b>{{ $r['id'] }}</b></td>
                            <td>{{ $r['reference'] }}</td>
                            <td class="gmetaldebit"><font color="green">{{ number_format($r['g_metal_debit'], $weight_accuracy) }} <b>g</b></font></td>
                            <td class="metaldebit"><font color="green">{{ number_format($r['metal_debit'], $weight_accuracy) }} <b>g</b></font></td>
                            <td class="gmetalcredit"><font color="red">{{ number_format($r['g_metal_credit'], $weight_accuracy) }} <b>g</b></font></td>
                            <td class="metalcredit"><font color="red">{{ number_format($r['metal_credit'], $weight_accuracy) }} <b>g</b></font></td>
                            <td class="gmetalbalance"></td>
                            <td class="metalbalance"></td>



                            <td class="currencydebit"><font color="green">{{ number_format($r['currency_debit'], $amount_accuracy) }} <b>{{ $currencyabb }}</b></font></td>
                            <td class="currencycredit"><font color="red">{{ number_format($r['currency_credit'], $amount_accuracy) }} <b>{{ $currencyabb }}</b></font></td>
                            <td class="currencybalance"></td>

                            <td>
                            {!! $r['edit'] !!}
                            </td>

                            </tr>
                @endforeach



            </tbody>
            <tfoot>


                    <tr>
                    <th colspan="4"></th>
                    <th></th>
                    <th></th>
                    <th></th>
                    <th></th>
                    <th style="text-align:center">{{ number_format($balance[6], $weight_accuracy) }} <b>g</b></th>
                    <th style="text-align:center">{{ number_format($balance[1], $weight_accuracy) }} <b>g</b></th>
                    <th></th>
                    <th></th>
                    <th style="text-align:center">{{ number_format($balance[2], $amount_accuracy) }} <b>{{ $currencyabb }}</b></th>
                    <th></th>

                    </tr>


            </tfoot>


        </table>
        @endif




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





    // a metal tab has its own table (partials.partystatement-tab); the legacy ledger is set up below
    var legacyledger = {{ $tab === null ? 'true' : 'false' }};

    // The Print button leaves out the gross metal columns (th.grosscol): the printed statement shows
    // the pure weight and the currency only. The screen and the copy / CSV / Excel / PDF exports keep them.
    var printcolumns = function (idx, data, node) {
        return table.column(idx).visible() && !$(node).hasClass('grosscol');
    };

    var table = legacyledger && $('#statementtable').DataTable({
        "scrollX": true,
        dom: 'Bfrtip',
        paging : false,
        buttons: [
    { extend: 'copy', className: 'btn btn-primary glyphicon glyphicon-duplicate', exportOptions: {columns: ':visible'}, title : "{{ $title }}", footer : true },
    { extend: 'csv', className: 'btn btn-primary glyphicon glyphicon-save-file', exportOptions: {columns: ':visible'}, title : "{{ $title }}", footer : true  },
    { extend: 'excel', className: 'btn btn-primary glyphicon glyphicon-list-alt', exportOptions: {columns: ':visible'}, title : "{{ $title }}", footer : true },
    { extend: 'pdf', className: 'btn btn-primary glyphicon glyphicon-file', exportOptions: {columns: ':visible'}, title : "{{ $title }}", footer : true , orientation: 'landscape', },
    { extend: 'print', className: 'btn btn-primary glyphicon glyphicon-print', exportOptions: {columns: printcolumns}, title : "{{ $title }}", footer : true, orientation: 'landscape',  }

]
    });

    $('#fromdate,#todate').datepicker({
       todayBtn: "linked",
       autoclose: true,
       todayHighlight: true,
       format: 'dd/mm/yyyy',

   })

   $("#filterbydate").on("click", function () {

    window.location = window.location.pathname+"?id={{ $id }}"+"&fromdate="+$('#fromdate').val()+"&todate="+$('#todate').val(){!! $metalTabs->show() ? '+'.json_encode('&metal='.$metalTabs->current) : '' !!};

   });

    var weight_accuracy = {{ $weight_accuracy }};
  var amount_accuracy = {{ $amount_accuracy }};



     if (legacyledger) $('tr').each(function() {

          var tr = $(this);
                if(tr.index() == 0){
                    return;
                }
          var prevtr = tr.prev();

          var prevbalancemetal = prevtr.find(".metalbalance").text().slice(0,-2).replaceAll(",","");
          var metaldebit = tr.find(".metaldebit").text().slice(0,-2).replaceAll(",","");
          var metalcredit = tr.find(".metalcredit").text().slice(0,-2).replaceAll(",","");


          var gprevbalancemetal = prevtr.find(".gmetalbalance").text().slice(0,-2).replaceAll(",","");
          var gmetaldebit = tr.find(".gmetaldebit").text().slice(0,-2).replaceAll(",","");
          var gmetalcredit = tr.find(".gmetalcredit").text().slice(0,-2).replaceAll(",","");

          var prevbalancecurrency = prevtr.find(".currencybalance").text().replace($(".partycurrency").val(), "").replaceAll(",","");
          var currencydebit = tr.find(".currencydebit").text().replace($(".partycurrency").val(), "").replaceAll(",","");
          var currencycredit = tr.find(".currencycredit").text().replace($(".partycurrency").val(), "").replaceAll(",","");

          var metalbalance = (Number(prevbalancemetal) + (Number(metaldebit) - Number(metalcredit) ) ).toFixed(weight_accuracy) ;

          var gmetalbalance = (Number(gprevbalancemetal) + (Number(gmetaldebit) - Number(gmetalcredit) ) ).toFixed(weight_accuracy) ;

          var currencybalance = (Number(prevbalancecurrency) + (Number(currencydebit) - Number(currencycredit) ) ).toFixed(amount_accuracy)


          tr.find('.metalbalance').html("<font>"+Intl.NumberFormat('en-US').format(metalbalance)+" <b>g</b></font>")

         tr.find('.gmetalbalance').html("<font>"+Intl.NumberFormat('en-US').format(gmetalbalance)+" <b>g</b></font>")


          tr.find('.currencybalance').html("<font>"+Intl.NumberFormat('en-US').format(currencybalance)+" <b>"+$(".partycurrency").val()+"</b></font>")




    });

    if (legacyledger) {
    var tr = $('tr');
    $('#statementtable').DataTable().rows(tr).invalidate().draw();
    }


    $('.togglegrossbutton').on('click', function (e) {

        if ($(this).text() == "Hide Gross Details"){
            $(this).text("Show Gross Details")
        }else{
            $(this).text("Hide Gross Details")
        }
        e.preventDefault();

        var column = table.column(4);
        column.visible(!column.visible());

        var column = table.column(6);
        column.visible(!column.visible());

        var column = table.column(8);
        column.visible(!column.visible());

    });







});
</script>
@endpush
