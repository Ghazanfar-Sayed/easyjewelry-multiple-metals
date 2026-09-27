{{-- Port of closedpositions.php --}}
@extends('layouts.app')

@section('content')
  <!-- Content Wrapper. Contains page content -->
  <div class="content-wrapper">
    <!-- Content Header (Page header) -->
    <section class="content-header">
      <div class="container-fluid">
        <div class="row mb-2">
          <div class="col-sm-6">
            <h1>Trading</h1>
          </div>
        </div>
      </div><!-- /.container-fluid -->
    </section>

    <!-- Main content -->
    <section class="content">

      <!-- Default box -->
      <div class="card">
        <div class="card-header">
          <h3 class="card-title">Closed Positions</h3>
          <button type="button" class="btn btn-warning btn-flat" style="float:right" data-toggle="modal" data-target="#openpositionmodal">Open Position</button>
        </div>
        <div class="card-body">

        <table class="table table-bordered" id="table" width="100%" >

            <thead>
                <tr>
                 <th>Position #</th>
                    <th>Date</th>
                    <th>Type</th>
                    <th>Party</th>
                    <th>Reference</th>
                    <th>Opening Rate</th>
                    <th>Closing Date</th>
                    <th>Closing Rate</th>
                    <th>Closing Quantity</th>
                    <th>PnL</th>
                    <th>Delete</th>
                </tr>
            </thead>

            <tbody>

            @foreach ($rows as $row)
                @php($rowposition = $row['closed'])
                @php($rowmainposition = $row['main'])
                <tr>
                   <td><b>{{ $rowmainposition->id }}<b></td>
                    <td data-sort="{{ strtotime((string) $rowmainposition->date) }}"><font color="red"><b>{{ date('d/M/Y', strtotime((string) $rowmainposition->date)) }}<b></font></td>
                    <td><b>{!! $row['type'] !!}<b></td>
                    <td>{{ fetchpartyname($rowmainposition->party) }}</td>
                    <td>{{ $rowmainposition->reference }}</td>
                    <td>{{ number_format((float) $rowmainposition->metalozrate, $amount_accuracy) }} <b>USD</b></td>

                    <td data-sort="{{ strtotime((string) $rowposition->date) }}"><font color="red"><b>{{ date('d/M/Y', strtotime((string) $rowposition->date)) }}<b></font></td>

                    <td>{{ number_format((float) $rowposition->metalozrate, $amount_accuracy) }} <b>USD</b></td>

                    <td>{{ number_format((float) $rowposition->quantity, $exchange_rate_accuracy) }} <b>Ounce(s)</b></td>

                    <td><b>{!! $row['pnl'] !!}</b></td>


                    <td>
                    <button type="button" id="{{ $rowposition->id }}"   class="btn btn-danger btndeleteclosedpositions" style="width:100%" ><i  style="color:#ffffff" class="far fa-window-close"></i></button>
                    </td>

                </tr>
            @endforeach

            </tbody>

            <tfoot>

                    <tr>
                    <th colspan="8"></th>


                    <th>{{ number_format($totalpnl, $amount_accuracy) }} <b>{{ fetchcurrencyabb(1) }}</b></th>
                                        <th ></th>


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
        "order": [0,'desc'],
        "paging":false,
        dom: 'Bfrtip',
        rowGroup: {
        dataSrc:[0]
    },
        buttons: [
    { extend: 'copy', className: 'btn btn-primary glyphicon glyphicon-duplicate', exportOptions: {columns: [0,1,2,3,4,5,6,7,8,9]}, title : 'Closed Positions' },
    { extend: 'csv', className: 'btn btn-primary glyphicon glyphicon-save-file', exportOptions: {columns: [0,1,2,3,4,5,6,7,8,9]},title : 'Closed Positions' },
    { extend: 'excel', className: 'btn btn-primary glyphicon glyphicon-list-alt', exportOptions: {columns: [0,1,2,3,4,5,6,7,8,9]}, title : 'Closed Positions'},
    { extend: 'pdf', className: 'btn btn-primary glyphicon glyphicon-file', exportOptions: {columns: [0,1,2,3,4,5,6,7,8,9]}, title : 'Closed Positions' },
    { extend: 'print', className: 'btn btn-primary glyphicon glyphicon-print', exportOptions: {columns: [0,1,2,3,4,5,6,7,8,9]}, title : 'Closed Positions' }
]
    });


    table.column(0).visible(false)


    $('#table').on('click','.btndeleteclosedpositions', function() {

                    var ptype = 33;
                    var ptdh = $(this);
                    var pid = $(this).attr("id");

                                swal({
                            title: "Are you sure?",
                            text: "Once deleted, you will not be able to recover the position !",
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


});
</script>
@endpush
