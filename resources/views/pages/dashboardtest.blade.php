{{-- Port of dashboardtest.php --}}
@extends('layouts.app')

@section('content')
  <!-- Content Wrapper. Contains page content -->
  <div class="content-wrapper">
    <!-- Content Header (Page header) -->
    <section class="content-header">
      <div class="container-fluid">
        <div class="row mb-2">
          <div class="col-sm-12">
            <h1 style="display:inline">Dashboard</h1>
              <div class="btn-group mr-2" role="group" style="float:right;display:inline">
                <button type="button" class="btn btn-primary" id="dashboard1">1</button>
                <button type="button" class="btn btn-primary" id="dashboard2">2</button>
                <button type="button" class="btn btn-primary" id="dashboard3">3</button>
              </div>

          </div>

        </div>
      </div><!-- /.container-fluid -->
    </section>




  <div class="row">


      <section class="content col-md-12" id="dailyreport" >


      <div class="card" >
        <div class="card-header">
          <h3 class="card-title"><i class="fas fa-clipboard-check fa-2x" style="color:black;"></i></h3>
          <h3 class="card-title" style="float:right">{!! $accountheader !!}</h3>



        </div>
        <div class="card-body">

        <label>Previous Balance </label>   <i class="fas fa-chevron-circle-right" style="color:red"></i> <span style="float:right"><font size="+2">{{ number_format($previousbalance, $amount_accuracy) }} <b>{{ $accountcurrencyabb }}</b></font></span>
        <br><br>
          <table class="dashboardtables70vh table table-bordered"  style="width:100%">

            <thead>
                <tr>
                    <th>Date</th>
                    <th>Type</th>
                    <th>ID</th>
                    <th>Currency Debit</th>
                    <th>Currency Credit</th>
                </tr>
            </thead>

            <tbody>
                @foreach ($reportrows as $r)
                  <tr>
                            <td data-sort="{{ strtotime($r['date']) }}"><font color="red"><b>{{ date("d/M/Y", strtotime($r['date'])) }}<b></font></td>
                            <td>{{ $r['type'] }}</td>
                            <td><b>{{ $r['id'] }}</b></td>
                            <td><font color="green">{{ number_format($r['currency_debit'], $amount_accuracy) }} <b>{{ $accountcurrencyabb }}</b></font></td>
                            <td><font color="red">{{ number_format($r['currency_credit'], $amount_accuracy) }} <b>{{ $accountcurrencyabb }}</b></font></td>

                            </tr>
                @endforeach



            </tbody>
            <tfoot>


                    <tr>
                    <th colspan="3"></th>
                    <th colspan="2" style="text-align:center">{!! $currency_balance !!}</th>

                    </tr>


            </tfoot>


          </table>


        </div>

      </div>


    </section>



    <section class="content col-md-6" id="wholesalepartybalances" >


      <div class="card" >
        <div class="card-header">
          <h3 class="card-title"><i class="fas fa-people-arrows fa-2x" style="color:black;"></i></h3>
         <h3 class="card-title" style="float:right"><b>Wholesale</b></h3>


        </div>
        <div class="card-body">
          <table class="dashboardtables70vh table table-bordered"  style="width:100%">
            <thead>
              <tr>
                <th>Name</th>
                <th>Metal Balance</th>
                <th>Currency Balance</th>
                <th>View</th>

              </tr>
            </thead>
            <tbody>
            @foreach ($wholesale as $p)
            @php($rowparty = $p['row'])
                      <tr>
                      <td><b>{{ $p['branchname'] }}</b> : {{ $rowparty->party_name }} ({{ $p['currencyabb'] }}) </td>
                      <td>{{ number_format($p['metalbalance'], $weight_accuracy) }} <b>g</b></td>
                      <td>{{ number_format($p['currencybalance'], $amount_accuracy) }} <b>{{ $p['currencyabb'] }}</b></td>
                      <td align="center"><button type="button" class="btn btn-primary" onclick="location.href='{{ url('/partystatement') }}?id={{ $rowparty->id }}';"><i class="fas fa-eye"></i></button></td>
                    </tr>
            @endforeach
            </tbody>

            <tfoot>


                    <tr>
                    <th ></th>
                    <th>{{ number_format($wholesaletotalmetal, $weight_accuracy) }} <b>g</b></th>
                    <th>{{ number_format($wholesaletotalcurrency, $amount_accuracy) }} <b>{{ $basecurrencyabb }}</b></th>
                    <th></th>
                    </tr>


            </tfoot>

          </table>


        </div>

      </div>


    </section>

     <section class="content col-md-6" id="retailpartybalances" >


      <div class="card" >
        <div class="card-header">
          <h3 class="card-title"><i class="fas fa-people-arrows fa-2x" style="color:black;"></i></h3>
            <h3 class="card-title" style="float:right"><b>Retail</b></h3>
        </div>
        <div class="card-body">
          <table class="dashboardtables70vh table table-bordered"  style="width:100%">
            <thead>
              <tr>
                <th>Name</th>
                <th>Metal Balance</th>
                <th>Currency Balance</th>
                <th>View</th>

              </tr>
            </thead>
            <tbody>
            @foreach ($retail as $p)
            @php($rowparty = $p['row'])
                      <tr>
                      <td><b>{{ $p['branchname'] }}</b> : {{ $rowparty->party_name }} ({{ $p['currencyabb'] }}) </td>
                      <td>{{ number_format($p['metalbalance'], $weight_accuracy) }} <b>g</b></td>
                      <td>{{ number_format($p['currencybalance'], $amount_accuracy) }} <b>{{ $p['currencyabb'] }}</b></td>
                      <td align="center"><button type="button" class="btn btn-primary" onclick="location.href='{{ url('/partystatement') }}?id={{ $rowparty->id }}';"><i class="fas fa-eye"></i></button></td>
                    </tr>
            @endforeach
            </tbody>

            <tfoot>


                    <tr>
                    <th ></th>
                    <th>{{ number_format($retailtotalmetal, $weight_accuracy) }} <b>g</b></th>
                    <th>{{ number_format($retailtotalcurrency, $amount_accuracy) }} <b>{{ $basecurrencyabb }}</b></th>
                    <th></th>
                    </tr>


            </tfoot>

          </table>


        </div>

      </div>


    </section>

     <section class="content col-md-6" id="accountbalances">


      <div class="card" >
        <div class="card-header">
          <h3 class="card-title"><i class="fas fa-university fa-2x" style="color:black;"></i></h3>

        </div>
        <div class="card-body">
          <table class="dashboardtables70vh table table-bordered"  style="width:100%">
            <thead>
              <tr>
                <th>Name</th>
                <th>Balance</th>
                <th>View</th>

              </tr>
            </thead>
            <tbody>
            @foreach ($accounts as $a)
            @php($rowacc = $a['row'])
                  <tr>
                        <td><b>{{ $a['branchname'] }}</b> : {{ $rowacc->name }} ({{ $a['currencyabb'] }}) </td>
                        <td>{{ number_format($a['balance'], $amount_accuracy) }} <b>{{ $a['currencyabb'] }}</b></td>
                        <td align="center"><button type="button" class="btn btn-primary" onclick="location.href='{{ url('/accountstatement') }}?id={{ $rowacc->id }}';"><i class="fas fa-eye"></i></button></td>
                      </tr>
            @endforeach
            </tbody>

            <tfoot>


                    <tr>
                    <th></th>
                    <th>{{ number_format($totalbalance, $amount_accuracy) }} <b>{{ $basecurrencyabb }}</b></th>
                    <th></th>
                    </tr>


            </tfoot>

          </table>


        </div>

      </div>


    </section>

    <section class="content col-md-6" id="stock">


      <div class="card" >
        <div class="card-header">
          <h3 class="card-title"><i class="fas fa-gem fa-2x" style="color:black;"></i></h3>


        </div>
        <div class="card-body">
          <table class="dashboardtables70vh table table-bordered" style="width:100%">
            <thead>
              <tr>
                <th>Item Code</th>
                <th>Quantity</th>
                <th>G.Weight</th>
                <th>P.Weight</th>
                <th>Barcoding Status</th>
                <th>View</th>

              </tr>
            </thead>
            <tbody>
            @foreach ($stock as $s)
            @php($rowitem = $s['row'])
                  <tr>
                        <td>{{ $rowitem->item_code }}</td>
                        <td>{{ $s['quantity'] }} <b>Pc(s)</b></td>
                        <td>{{ number_format($s['gweight'], $weight_accuracy) }} <b>g</b></td>
                        <td>{{ number_format($s['pweight'], $weight_accuracy) }} <b>g</b></td>
                        <td>{!! $s['status'] !!}</td>
                        {!! $s['viewtd'] !!}
                      </tr>
            @endforeach
            </tbody>

            <tfoot>
              <tr>
                  <th></th>
                  <th>{{ $tquantity }}  <b>Pc(s)</b></th>
                  <th>{{ number_format($tgweight, $weight_accuracy) }}  <b>g</b></th>
                  <th>{{ number_format($tpweight, $weight_accuracy) }}  <b>g</b></th>
                  <th></th>
                  <th></th>

              </tr>
            </tfoot>

          </table>


        </div>

      </div>


    </section>




  </div>

  </div>
@endsection

@push('scripts')
<script>
$(document).ready (function (){


    var table = $('.dashboardtables').DataTable( {

        "searching": false,
        "paging": false,
        "info" : false,
        "scrollCollapse": false,

        });

        var table = $('.dashboardtables70vh').DataTable( {

        "searching": false,
        "paging": false,
        "info" : false,
        "scrollY":"70vh",
        "scrollCollapse": false,

        });

            $('#stock,#wholesalepartybalances,#accountbalances,#retailpartybalances').hide();


            $('#dashboard1').on('click', function() {
            $('#stock,#wholesalepartybalances,#accountbalances,#retailpartybalances,#dailyreport').hide();
              $('#dailyreport').show();


          });


          $('#dashboard2').on('click', function() {
            $('#stock,#wholesalepartybalances,#accountbalances,#retailpartybalances,#dailyreport').hide();
              $('#stock,#wholesalepartybalances').show();


          });

         $('#dashboard3').on('click', function() {
            $('#stock,#wholesalepartybalances,#accountbalances,#retailpartybalances,#dailyreport').hide();
              $('#accountbalances,#retailpartybalances').show();


          });


});
</script>
@endpush
