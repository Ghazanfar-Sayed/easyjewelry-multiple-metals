{{-- Port of salesreportbyparty.php --}}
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
          <h3 class="card-title">{{ $metalTabs->title('Sales Report By Party') }}</h3>

        </div>
        <div class="card-body">

        @include('partials.trade-metal-tabs')

        <div class="daterangefilter">

          <div class="row">

          <div class="col-md-4">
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

          <div class="col-md-4">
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
          <div class="col-md-2">
                <div class="input-group">
                  <select  class="form-control type" name="type" id="type"  autocomplete="off" required>
                      <option value="">Select Type</option>
                      @include('partials.party-type-options', ['selected' => null])



                  </select>
                  <div class="input-group-append">
                    <span class="input-group-text"><i class="fas fa-building" style="color:black"></i></span>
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
                    <th>ID</th>
                    <th>Party Name</th>
                    @if ($showgrams)
                    <th>G.Weight Amount</th>
                    @endif
                    @if ($showgrams)
                    <th>P.Weight Amount</th>
                    @endif
                    <th>Currency Amout</th>
                    <th>View</th>
                </tr>
            </thead>

            <tbody>
                @foreach ($rows as $row)
                @php($rowparty = $row['rowparty'])
                <tr>
                        <td><b>{{ $rowparty->id }}</b></td>
                        <td><b>{{ fetchbranchname($rowparty->branch) }}</b> : {{ $rowparty->party_name.' '.$rowparty->contact_number }} ({{ fetchcurrencyabb($rowparty->currency) }}) </td>
                        @if ($showgrams)
                        <td>{{ number_format($row['gweight'], $weight_accuracy) }} <b>g</b></td>
                        @endif
                        @if ($showgrams)
                        <td>{{ number_format($row['pweight'], $weight_accuracy) }} <b>g</b></td>
                        @endif
                        <td>{{ number_format($row['currencysalesprimary'], $amount_accuracy) }} <b>{{ fetchcurrencyabb(1) }}</b></td>
                        <td align="center"><a type="button" class="btn btn-primary" href="{{ url('/salesreportbypartydetail?id='.$rowparty->id.$metalquery) }}"><i class="fas fa-eye"></i></a></td>
                      </tr>
                @endforeach
            </tbody>

            <tfoot>
                    <tr>
                    <th colspan="2"></th>
                    @if ($showgrams)
                    <th>{{ number_format($totalgweight, $weight_accuracy) }} <b>g</b></th>
                    @endif
                    @if ($showgrams)
                    <th>{{ number_format($totalpweight, $weight_accuracy) }} <b>g</b></th>
                    @endif
                    <th>{{ number_format($totalcurrencysales, $amount_accuracy) }} <b>{{ fetchcurrencyabb(1) }}</b></th>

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

  $("#type").val({{ $type }})


    var table = $('#table').DataTable( {
        "scrollX": true,
        dom: 'Bfrtip',
        paging : false,
        buttons: [
    { extend: 'copy', className: 'btn btn-primary glyphicon glyphicon-duplicate', exportOptions: {columns: {!! json_encode(\App\Services\TradeReportMetal::exportColumns([0,1,2,3,4], [2,3], $showgrams)) !!}}, title : @json($metalTabs->title('Sales Report By Party')), footer : true  },
    { extend: 'csv', className: 'btn btn-primary glyphicon glyphicon-save-file', exportOptions: {columns: {!! json_encode(\App\Services\TradeReportMetal::exportColumns([0,1,2,3,4], [2,3], $showgrams)) !!}}, title : @json($metalTabs->title('Sales Report By Party')), footer : true   },
    { extend: 'excel', className: 'btn btn-primary glyphicon glyphicon-list-alt', exportOptions: {columns: {!! json_encode(\App\Services\TradeReportMetal::exportColumns([0,1,2,3,4], [2,3], $showgrams)) !!}}, title : @json($metalTabs->title('Sales Report By Party')), footer : true  },
    { extend: 'pdf', className: 'btn btn-primary glyphicon glyphicon-file', exportOptions: {columns: {!! json_encode(\App\Services\TradeReportMetal::exportColumns([0,1,2,3,4], [2,3], $showgrams)) !!}}, title : @json($metalTabs->title('Sales Report By Party')), footer : true   },
    { extend: 'print', className: 'btn btn-primary glyphicon glyphicon-print', exportOptions: {columns: {!! json_encode(\App\Services\TradeReportMetal::exportColumns([0,1,2,3,4], [2,3], $showgrams)) !!}}, title : @json($metalTabs->title('Sales Report By Party')), footer : true   }
]
    });

    $('#fromdate,#todate').datepicker({
       todayBtn: "linked",
       autoclose: true,
       todayHighlight: true,
       format: 'dd/mm/yyyy',

   })

   $("#filterbydate").on("click", function () {

    window.location = window.location.pathname+"?fromdate="+$('#fromdate').val()+"&todate="+$('#todate').val()+"&type="+$('#type').val()+@json($metalquery);

   });





});
</script>
@endpush
