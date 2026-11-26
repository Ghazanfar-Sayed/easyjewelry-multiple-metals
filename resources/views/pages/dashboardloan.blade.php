{{-- Port of dashboardloan.php --}}
@extends('layouts.app')

@section('content')
  <!-- Content Wrapper. Contains page content -->
  <div class="content-wrapper">
    <!-- Content Header (Page header) -->
    <section class="content-header">
      <div class="container-fluid">
        <div class="row mb-2">
          <div class="col-sm-6">
            <h1>Loan Dashboard</h1>
          </div>
        </div>
      </div><!-- /.container-fluid -->
    </section>

  <div class="row">



    <section class="content col-md-12">


      <div class="card" >
        <div class="card-header">
          <h3 class="card-title"><i class="fas fa-cash-register fa-2x" style="color:black;"></i></h3>


        </div>
        <div class="card-body">
          <table class="dashboardtables table table-bordered" style="width:100%">
            <thead>
              <tr>
                <th>Date</th>
                <th>Party</th>
                <th>Amount</th>
                <th>Balance</th>
                <th>Duration</th>
                <th>MIR</th>
                <th>Dute Date</th>
                    <th>Interest</th>

              </tr>
            </thead>
            <tbody>
            @foreach ($loans as $row)
                @php($rowloan = $row['loan'])
                <tr><td data-sort="{{ strtotime($rowloan->date) }}"><b>{{ date('d/M/Y', strtotime($rowloan->date)) }}<b></td>
                <td>{{ fetchpartyname($rowloan->party) }}</td>
                <td>{{ number_format((float) $rowloan->amount, $amount_accuracy) }} <b>{{ $currencyabb }}</b></td>
                <td>{{ number_format((float) $rowloan->amount - $row['tpayment'], $amount_accuracy) }} <b>{{ $currencyabb }}</b></td>

                <td>{{ $rowloan->duration }} <b>Month(s)</b></td>
                <td>{{ $rowloan->mir }} <b>%</b></td>
                <td data-sort="{{ $row['duedate'] }}"><font color="red"><b>{{ date('d/M/Y', $row['duedate']) }}<b></font></td>
                <td><font color="green">{{ number_format($row['interest'], $amount_accuracy) }} <b>{{ $currencyabb }}</b></font></td></tr>
            @endforeach
            </tbody>

            <tfoot>
              <tr>
                  <th colspan="2"></th>

                  <th>{{ number_format($tamount, $amount_accuracy) }}  <b>{{ $currencyabb }}</b></th>
                  <th>{{ number_format($tamountbalance, $amount_accuracy) }}  <b>{{ $currencyabb }}</b></th>

                  <th colspan="4"></th>


              </tr>
            </tfoot>

          </table>


        </div>

      </div>


    </section>



    <section class="content col-md-12">


      <div class="card" >
        <div class="card-header">
          <h3 class="card-title"><i class="fas fa-gem fa-2x" style="color:black;"></i></h3>


        </div>
        <div class="card-body">
          <table class="dashboardtables table table-bordered" style="width:100%">
            <thead>
              <tr>
                <th>Item Code</th>
                @if ($showmetals)
                <th>Metal</th>
                @endif
                <th>Quantity</th>
                <th>G.Weight</th>
                <th>P.Weight</th>

              </tr>
            </thead>
            <tbody>
            @foreach ($items as $row)
                <tr>
                    <td>{{ $row['item']->item_code }}</td>
                    @if ($showmetals)
                    <td class="ej-metal">{{ $row['metal'] }}</td>
                    @endif
                    <td>{{ number_format($row['quantity'], 0) }} <b>Pc(s)</b></td>
                    <td>{{ number_format($row['gweight'], $weight_accuracy) }} <b>g</b></td>
                    <td>{{ number_format($row['pweight'], $weight_accuracy) }} <b>g</b></td>
                    </tr>
            @endforeach
            </tbody>

            <tfoot>
              @if ($showmetals)
              {{-- a subtotal per metal: grams of different metals are never added --}}
              @foreach ($metaltotals as $metalid => $mt)
              <tr class="ej-metal-total" data-metal="{{ $metalid }}">
                  <th></th>
                  <th>{{ \App\Support\Metal::label($metalid) }}</th>
                  <th>{{ $mt['quantity'] }}  <b>Pc(s)</b></th>
                  <th>{{ number_format($mt['gweight'], $weight_accuracy) }}  <b>g</b></th>
                  <th>{{ number_format($mt['pweight'], $weight_accuracy) }}  <b>g</b></th>
              </tr>
              @endforeach
              @else
              <tr>
                  <th></th>
                  <th>{{ $tquantity }}  <b>Pc(s)</b></th>
                  <th>{{ number_format($tgweight, $weight_accuracy) }}  <b>g</b></th>
                  <th>{{ number_format($tpweight, $weight_accuracy) }}  <b>g</b></th>


              </tr>
              @endif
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
        "scrollY":"28vh",
        "scrollCollapse": false,

        });

});
</script>
@endpush
