{{-- Port of viewtransfersmt.php --}}
@extends('layouts.app')

@section('content')
  <!-- Content Wrapper. Contains page content -->
  <div class="content-wrapper">
    <!-- Content Header (Page header) -->
    <section class="content-header">
      <div class="container-fluid">
        <div class="row mb-2">
          <div class="col-sm-6">
            <h1>Metal Transfers</h1>
          </div>
        </div>
      </div><!-- /.container-fluid -->
    </section>

    <!-- Main content -->
    <section class="content">

      <!-- Default box -->
      <div class="card">
        <div class="card-header">
          <h3 class="card-title">View Transfers</h3>
          <button type="button" class="btn btn-warning btn-flat" style="float:right" data-toggle="modal" data-target="#transfermetlamodal">Transfer Metal</button>
        </div>
        <div class="card-body">

        <table class="table table-bordered" id="table" width="100%" >

            <thead>
                <tr>
                  <th>Date</th>
                    <th>Transfer ID</th>
                    <th>Item Code</th>
                    <th>Description</th>
                    <th>Barcode</th>
                    <th>Quantity</th>
                    <th>G.Weight</th>
                    <th>P.Weight</th>
                    <th>From</th>
                    <th>To</th>
                    <th>Creator</th>
                    <th>Delete</th>

                </tr>
            </thead>

            <tbody>

            @foreach ($rows as $entry)
            @php($rowtransfer = $entry['row'])
                <tr>
                    <td data-sort="{{ strtotime($rowtransfer->date) }}"><font color="red"><b>{{ date('d/M/Y', strtotime($rowtransfer->date)) }}<b></font></td>
                    <td><b>{{ $rowtransfer->id }}<b></td>
                    <td><b>{{ $entry['item']->item_code ?? '' }}</b></td>
                    <td>{{ $entry['item']->description ?? '' }}</td>
                    <td>{{ $entry['barcode'] }}</td>
                    <td>{{ $rowtransfer->quantity }} <b>Pc(s)</b></td>
                    <td>{{ number_format((float) $rowtransfer->gweight, (int) $weight_accuracy) }} <b>g</b></td>
                    <td>{{ number_format((float) $rowtransfer->pweight, (int) $weight_accuracy) }} <b>g</b></td>
                    <td><b>{{ $entry['from']->name ?? '' }}</b></td>
                    <td><b>{{ $entry['to']->name ?? '' }}</b></td>
                    <td>{{ fetchusername($rowtransfer->creator) }}</td>
                    <td>
                    <button type="button" id="{{ $rowtransfer->id }}"   class="btn btn-danger btndeleteviewtransferbt" style="width:100%" {{ $entry['disabled'] }}><i  style="color:#ffffff" class="far fa-window-close"></i></button>
                    @if ($role == 1)
                    <a type="button" href="{{ url('/transfermetalaudit?transfer='.$rowtransfer->id) }}" class="btn btn-info mt-1" style="width:100%" title="Audit Log"><i style="color:#ffffff" class="fas fa-history"></i></a>
                    @endif
                    </td>

                </tr>
            @endforeach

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
    var table = $('#table').DataTable( {
        "scrollX": true,
        "order": [0,'desc'],
        dom: 'Bfrtip',
        buttons: [
    { extend: 'copy', className: 'btn btn-primary glyphicon glyphicon-duplicate', exportOptions: {columns: [0,1,2,3,4,5,6,7,8,9]}, title : 'Metal Transfers' },
    { extend: 'csv', className: 'btn btn-primary glyphicon glyphicon-save-file', exportOptions: {columns: [0,1,2,3,4,5,6,7,8,9]},title : 'Metal Transfers' },
    { extend: 'excel', className: 'btn btn-primary glyphicon glyphicon-list-alt', exportOptions: {columns: [0,1,2,3,4,5,6,7,8,9]}, title : 'Metal Transfers'},
    { extend: 'pdf', className: 'btn btn-primary glyphicon glyphicon-file', exportOptions: {columns: [0,1,2,3,4,5,6,7,8,9]}, title : 'Metal Transfers' },
    { extend: 'print', className: 'btn btn-primary glyphicon glyphicon-print', exportOptions: {columns: [0,1,2,3,4,5,6,7,8,9]}, title : 'Metal Transfers' }
]
    });


    $('#table').on('click','.btndeleteviewtransferbt', function() {

                    var ptype = 12;
                    var ptdh = $(this);
                    var pid = $(this).attr("id");

                                swal({
                            title: "Are you sure?",
                            text: "Once deleted, you will not be able to recover the transfer !",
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
