{{-- Port of balancesheet1.php --}}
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
          <h3 class="card-title">Balance Sheet</h3>

        </div>
        <div class="card-body">



        <br>
        <br>



        </br>


        <table class="table table-bordered" id="partnersandequities" width="100%" >
          <thead>
               <tr>
                    <th>Type</th>
                    <th>Metal Balance</th>
                    <th>Currency Balance</th>
                    <th>View</th>
                </tr>

          </thead>


          <tbody>



           <tr>
            <td  style="text-align:left;font-size:20px;font-weight:bold">Capital (Partners & Equities)</td>
            <td></td>
            <td></td>
            <td></td>
          </tr>



                @foreach ($partyrows as $row)
                @php($rowparty = $row['party'])
                        <tr>
                        <td><b>{{ fetchbranchname($rowparty->branch) }}</b> : {{ $rowparty->party_name.' '.$rowparty->contact_number }} ({{ fetchcurrencyabb($rowparty->currency) }})</td>
                        <td>{{ number_format($row['metalbalance'], $weight_accuracy) }} <b>g</b></td>
                        <td>{{ number_format($row['currencybalance'], $amount_accuracy) }} <b>{{ fetchcurrencyabb($rowparty->currency) }}</b></td>
                                             <td align="center"><a type="button" class="btn btn-primary" href="{{ url('/partystatement?id='.$rowparty->id) }}"><i class="fas fa-eye"></i></a></td>

                        </tr>
                @endforeach




                    <tr>
                    {{-- the partners above are the breakdown of the Shareholders account --}}
                    <td><b>{{ \App\Models\Account::shareholdersLabel() }}</b></td>
                    <td>{{ number_format((float) $pemetalbalance, $weight_accuracy) }} <b>g</b></td>
                    <td>{{ number_format((float) $pecurrencybalance, $amount_accuracy) }} <b>{{ fetchcurrencyabb(1) }}</b></td>
                    <td></td>
                    </tr>


          <tr>
            <td style="text-align:left;font-size:20px;font-weight:bold">Stock & Liabilities</td>
            <td></td>
            <td></td>
            <td></td>
          </tr>




              <tr>

                                   <td><b>Metal Stock</b></td>

                  <td>{{ number_format((float) $tpweight, $weight_accuracy) }}  <b>g</b></td>
                                          <td>{{ number_format(0, $amount_accuracy) }} <b>{{ fetchcurrencyabb(1) }}</b></td>
                                             <td align="center"><a type="button" class="btn btn-primary" href="{{ url('/viewitems') }}"><i class="fas fa-eye"></i></a></td>

              </tr>


              <tr>

                                   <td><b>Metal Stock Making</b></td>

                  <td>{{ number_format(0, $weight_accuracy) }}  <b>g</b></td>
                                          <td>{{ number_format((float) $tmakingcost, $amount_accuracy) }} <b>{{ fetchcurrencyabb(1) }}</b></td>
                                             <td align="center"><a type="button" class="btn btn-primary" href="{{ url('/viewitems') }}"><i class="fas fa-eye"></i></a></td>

              </tr>

              <tr>
                                        <td><b>Party Balance</b></td>
                                         <td>{{ number_format((float) $partymetalbalance, $weight_accuracy) }}  <b>g</b></td>
                                          <td>{{ number_format((float) $partycurrencybalance, $amount_accuracy) }} <b>{{ fetchcurrencyabb(1) }}</b></td>
                                             <td align="center"><a type="button" class="btn btn-primary" href="{{ url('/partybalances') }}"><i class="fas fa-eye"></i></a></td>


              </tr>

              @foreach ($accountgroups as $group)
                  <tr>
                                        <td><b>{{ $group['label'] === 'Bank' ? 'Bank Balance' : $group['label'] }}</b></td>
                                         <td>{{ number_format(0, $weight_accuracy) }}  <b>g</b></td>
                                          <td>{{ number_format((float) $group['currencybalance'], $amount_accuracy) }} <b>{{ fetchcurrencyabb(1) }}</b></td>
                                             <td align="center"><a type="button" class="btn btn-primary" href="{{ url('/chartofaccounts') }}"><i class="fas fa-eye"></i></a></td>

              </tr>
              @endforeach


                            <tr>
                                        <td><b>{{ \App\Support\AccountCodes::vatPayableLabel() }}</b></td>
                                         <td>{{ number_format(0, $weight_accuracy) }}  <b>g</b></td>
                                          <td>{{ number_format((float) $vatbalance, $amount_accuracy) }} <b>{{ fetchcurrencyabb(1) }}</b></td>
                                             <td align="center"><a type="button" class="btn btn-primary" href="{{ url('/chartofaccounts') }}"><i class="fas fa-eye"></i></a></td>


              </tr>

                    <tr>
                    <td colspan="1"></td>
                    <td>{{ number_format((float) $ttotalmetalbalance, $weight_accuracy) }} <b>g</b></td>
                    <td>{{ number_format((float) $ttotalcurrencybalance, $amount_accuracy) }} <b>{{ fetchcurrencyabb(1) }}</b></td>
                    <td></td>
                    </tr>



                  <tr>
            <td style="text-align:left;font-size:20px;font-weight:bold">Difference</td>
            <td></td>
            <td></td>
            <td></td>
          </tr>



                    <tr>
                    <td colspan="1"></td>
                    <td>{{ number_format((float) ($ttotalmetalbalance + $tttmetalbalance), $weight_accuracy) }} <b>g</b></td>
                    <td>{{ number_format((float) ($ttotalcurrencybalance + $tttcurrencybalance), $amount_accuracy) }} <b>{{ fetchcurrencyabb(1) }}</b></td>
                    <td></td>
                    </tr>



                  <tr>
            <td style="text-align:left;font-size:20px;font-weight:bold">{{ \App\Services\BalanceSheetDifference::TITLE }}</td>
            <td></td>
            <td></td>
            <td></td>
          </tr>

                  @foreach ($differencelines as $line)
                    <tr>
                    <td><b>{{ $line['label'] }}</b></td>
                    <td></td>
                    <td>{{ number_format((float) $line['amount'], $amount_accuracy) }} <b>{{ fetchcurrencyabb(1) }}</b></td>
                    <td></td>
                    </tr>
                  @endforeach

                    <tr>
                    <td><b>Difference</b></td>
                    <td><b>{{ number_format((float) ($ttotalmetalbalance + $tttmetalbalance), $weight_accuracy) }} g</b></td>
                    <td><b>{{ number_format((float) ($ttotalcurrencybalance + $tttcurrencybalance), $amount_accuracy) }} {{ fetchcurrencyabb(1) }}</b></td>
                    <td></td>
                    </tr>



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





    var table = $('#partnersandequities').DataTable( {
        "scrollX": true,
        dom: 'Bfrtip',
        paging : false,
        sorting : false,
        buttons: [
    { extend: 'copy', className: 'btn btn-primary glyphicon glyphicon-duplicate',  exportOptions: {columns: [0,1,2]},  title : 'Balance Sheet'},
    { extend: 'csv', className: 'btn btn-primary glyphicon glyphicon-save-file',   exportOptions: {columns: [0,1,2]},title : 'Balance Sheet' },
    { extend: 'excel', className: 'btn btn-primary glyphicon glyphicon-list-alt',   exportOptions: {columns: [0,1,2]},title : 'Balance Sheet' },
    { extend: 'pdf', className: 'btn btn-primary glyphicon glyphicon-file',   exportOptions: {columns: [0,1,2]},title : 'Balance Sheet'  },
    { extend: 'print', className: 'btn btn-primary glyphicon glyphicon-print',   exportOptions: {columns: [0,1,2]},title : 'Balance Sheet'   }
]
    });










});
</script>
@endpush
