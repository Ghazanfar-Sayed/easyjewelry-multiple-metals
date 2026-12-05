{{-- Port of fixingreport.php --}}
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
          <h3 class="card-title">{{ $metalTabs->title('Fixing Report') }}</h3>
          <h3 class="card-title" style="float:right"></h3>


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
            <button type="button" class="btn btn-danger" style="width:100%" onclick="window.location = window.location.pathname + (metal ? '?metal=' + encodeURIComponent(metal) : '');">Clear</button>
        </div>

        </div>
        </div>

        <br>
        <br>

        {{-- one tab per metal the branch trades (App\Support\MetalTabs) --}}
        @include('partials.metal-tabs', ['metalTabs' => $metalTabs])

        <table class="table table-bordered" id="table" width="100%" >

            <thead>
                <tr>
                <th>Date &amp; Time</th>
                <th>ID</th>
                    <th>Type</th>
                    <th>Ref</th>
                    <th>Party</th>
                    <th>Memo</th>
                    <th>P.Weight </th>
                    @if ($showOzRate)
                    <th>Rate (Ounce)</th>
                    @endif
                    <th>Amount</th>
                    <th>Creator</th>
                    <th>Branch</th>
                    <th>View</th>
                </tr>
            </thead>

            <tbody>
                @foreach ($rows as $row)
                @php($rowfixing = $row['fixing'])
                            <tr>
                            <td data-sort="{{ strtotime($rowfixing->date) }}"><font color="red"><b>{{ report_datetime($rowfixing->date, $rowfixing->created_at) }}<b></font></td>
                            <td><b>{{ $rowfixing->id }}<b></td>
                            <td>{{ $row['type'] }}</td>
                            <td>{{ $rowfixing->fixingrefnumber }}</td>
                            <td>{{ fetchpartyname($rowfixing->party) }}</td>
                            <td>{{ $rowfixing->memo }}</td>
                            <td data-sort="{{ $rowfixing->pweight }}">{{ number_format((float) $rowfixing->pweight, $weight_accuracy) }} <b>g</b></td>
                            @if ($showOzRate)
                            <td data-sort="{{ $rowfixing->metalozrate }}">{{ number_format((float) $rowfixing->metalozrate, $exchange_accuracy) }} <b>$</b></td>
                            @endif
                            <td data-sort="{{ $rowfixing->amount }}">{{ number_format((float) $rowfixing->amount, $amount_accuracy) }} <b>{{ fetchcurrencyabb($rowfixing->currency) }}</b></td>
                            <td>{{ fetchusername($rowfixing->creator) }}</td>
                            <td><b>{{ fetchbranchname($rowfixing->branch) }}</b></td>
                            <td>
                            <a type="button" href="{{ url('/viewfixing?id='.$rowfixing->id) }}"  class="btn btn-primary btnviewfixingreport" style="width:100%" {{ $disabled }}><i  style="color:#ffffff" class="fas fa-eye"></i></a>
                            </td>

                          </tr>
                @endforeach
            </tbody>


        </table>

</br>
</br>

    <table class="table table-bordered" id="totals" width="100%" >

            <thead>
                <tr>



                    <th>Buy (Currency to Metal) P.Weight</th>
                    <th>Buy (Currency to Metal) Amount</th>
                    <th>Sell (Metal to Currency) P.Weight</th>
                    <th>Sell (Metal to Currency) Amount</th>
                    <th> Remaining P.Weight</th>
                    <th> Remaining Amount</th>

                </tr>
            </thead>

            <tbody>

              <tr>

                  <td>{{ number_format((float) $totalpweightb, $weight_accuracy) }}  <b>g</b></td>
                  <td>{{ number_format((float) $totalamountb, $amount_accuracy) }}  <b>{{ fetchcurrencyabb(1) }}</b></td>
                  <td>{{ number_format((float) $totalpweights, $weight_accuracy) }}  <b>g</b></td>
                <td>{{ number_format((float) $totalamounts, $amount_accuracy) }}  <b>{{ fetchcurrencyabb(1) }}</b></td>
                <td>{{ number_format((float) ($totalpweightb - $totalpweights), $weight_accuracy) }}  <b>g</b></td>
                <td>{{ number_format((float) ($totalamounts - $totalamountb), $amount_accuracy) }}  <b>{{ fetchcurrencyabb(1) }}</b></td>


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

    // the open metal tab and the title naming it (App\Support\MetalTabs)
    var metal = @json($metalTabs->show() ? $metalTabs->current : null);
    var title = @json($metalTabs->title('Fixing Report'));


    var table = $('#table').DataTable( {
        "scrollX": true,
        dom: 'Bfrtip',
        paging : false,
        "order": [],

        buttons: [
    { extend: 'copy', className: 'btn btn-primary glyphicon glyphicon-duplicate', exportOptions: {columns: ':not(:last-child)'}, title : title, footer : true  },
    { extend: 'csv', className: 'btn btn-primary glyphicon glyphicon-save-file', exportOptions: {columns: ':not(:last-child)'}, title : title, footer : true   },
    { extend: 'excel', className: 'btn btn-primary glyphicon glyphicon-list-alt', exportOptions: {columns: ':not(:last-child)'}, title : title, footer : true  },
    { extend: 'pdf', className: 'btn btn-primary glyphicon glyphicon-file', exportOptions: {columns: ':not(:last-child)'}, title : title, footer : true   },
    { extend: 'print', className: 'btn btn-primary glyphicon glyphicon-print', exportOptions: {columns: ':not(:last-child)'}, title : title, footer : true   }
]
    });

    $('#fromdate,#todate').datepicker({
       todayBtn: "linked",
       autoclose: true,
       todayHighlight: true,
       format: 'dd/mm/yyyy',

   })

   $("#filterbydate").on("click", function () {

    window.location = window.location.pathname+"?fromdate="+$('#fromdate').val()+"&todate="+$('#todate').val()+(metal ? "&metal="+encodeURIComponent(metal) : "");

   });

       var table = $('#totals').DataTable( {
        "scrollX": true,
        dom: 'Bfrtip',
        paging : false,
        buttons: [
    { extend: 'copy', className: 'btn btn-primary glyphicon glyphicon-duplicate', exportOptions: {columns: [0,1,2,3,4,5]}, title : title + ' Totals', footer : true  },
    { extend: 'csv', className: 'btn btn-primary glyphicon glyphicon-save-file', exportOptions: {columns: [0,1,2,3,4,5]}, title : title + ' Totals', footer : true   },
    { extend: 'excel', className: 'btn btn-primary glyphicon glyphicon-list-alt', exportOptions: {columns: [0,1,2,3,4,5]}, title : title + ' Totals', footer : true  },
    { extend: 'pdf', className: 'btn btn-primary glyphicon glyphicon-file', exportOptions: {columns: [0,1,2,3,4,5]}, title : title + ' Totals', footer : true   },
    { extend: 'print', className: 'btn btn-primary glyphicon glyphicon-print', exportOptions: {columns: [0,1,2,3,4,5]}, title : title + ' Totals', footer : true   }
]
    });




});
</script>
@endpush
