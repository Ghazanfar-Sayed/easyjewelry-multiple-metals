{{-- Port of balancesheet1.php --}}
@extends('layouts.app')

@section('content')
  @php
    // the metal column: the open metal's grams, or on "All metals" the value of every metal (App\Services\MetalPosition)
    $metalcell = fn ($v) => $metalTabs->isAll()
        ? number_format((float) $v, $amount_accuracy).' <b>'.e(fetchcurrencyabb(1)).'</b>'
        : number_format((float) $v, $weight_accuracy).' <b>g</b>';
  @endphp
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
          <h3 class="card-title">{{ $metalTabs->title('Balance Sheet') }}</h3>

        </div>
        <div class="card-body">

        {{-- one tab per metal (App\Support\MetalTabs): "All metals" values the metal, a metal tab shows its grams --}}
        @include('partials.metal-tabs', ['metalTabs' => $metalTabs])
        @if ($metalTabs->show())
          <p class="text-muted mb-0">
            @if ($metalTabs->isAll())
              Metal Value: every metal's grams at its own rate, added up. The currency column is the same on every tab.
            @else
              Metal Balance: {{ $metalTabs->label() }} only. The currency column is the same on every tab (all metals).
            @endif
          </p>
        @endif



        <br>
        <br>



        </br>


        <table class="table table-bordered" id="partnersandequities" width="100%" >
          <thead>
               <tr>
                    <th>Type</th>
                    <th>{{ $metalTabs->isAll() ? 'Metal Value' : 'Metal Balance' }}</th>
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
                        <td>{!! $metalcell($row['metalbalance']) !!}</td>
                        <td>{{ number_format($row['currencybalance'], $amount_accuracy) }} <b>{{ fetchcurrencyabb($rowparty->currency) }}</b></td>
                                             <td align="center"><a type="button" class="btn btn-primary" href="{{ url('/partystatement?id='.$rowparty->id) }}"><i class="fas fa-eye"></i></a></td>

                        </tr>
                @endforeach




                    <tr>
                    {{-- the partners above are the breakdown of the Shareholders account --}}
                    <td><b>{{ \App\Models\Account::shareholdersLabel() }}</b></td>
                    <td>{!! $metalcell($pemetalbalance) !!}</td>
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

                  <td>{!! $metalcell($tpweight) !!}</td>
                                          <td>{{ number_format(0, $amount_accuracy) }} <b>{{ fetchcurrencyabb(1) }}</b></td>
                                             <td align="center"><a type="button" class="btn btn-primary" href="{{ url('/viewitems') }}"><i class="fas fa-eye"></i></a></td>

              </tr>


              <tr>

                                   <td><b>Metal Stock Making</b></td>

                  <td>{!! $metalcell(0) !!}</td>
                                          <td>{{ number_format((float) $tmakingcost, $amount_accuracy) }} <b>{{ fetchcurrencyabb(1) }}</b></td>
                                             <td align="center"><a type="button" class="btn btn-primary" href="{{ url('/viewitems') }}"><i class="fas fa-eye"></i></a></td>

              </tr>

              <tr>
                                        <td><b>Party Balance</b></td>
                                         <td>{!! $metalcell($partymetalbalance) !!}</td>
                                          <td>{{ number_format((float) $partycurrencybalance, $amount_accuracy) }} <b>{{ fetchcurrencyabb(1) }}</b></td>
                                             <td align="center"><a type="button" class="btn btn-primary" href="{{ url('/partybalances') }}"><i class="fas fa-eye"></i></a></td>


              </tr>

              @foreach ($accountgroups as $group)
                  <tr>
                                        <td><b>{{ $group['label'] === 'Bank' ? 'Bank Balance' : $group['label'] }}</b></td>
                                         <td>{!! $metalcell(0) !!}</td>
                                          <td>{{ number_format((float) $group['currencybalance'], $amount_accuracy) }} <b>{{ fetchcurrencyabb(1) }}</b></td>
                                             <td align="center"><a type="button" class="btn btn-primary" href="{{ url('/chartofaccounts') }}"><i class="fas fa-eye"></i></a></td>

              </tr>
              @endforeach


                            <tr>
                                        <td><b>{{ \App\Support\AccountCodes::vatPayableLabel() }}</b></td>
                                         <td>{!! $metalcell(0) !!}</td>
                                          <td>{{ number_format((float) $vatbalance, $amount_accuracy) }} <b>{{ fetchcurrencyabb(1) }}</b></td>
                                             <td align="center"><a type="button" class="btn btn-primary" href="{{ url('/chartofaccounts') }}"><i class="fas fa-eye"></i></a></td>


              </tr>

                    <tr>
                    <td colspan="1"></td>
                    <td>{!! $metalcell($ttotalmetalbalance) !!}</td>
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
                    <td>{!! $metalcell($ttotalmetalbalance + $tttmetalbalance) !!}</td>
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
                    <td><b>{!! strip_tags($metalcell($ttotalmetalbalance + $tttmetalbalance)) !!}</b></td>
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

    // the title names the open metal tab (App\Support\MetalTabs)
    var title = @json($metalTabs->title('Balance Sheet'));





    var table = $('#partnersandequities').DataTable( {
        "scrollX": true,
        dom: 'Bfrtip',
        paging : false,
        sorting : false,
        buttons: [
    { extend: 'copy', className: 'btn btn-primary glyphicon glyphicon-duplicate',  exportOptions: {columns: [0,1,2]},  title : title},
    { extend: 'csv', className: 'btn btn-primary glyphicon glyphicon-save-file',   exportOptions: {columns: [0,1,2]},title : title },
    { extend: 'excel', className: 'btn btn-primary glyphicon glyphicon-list-alt',   exportOptions: {columns: [0,1,2]},title : title },
    { extend: 'pdf', className: 'btn btn-primary glyphicon glyphicon-file',   exportOptions: {columns: [0,1,2]},title : title  },
    { extend: 'print', className: 'btn btn-primary glyphicon glyphicon-print',   exportOptions: {columns: [0,1,2]},title : title   }
]
    });










});
</script>
@endpush
