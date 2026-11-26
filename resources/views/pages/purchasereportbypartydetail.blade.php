{{-- Port of purchasereportbypartydetail.php --}}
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
          <h3 class="card-title">{{ $metalTabs->title('Purchase Report By Party Detail') }}</h3>
          <h3 class="card-title" style="float:right">{{ fetchpartyname($rowparty->id ?? null) }}</h3>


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
            <button type="button" class="btn btn-danger" style="width:100%" onclick="window.location = window.location.pathname+'?id={{ request('id') }}';">Clear</button>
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
                    <th>Party Name</th>
                    @if ($showgrams)
                    <th>Metal Amount</th>
                    @endif
                    <th>Currency Amount</th>
                    <th>Currency Amount (Primary)</th>
                    <th>Total Amount</th>
                    <th>Total Amount (Primary)</th>
                    <th>Purchaser</th>
                    <th>Creator</th>
                    <th>Branch</th>
                    <th>View</th>
                </tr>
            </thead>

            <tbody>
                @foreach ($rows as $row)
                @php($rowbill = $row['rowbill'])
                <tr>
                       <td data-sort="{{ strtotime($rowbill->date) }}"><font color="red"><b>{{ report_datetime($rowbill->date, $rowbill->created_at) }}<b></font></td>
                       <td>{!! $row['type'] !!}</td>
                       <td><b>{{ $rowbill->id }}<b></td>
                       <td>{{ fetchpartyname($rowbill->party) }}</td>
                       @if ($showgrams)
                       <td>{{ number_format($row['metalpurchase'], $weight_accuracy) }} <b>g</b></td>
                       @endif
                       <td>{{ number_format($row['currencypurchase'], $amount_accuracy) }} <b>{{ fetchcurrencyabb($rowbill->currency) }}</b></td>
                       <td>{{ number_format($row['currencypurchaseprimary'], $amount_accuracy) }} <b>{{ fetchcurrencyabb(1) }}</b></td>
                       <td>{{ number_format($row['totalpurchase'], $amount_accuracy) }} <b>{{ fetchcurrencyabb($rowbill->currency) }}</b></td>
                       <td>{{ number_format($row['totalpurchaseprimary'], $amount_accuracy) }} <b>{{ fetchcurrencyabb(1) }}</b></td>
                       <td><b>{{ fetchusername($rowbill->purchaser) }}</b></td>
                       <td>{{ fetchusername($rowbill->creator) }}</td>
                       <td><b>{{ fetchbranchname($rowbill->branch) }}</b></td>
                       <td>
                       <button type="button" id="{{ $rowbill->id }}"  class="btn btn-primary btnviewpurchasereportbybranchdetail" style="width:100%" {{ $disabled }}><i  style="color:#ffffff" class="fas fa-eye"></i></button>
                       </td>
                </tr>
                @endforeach
            </tbody>

            <tfoot>
                    <tr>
                    <th colspan="4"></th>
                    @if ($showgrams)
                    <th>{{ number_format($totalmetalpurchase, $weight_accuracy) }} <b>g</b></th>
                    @endif
                    <th>{{ number_format($totalcurrencypurchase, $amount_accuracy) }} <b>{{ fetchcurrencyabb($rowparty->currency ?? null) }}</b></th>
                    <th>{{ number_format($totalcurrencypurchaseprimary, $amount_accuracy) }} <b>{{ fetchcurrencyabb(1) }}</b></th>
                    <th>{{ number_format($totaltotalpurchase, $amount_accuracy) }} <b>{{ fetchcurrencyabb($rowparty->currency ?? null) }}</b></th>
                    <th>{{ number_format($totaltotalpurchaseprimary, $amount_accuracy) }} <b>{{ fetchcurrencyabb(1) }}</b></th>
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


  $('.btnviewpurchasereportbybranchdetail').on('click', function() {

      location.href="{{ url('/viewbill') }}?id="+$(this).attr("id");

  });


    var table = $('#table').DataTable( {
        "scrollX": true,
        dom: 'Bfrtip',
        paging : false,
        buttons: [
    { extend: 'copy', className: 'btn btn-primary glyphicon glyphicon-duplicate', exportOptions: {columns: {!! json_encode(\App\Services\TradeReportMetal::exportColumns([0,1,2,3,4,5,6,7,8,9], [4], $showgrams)) !!}}, title : @json(fetchpartyname($rowparty->id ?? null)), footer : true  },
    { extend: 'csv', className: 'btn btn-primary glyphicon glyphicon-save-file', exportOptions: {columns: {!! json_encode(\App\Services\TradeReportMetal::exportColumns([0,1,2,3,4,5,6,7,8,9], [4], $showgrams)) !!}}, title : @json(fetchpartyname($rowparty->id ?? null)), footer : true   },
    { extend: 'excel', className: 'btn btn-primary glyphicon glyphicon-list-alt', exportOptions: {columns: {!! json_encode(\App\Services\TradeReportMetal::exportColumns([0,1,2,3,4,5,6,7,8,9], [4], $showgrams)) !!}}, title : @json(fetchpartyname($rowparty->id ?? null)), footer : true  },
    { extend: 'pdf', className: 'btn btn-primary glyphicon glyphicon-file', exportOptions: {columns: {!! json_encode(\App\Services\TradeReportMetal::exportColumns([0,1,2,3,4,5,6,7,8,9], [4], $showgrams)) !!}}, title : @json(fetchpartyname($rowparty->id ?? null)), footer : true   },
    { extend: 'print', className: 'btn btn-primary glyphicon glyphicon-print', exportOptions: {columns: {!! json_encode(\App\Services\TradeReportMetal::exportColumns([0,1,2,3,4,5,6,7,8,9], [4], $showgrams)) !!}}, title : @json(fetchpartyname($rowparty->id ?? null)), footer : true   }
]
    });

    $('#fromdate,#todate').datepicker({
       todayBtn: "linked",
       autoclose: true,
       todayHighlight: true,
       format: 'dd/mm/yyyy',

   })

   $("#filterbydate").on("click", function () {

    window.location = window.location.pathname+"?id={{ request('id') }}"+"&fromdate="+$('#fromdate').val()+"&todate="+$('#todate').val()+@json($metalquery);

   });




});
</script>
@endpush
