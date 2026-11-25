{{-- Port of partybalances.php --}}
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
          <h3 class="card-title">{{ $metalTabs->title('Party Balances') }}</h3>

          <button id="showhidezero" class="btn btn-primary" style="float:right">
            @if ($showzero == 0)
              Show Zero
            @else
              Hide Zero
            @endif
          </button>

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

        {{-- one tab per metal the branch trades, "All metals" (money + a gram column per metal) first (App\Support\MetalTabs) --}}
        @include('partials.metal-tabs', ['metalTabs' => $metalTabs])

        <table class="table table-bordered" id="table" width="100%" >

            <thead>
                <tr>
                    <th>Type</th>
                    <th>Name</th>
                    @if ($showmetal)
                    <th>{{ $metalTabs->label() !== null ? $metalTabs->label().' Balance' : 'Metal Balance' }}</th>
                    @endif
                    @foreach ($metalcolumns as $metallabel)
                    <th>{{ $metallabel }} Balance (g)</th>
                    @endforeach
                    <th>Currency Balance</th>
                    <th>View</th>
                </tr>
            </thead>

            <tbody>
                @foreach ($rows as $r)
                    @if ($r['kind'] === 'total')
                        <tr style="background-color:#cfe2ff">
                            <td colspan="1"><b>{{ $r['type'] }}</b></td>
                            <td colspan="1"><b>TOTAL</b></td>
                            @if ($showmetal)
                            <td>{{ number_format($r['metal'], $weight_accuracy) }} <b>g</b></td>
                            @endif
                            @foreach ($metalcolumns as $id => $metallabel)
                            <td>{{ number_format($r['metals'][$id], $weight_accuracy) }} <b>g</b></td>
                            @endforeach
                            <td>{{ number_format($r['currency'], $amount_accuracy) }} <b>{{ $basecurrencyabb }}</b></td>
                            <td></td>
                        </tr>
                    @else
                    @php($rowparty = $r['row'])
                    <tr>
                        <td><b>{{ $r['type'] }}</b></td>
                        <td><b>{{ $r['branchname'] }}</b> : {{ $r['partyname'] }} ({{ $r['currencyabb'] }})</td>
                        @if ($showmetal)
                        <td>{{ number_format($r['metal'], $weight_accuracy) }} <b>g</b></td>
                        @endif
                        @foreach ($metalcolumns as $id => $metallabel)
                        <td>{{ number_format($r['metals'][$id], $weight_accuracy) }} <b>g</b></td>
                        @endforeach
                        <td>{{ number_format($r['currency'], $amount_accuracy) }} <b>{{ $r['currencyabb'] }}</b></td>
                        <td align="center"><a type="button" class="btn btn-primary" href="{{ url('/partystatement?id='.$rowparty->id) }}"><i class="fas fa-eye"></i></a><a type="button" class="btn btn-primary" href="{{ url('/partystatement1?id='.$rowparty->id) }}"><i class="fas fa-eye"></i></a></td>
                    </tr>
                    @endif
                @endforeach
            </tbody>

            <tfoot>
                <tr>
                    <th colspan="2"></th>
                    @if ($showmetal)
                    <th>{{ number_format($totalmetalbalance, $weight_accuracy) }} <b>g</b></th>
                    @endif
                    @foreach ($metalcolumns as $id => $metallabel)
                    <th>{{ number_format($totalmetals[$id], $weight_accuracy) }} <b>g</b></th>
                    @endforeach
                    <th>{{ number_format($totalcurrencybalance, $amount_accuracy) }} <b>{{ $basecurrencyabb }}</b></th>
                    <th></th>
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

    // the title names the open metal tab; "All metals" has a gram column per metal (App\Support\MetalTabs).
    // every column but View
    var title = @json($metalTabs->title('Party Balances'));
    var columns = {!! json_encode(range(0, 2 + ($showmetal ? 1 : 0) + count($metalcolumns))) !!};
    // the dates and Show Zero keep the open tab
    var metal = @json($metalTabs->show() ? '&metal='.urlencode($metalTabs->current) : '');

    var table = $('#table').DataTable( {
        "scrollX": true,
        dom: 'Bfrtip',
        paging : false,
        "order": [0,'desc'],

        rowGroup: {
        dataSrc:[0]
    },
        buttons: [
    { extend: 'copy', className: 'btn btn-primary glyphicon glyphicon-duplicate', exportOptions: {columns: columns}, title : title, footer : true  },
    { extend: 'csv', className: 'btn btn-primary glyphicon glyphicon-save-file', exportOptions: {columns: columns}, title : title, footer : true   },
    { extend: 'excel', className: 'btn btn-primary glyphicon glyphicon-list-alt', exportOptions: {columns: columns}, title : title, footer : true  },
    { extend: 'pdf', className: 'btn btn-primary glyphicon glyphicon-file', exportOptions: {columns: columns}, title : title, footer : true   },
    { extend: 'print', className: 'btn btn-primary glyphicon glyphicon-print', exportOptions: {columns: columns}, title : title, footer : true   }
]
    });

    table.column(0).visible(false)


    $('#fromdate,#todate').datepicker({
       todayBtn: "linked",
       autoclose: true,
       todayHighlight: true,
       format: 'dd/mm/yyyy',

   })

   $("#filterbydate").on("click", function () {

    window.location = window.location.pathname+"?fromdate="+$('#fromdate').val()+"&todate="+$('#todate').val()+metal;

   });

   $("#showhidezero").on("click", function () {


var showhidezero = {{ $showzero == 0 ? 0 : 1 }};

if(showhidezero == 0 || showhidezero == ""){
  showhidezero = 1;
}else{
  showhidezero = 0;

}

  window.location = window.location.pathname+"?showzero="+showhidezero+"&fromdate="+$('#fromdate').val()+"&todate="+$('#todate').val()+metal;

});





});
</script>
@endpush
