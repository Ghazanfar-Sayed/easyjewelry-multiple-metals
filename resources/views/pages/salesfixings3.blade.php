{{-- Port of salesfixings3.php --}}
@extends('layouts.app')
{{-- the global view composer overwrites $branch with the session branch; restore the page's branch --}}
@php($branch = $pagebranch)

@section('content')
  <!-- Content Wrapper. Contains page content -->
  <div class="content-wrapper">
    <!-- Content Header (Page header) -->
    <section class="content-header">
      <div class="container-fluid">
        <div class="row mb-2">
          <div class="col-sm-6">
            <h1>{{ $metalTabs->title('Sales Fixing') }}</h1>
          </div>
        </div>
      </div><!-- /.container-fluid -->
    </section>

    <!-- Main content -->
    <section class="content">

      <!-- Default box -->
      <div class="card">
        <div class="card-header">
          <h3 class="card-title">View Fixings</h3>
          <!--<button type="button" class="btn btn-warning btn-flat" style="float:right" data-toggle="modal" data-target="#salesfixingmodal">Enter Fixing</button>-->
        </div>
        <div class="card-body">

        {{-- one metal at a time: Gold | Silver | … (keeps the dates) --}}
        @include('partials.metal-tabs', ['metalTabs' => $metalTabs])

        <div class="daterangefilter">

                <div class="row">

                <div class="col-md-5">
                <div class="input-group">
                    <div class="input-group-prepend">
                            <span class="input-group-text"><b>From</b></span>
                        </div>
                        <input type="text" class="form-control"  id="fromdate" value="{{ request()->query('fromdate') }}"  autocomplete="off" placeholder="dd/mm/yyyy" required>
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
                        <input type="text" class="form-control"  id="todate" value="{{ request()->query('todate') }}"  autocomplete="off" placeholder="dd/mm/yyyy" required>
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

        <table class="table table-bordered" id="table2" width="100%" >
            <tbody>
                <tr>
                    <td width="50%">
                       <b>Net Sales Unfixed ({{ fetchcurrencyabb(1) }})</b>
                    </td>
                    <td>

                    {{ number_format((float) ($rownetsales->netsales ?? 0) - (float) ($rownetpurchase->netsales ?? 0) - (float) ($rowamountfixed->amountfixed ?? 0) + (float) ($rowamountfixeds->amountfixed ?? 0), (int) $amount_accuracy) }} <b>{{ fetchcurrencyabb(1) }}</b></td>


                    </td>
                </tr>
            </tbody>
    </table>
    </br>




        <table class="table table-bordered" id="table1" width="100%" >

        <thead>
            <tr>
                <th>Net Sales ({{ fetchcurrencyabb(1) }})</th>
                <th>Net Sales (g)</th>
                <th>Net Purchase ({{ fetchcurrencyabb(1) }})</th>
                <th>Net Purchase (g)</th>
                <th>Fixing (g)</th>
                <th>PnL (g)</th>

            </tr>
        </thead>
        <tbody>
                <tr>
                    <td width="15%">{{ number_format((float) ($rownetsales->netsales ?? 0), (int) $amount_accuracy) }} <b>{{ fetchcurrencyabb(1) }}</b></td>
                    <td width="15%">{{ number_format((float) ($rownetsales->netsalesm ?? 0), (int) $weight_accuracy) }} <b>g</b></td>
                    <td width="15%">{{ number_format((float) ($rownetpurchase->netsales ?? 0), (int) $amount_accuracy) }} <b>{{ fetchcurrencyabb(1) }}</b></td>
                    <td width="15%">{{ number_format((float) ($rownetpurchase->netsalesm ?? 0), (int) $weight_accuracy) }} <b>g</b></td>

                    <td width="15%">{{ number_format((float) ($rowamountfixed->quantityrebought ?? 0) - (float) ($rowamountfixeds->quantityrebought ?? 0), (int) $weight_accuracy) }} <b>g</b></td>
                    <td width="15%">{{ number_format(((float) ($rowamountfixed->quantityrebought ?? 0) - (float) ($rowamountfixeds->quantityrebought ?? 0) + (float) ($rownetpurchase->netsalesm ?? 0)) - (float) ($rownetsales->netsalesm ?? 0), (int) $weight_accuracy) }} <b>g</b></td>

                </tr>
        </tbody>

        </table>

        </br>


        <table class="table table-bordered" id="table2" width="100%" >

        <thead>
            <tr>
                <th>Net Making Cost  ({{ fetchcurrencyabb(1) }})</th>
                <th>Net Making Sold  ({{ fetchcurrencyabb(1) }})</th>

                <th>Net Making PnL ({{ fetchcurrencyabb(1) }})</th>

            </tr>
        </thead>
        <tbody>
                <tr>
                    <td width="15%">{{ number_format((float) $totalin, (int) $amount_accuracy) }} <b>{{ fetchcurrencyabb(1) }}</b></td>
                    <td width="15%">{{ number_format((float) $totalout, (int) $amount_accuracy) }} <b>{{ fetchcurrencyabb(1) }}</b></td>
                    <td width="15%">{{ number_format((float) $totalout - (float) $totalin, (int) $amount_accuracy) }} <b>{{ fetchcurrencyabb(1) }}</b></td>

                </tr>
        </tbody>

        </table>

        </br>



        <table class="table table-bordered" id="table" width="100%"   >

            <thead>
                <tr>
                    <th>Date</th>
                    <th>Fixing #</th>
                    <th>Type</th>
                    <th>Reference</th>
                    <th>Party</th>
                    <th>Memo</th>
                    <th>P.Weight</th>
                    <th>Rate</th>
                    <th>Amount</th>
                    <th>Creator</th>
                    <th>Branch</th>

                    <!--<th>Delete</th>-->
                </tr>
            </thead>

            <tbody>

            @foreach ($rows as $r)
                @php($rowamountfixed = $r['fix'])
                <tr>
                    <td data-sort="{{ strtotime($rowamountfixed->date) }}"><font color="red"><b>{{ date("d/M/Y", strtotime($rowamountfixed->date)) }}<b></font></td>
                    <td><b>{{ $rowamountfixed->id }}<b></td>
                    <td><b>{{ $r['type'] }}<b></td>
                    <td>{{ $rowamountfixed->fixingrefnumber }}</td>
                    <td>{{ $r['partyname'] }}</td>
                    <td>{{ $rowamountfixed->memo }}</td>
                    <td>{{ number_format((float) $rowamountfixed->pweight, (int) $weight_accuracy) }} <b>g</b></td>
                    <td>{{ number_format((float) $rowamountfixed->metalozrate, (int) $amount_accuracy) }} <b>USD</b></td>
                    <td>{{ number_format((float) $rowamountfixed->amount, (int) $amount_accuracy) }} <b>{{ $r['currencyabb'] }}</b></td>
                    <td>{{ $r['creator'] }}</td>
                    <td><b>{{ $r['branchname'] }}</b></td>

                    {{-- <td>
                    <button type="button" id="{{ $rowamountfixed->id }}"   class="btn btn-danger btndeletesalesfixings" style="width:100%" ><i  style="color:#ffffff" class="far fa-window-close"></i></button>
                    </td> --}}

                </tr>
            @endforeach

            </tbody>



            <tfoot>

                    <tr>
                    <th colspan="6"></th>
                    <th>{{ number_format((float) $totalquanity, (int) $weight_accuracy) }} <b>g</b></th>
                    <th></th>
                    <th>{{ number_format((float) $totalamount, (int) $amount_accuracy) }} <b>{{ fetchcurrencyabb(1) }}</b></th>
                    <th colspan="2"></th>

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



  var branch = {{ $branch != null ? (int) $branch : 0 }};

  if(branch == 0){

    $('#togopagemodalchoosebranch').val("{{ url('/salesfixings3') }}?branch=");


        $('#choosebranchmodal').modal({
                backdrop: 'static',
                keyboard: false
            });



  }

    var table = $('#table').DataTable( {
        "scrollX": true,
        "order": [0,'desc'],
        dom: 'Bfrtip',
        buttons: [
    { extend: 'copy', className: 'btn btn-primary glyphicon glyphicon-duplicate', exportOptions: {columns: [0,1,2,3,4,5,6,7]}, title : 'Sales Fixings', footer : true  },
    { extend: 'csv', className: 'btn btn-primary glyphicon glyphicon-save-file', exportOptions: {columns: [0,1,2,3,4,5,6,7]},title : 'Sales Fixings', footer : true  },
    { extend: 'excel', className: 'btn btn-primary glyphicon glyphicon-list-alt', exportOptions: {columns: [0,1,2,3,4,5,6,7]}, title : 'Sales Fixings', footer : true },
    { extend: 'pdf', className: 'btn btn-primary glyphicon glyphicon-file', exportOptions: {columns: [0,1,2,3,4,5,6,7]}, title : 'Sales Fixings', footer : true  },
    { extend: 'print', className: 'btn btn-primary glyphicon glyphicon-print', exportOptions: {columns: [0,1,2,3,4,5,6,7]}, title : 'Sales Fixings', footer : true  }
]
    });


    $('#table').on('click','.btndeletesalesfixings', function() {

                    var ptype = 36;
                    var ptdh = $(this);
                    var pid = $(this).attr("id");

                                swal({
                            title: "Are you sure?",
                            text: "Once deleted, you will not be able to recover the fixing !",
                            icon: "warning",
                            buttons: true,
                            dangerMode: true,
                          })
                          .then((willDelete) => {
                            if (willDelete) {

                                      $.ajax({

                                url:'{{ url('/ajax/ajaxdelete') }}',
                                type:'post',
                                data:{id:pid,type:ptype},
                                success:function(data){

                                  location.reload();
                                }

                                });
                    }
                    });

});

$('#fromdate,#todate').datepicker({
       todayBtn: "linked",
       autoclose: true,
       todayHighlight: true,
       format: 'dd/mm/yyyy',

   })

   $("#filterbydate").on("click", function () {

    window.location = window.location.pathname+"?fromdate="+$('#fromdate').val()+"&todate="+$('#todate').val()+@json($metalTabs->show() ? "&metal=".$metalTabs->current : "")+"&branch="+branch;

   });


});
</script>
@endpush
