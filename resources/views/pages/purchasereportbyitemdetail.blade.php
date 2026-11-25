{{-- Port of purchasereportbyitemdetail.php --}}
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
          <h3 class="card-title">{{ $metalTabs->title('Purchase Report By Item Detail') }}</h3>
          <h3 class="card-title" style="float:right">{{ $rowitem->item_code ?? '' }}</h3>


        </div>
        <div class="card-body">

        @include('partials.trade-metal-tabs')

        <div class="daterangefilter">

        <div class="row">

        <div class="col-md-5">
          <div class="input-group">
              <div class="input-group-prepend">
                    <span class="input-group-text"><b>From</b></span>
                  </div>
                  <input type="text" class="form-control"  id="fromdate" value="{{ request('fromdate') }}"  autocomplete="off" placeholder="dd/mm/yyyy" required>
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
                  <input type="text" class="form-control"  id="todate" value="{{ request('todate') }}"  autocomplete="off" placeholder="dd/mm/yyyy" required>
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

        <table class="table table-bordered" id="table" width="100%" >

            <thead>
                <tr>
                <th>Date &amp; Time</th>
                <th>Type</th>
                    <th>Bill ID</th>
                    <th>Item Code</th>
                    <th>Quantity</th>
                    @if ($showgrams)
                    <th>G.Weight </th>
                    @endif
                    @if ($showgrams)
                    <th>P.Weight </th>
                    @endif
                    <th>Amount</th>
                    <th>Purchaser</th>
                    <th>Creator</th>
                    <th>Branch</th>
                    <th>View</th>
                </tr>
            </thead>

            <tbody>
                @foreach ($rows as $row)
                @php($rowpurchase = $row['rowpurchase'])
                <tr>
                            <td data-sort="{{ strtotime($rowpurchase->date) }}"><font color="red"><b>{{ report_datetime($rowpurchase->date, $rowpurchase->created_at) }}<b></font></td>
                            <td>{!! $row['type'] !!}</td>
                            <td><b>{{ $rowpurchase->id }}<b></td>
                            <td><b>{{ $row['rowitem']->item_code }}</b></td>
                            <td data-sort="{{ $row['qty'] }}">{{ number_format($row['qty'], 0) }} <b>PC(s)</b></td>
                            @if ($showgrams)
                            <td data-sort="{{ $row['gweight'] }}">{{ number_format($row['gweight'], $weight_accuracy) }} <b>g</b></td>
                            @endif
                            @if ($showgrams)
                            <td data-sort="{{ $row['pweight'] }}">{{ number_format($row['pweight'], $weight_accuracy) }} <b>g</b></td>
                            @endif
                            <td data-sort="{{ $rowpurchase->totalitem }}">{{ number_format((float) $rowpurchase->totalitem, $amount_accuracy) }} <b>{{ fetchcurrencyabb($rowpurchase->currency) }}</b></td>
                            <td><b>{{ fetchusername($rowpurchase->purchaser) }}</b></td>
                            <td>{{ fetchusername($rowpurchase->creator) }}</td>
                            <td><b>{{ fetchbranchname($rowpurchase->branch) }}</b></td>
                            <td>
                            <a type="button" href="{{ url('/viewbill?id='.$rowpurchase->id) }}"  class="btn btn-primary btnprintpurchasereportbybranchdetail" style="width:100%" {{ $disabled }}><i  style="color:#ffffff" class="fas fa-eye"></i></a>
                            </td>

                          </tr>
                @endforeach
            </tbody>

            <tfoot>
                    <tr>
                    <th colspan="4"></th>
                    <td>{{ number_format($totalqty, 0) }} <b>PC(s)</b></td>
                    @if ($showgrams)
                    <th>{{ number_format($totalgweight, $weight_accuracy) }} <b>g</b></th>
                    @endif
                    @if ($showgrams)
                    <th>{{ number_format($totalpweight, $weight_accuracy) }} <b>g</b></th>
                    @endif
                    <th>{{ number_format($totalamount, $amount_accuracy) }} <b>{{ fetchcurrencyabb(1) }}</b></th>

                    <th colspan="4"></th>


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


    var table = $('#table').DataTable( {
        "scrollX": true,
        dom: 'Bfrtip',
        paging : false,
        "order": [],

        buttons: [
    { extend: 'copy', className: 'btn btn-primary glyphicon glyphicon-duplicate', exportOptions: {columns: {!! json_encode(\App\Services\TradeReportMetal::exportColumns([0,1,2,3,4,5,6,7,8,9,10], [5,6], $showgrams)) !!}}, title : @json($metalTabs->title('Purchase Report By Item Detail')), footer : true  },
    { extend: 'csv', className: 'btn btn-primary glyphicon glyphicon-save-file', exportOptions: {columns: {!! json_encode(\App\Services\TradeReportMetal::exportColumns([0,1,2,3,4,5,6,7,8,9,10], [5,6], $showgrams)) !!}}, title : @json($metalTabs->title('Purchase Report By Item Detail')), footer : true   },
    { extend: 'excel', className: 'btn btn-primary glyphicon glyphicon-list-alt', exportOptions: {columns: {!! json_encode(\App\Services\TradeReportMetal::exportColumns([0,1,2,3,4,5,6,7,8,9,10], [5,6], $showgrams)) !!}}, title : @json($metalTabs->title('Purchase Report By Item Detail')), footer : true  },
    { extend: 'pdf', className: 'btn btn-primary glyphicon glyphicon-file', exportOptions: {columns: {!! json_encode(\App\Services\TradeReportMetal::exportColumns([0,1,2,3,4,5,6,7,8,9,10], [5,6], $showgrams)) !!}}, title : @json($metalTabs->title('Purchase Report By Item Detail')), footer : true   },
    { extend: 'print', className: 'btn btn-primary glyphicon glyphicon-print', exportOptions: {columns: {!! json_encode(\App\Services\TradeReportMetal::exportColumns([0,1,2,3,4,5,6,7,8,9,10], [5,6], $showgrams)) !!}}, title : @json($metalTabs->title('Purchase Report By Item Detail')), footer : true   }
]
    });

    $('#fromdate,#todate').datepicker({
       todayBtn: "linked",
       autoclose: true,
       todayHighlight: true,
       format: 'dd/mm/yyyy',

   })

   $("#filterbydate").on("click", function () {

    window.location = window.location.pathname+"?fromdate="+$('#fromdate').val()+"&todate="+$('#todate').val()+@json($metalquery);

   });




});
</script>
@endpush
