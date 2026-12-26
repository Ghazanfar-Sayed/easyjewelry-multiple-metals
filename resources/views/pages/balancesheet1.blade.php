{{-- Port of balancesheet1.php --}}
@extends('layouts.app')

@section('content')
  @php
    // one gram column per metal ($metals: id => name, Gold first), each that metal's own grams (App\Services\MetalPosition)
    $gramcell = fn ($v) => number_format((float) $v, $weight_accuracy).' <b>g</b>';
    // Type + a column per metal + Currency Balance (View is not exported)
    $exportcolumns = range(0, count($metals) + 1);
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
          <h3 class="card-title">Balance Sheet</h3>

        </div>
        <div class="card-body">

        @if (count($metals) > 1)
          <p class="text-muted mb-0">
            One column per metal: each holds that metal's own pure grams only, never added across metals.
          </p>
        @endif

        <br>
        <br>

        <table class="table table-bordered" id="partnersandequities" width="100%" >
          <thead>
               <tr>
                    <th>Type</th>
                    @foreach ($metals as $name)
                    <th>{{ $name }} Balance</th>
                    @endforeach
                    <th>Currency Balance</th>
                    <th>View</th>
                </tr>

          </thead>


          <tbody>

           <tr>
            <td  style="text-align:left;font-size:20px;font-weight:bold">Capital (Partners & Equities)</td>
            @foreach ($metals as $name)
            <td></td>
            @endforeach
            <td></td>
            <td></td>
          </tr>

                @foreach ($partyrows as $row)
                @php($rowparty = $row['party'])
                        <tr>
                        <td><b>{{ fetchbranchname($rowparty->branch) }}</b> : {{ $rowparty->party_name.' '.$rowparty->contact_number }} ({{ fetchcurrencyabb($rowparty->currency) }})</td>
                        @foreach ($metals as $id => $name)
                        <td>{!! $gramcell($row['metals'][$id]) !!}</td>
                        @endforeach
                        <td>{{ number_format($row['currencybalance'], $amount_accuracy) }} <b>{{ fetchcurrencyabb($rowparty->currency) }}</b></td>
                                             <td align="center"><a type="button" class="btn btn-primary" href="{{ url('/partystatement?id='.$rowparty->id) }}"><i class="fas fa-eye"></i></a></td>

                        </tr>
                @endforeach

                    <tr>
                    {{-- the partners above are the breakdown of the Shareholders account --}}
                    <td><b>{{ \App\Models\Account::shareholdersLabel() }}</b></td>
                    @foreach ($metals as $id => $name)
                    <td>{!! $gramcell($pemetals[$id]) !!}</td>
                    @endforeach
                    <td>{{ number_format((float) $pecurrencybalance, $amount_accuracy) }} <b>{{ fetchcurrencyabb(1) }}</b></td>
                    <td></td>
                    </tr>


          <tr>
            <td style="text-align:left;font-size:20px;font-weight:bold">Stock & Liabilities</td>
            @foreach ($metals as $name)
            <td></td>
            @endforeach
            <td></td>
            <td></td>
          </tr>

              <tr>
                                   <td><b>Metal Stock</b></td>
                  @foreach ($metals as $id => $name)
                  <td>{!! $gramcell($stockgrams[$id]) !!}</td>
                  @endforeach
                                          <td>{{ number_format(0, $amount_accuracy) }} <b>{{ fetchcurrencyabb(1) }}</b></td>
                                             <td align="center"><a type="button" class="btn btn-primary" href="{{ url('/viewitems') }}"><i class="fas fa-eye"></i></a></td>
              </tr>


              <tr>
                                   <td><b>Metal Stock Making</b></td>
                  @foreach ($metals as $id => $name)
                  <td>{!! $gramcell($zero[$id]) !!}</td>
                  @endforeach
                                          <td>{{ number_format((float) $tmakingcost, $amount_accuracy) }} <b>{{ fetchcurrencyabb(1) }}</b></td>
                                             <td align="center"><a type="button" class="btn btn-primary" href="{{ url('/viewitems') }}"><i class="fas fa-eye"></i></a></td>
              </tr>

              <tr>
                                        <td><b>Party Balance</b></td>
                  @foreach ($metals as $id => $name)
                  <td>{!! $gramcell($partymetals[$id]) !!}</td>
                  @endforeach
                                          <td>{{ number_format((float) $partycurrencybalance, $amount_accuracy) }} <b>{{ fetchcurrencyabb(1) }}</b></td>
                                             <td align="center"><a type="button" class="btn btn-primary" href="{{ url('/partybalances') }}"><i class="fas fa-eye"></i></a></td>
              </tr>

              @foreach ($accountgroups as $group)
                  <tr>
                                        <td><b>{{ in_array($group['label'], ['Bank', 'Cash'], true) ? $group['label'].' Balance' : $group['label'] }}</b></td>
                  @foreach ($metals as $id => $name)
                  <td>{!! $gramcell($zero[$id]) !!}</td>
                  @endforeach
                                          <td>{{ number_format((float) $group['currencybalance'], $amount_accuracy) }} <b>{{ fetchcurrencyabb(1) }}</b></td>
                                             <td align="center"><a type="button" class="btn btn-primary" href="{{ url('/chartofaccounts') }}"><i class="fas fa-eye"></i></a></td>
              </tr>
              @endforeach


                            <tr>
                                        <td><b>{{ \App\Support\AccountCodes::vatPayableLabel() }}</b></td>
                  @foreach ($metals as $id => $name)
                  <td>{!! $gramcell($zero[$id]) !!}</td>
                  @endforeach
                                          <td>{{ number_format((float) $vatbalance, $amount_accuracy) }} <b>{{ fetchcurrencyabb(1) }}</b></td>
                                             <td align="center"><a type="button" class="btn btn-primary" href="{{ url('/chartofaccounts') }}"><i class="fas fa-eye"></i></a></td>
              </tr>
              @if (round((float) $postdated, $amount_accuracy) != 0)
                            <tr>
                                        <td><b>{{ \App\Support\PostDatedCheque::label() }}</b></td>
                  @foreach ($metals as $id => $name)
                  <td>{!! $gramcell($zero[$id]) !!}</td>
                  @endforeach
                                          <td>{{ number_format((float) $postdated, $amount_accuracy) }} <b>{{ fetchcurrencyabb(1) }}</b></td>
                                             <td align="center"><a type="button" class="btn btn-primary" href="{{ url('/chartofaccounts') }}"><i class="fas fa-eye"></i></a></td>
              </tr>
              @endif

                    <tr>
                    <td colspan="1"></td>
                    @foreach ($metals as $id => $name)
                    <td>{!! $gramcell($ttotalmetalbalance[$id]) !!}</td>
                    @endforeach
                    <td>{{ number_format((float) $ttotalcurrencybalance, $amount_accuracy) }} <b>{{ fetchcurrencyabb(1) }}</b></td>
                    <td></td>
                    </tr>


                  <tr>
            <td style="text-align:left;font-size:20px;font-weight:bold">Difference</td>
            @foreach ($metals as $name)
            <td></td>
            @endforeach
            <td></td>
            <td></td>
          </tr>

                    <tr>
                    <td colspan="1"></td>
                    @foreach ($metals as $id => $name)
                    <td>{!! $gramcell($differencemetals[$id]) !!}</td>
                    @endforeach
                    <td>{{ number_format((float) ($ttotalcurrencybalance + $tttcurrencybalance), $amount_accuracy) }} <b>{{ fetchcurrencyabb(1) }}</b></td>
                    <td></td>
                    </tr>


                  <tr>
            <td style="text-align:left;font-size:20px;font-weight:bold">{{ \App\Services\BalanceSheetDifference::TITLE }}</td>
            @foreach ($metals as $name)
            <td></td>
            @endforeach
            <td></td>
            <td></td>
          </tr>

                  {{-- money lines only: no grams --}}
                  @foreach ($differencelines as $line)
                    <tr>
                    <td><b>{{ $line['label'] }}</b></td>
                    @foreach ($metals as $name)
                    <td></td>
                    @endforeach
                    <td>{{ number_format((float) $line['amount'], $amount_accuracy) }} <b>{{ fetchcurrencyabb(1) }}</b></td>
                    <td></td>
                    </tr>
                  @endforeach

                    <tr>
                    <td><b>Difference</b></td>
                    @foreach ($metals as $id => $name)
                    <td><b>{{ strip_tags($gramcell($differencemetals[$id])) }}</b></td>
                    @endforeach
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

    var title = 'Balance Sheet';
    // every column but View: Type, one per metal, Currency Balance
    var columns = @json($exportcolumns);
    // the PDF turns landscape once three or more metal columns make the table wide
    var orientation = @json(count($metals) > 2 ? 'landscape' : 'portrait');

    var table = $('#partnersandequities').DataTable( {
        "scrollX": true,
        dom: 'Bfrtip',
        paging : false,
        sorting : false,
        buttons: [
    { extend: 'copy', className: 'btn btn-primary glyphicon glyphicon-duplicate',  exportOptions: {columns: columns},  title : title},
    { extend: 'csv', className: 'btn btn-primary glyphicon glyphicon-save-file',   exportOptions: {columns: columns},title : title },
    { extend: 'excel', className: 'btn btn-primary glyphicon glyphicon-list-alt',   exportOptions: {columns: columns},title : title },
    { extend: 'pdf', className: 'btn btn-primary glyphicon glyphicon-file',   exportOptions: {columns: columns},title : title, orientation : orientation  },
    { extend: 'print', className: 'btn btn-primary glyphicon glyphicon-print',   exportOptions: {columns: columns},title : title   }
]
    });

});
</script>
@endpush
