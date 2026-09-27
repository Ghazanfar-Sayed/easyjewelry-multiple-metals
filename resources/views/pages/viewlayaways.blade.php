{{-- Port of viewlayaways.php --}}
@extends('layouts.app')

@section('content')
  <!-- Content Wrapper. Contains page content -->
  <div class="content-wrapper">
    <!-- Content Header (Page header) -->
    <section class="content-header">
      <div class="container-fluid">
        <div class="row mb-2">
          <div class="col-sm-6">
            <h1>Metal Layaways</h1>
          </div>
        </div>
      </div><!-- /.container-fluid -->
    </section>

    <!-- Main content -->
    <section class="content">

      <!-- Default box -->
      <div class="card">
        <div class="card-header">
          <h3 class="card-title">View Layaways</h3>
          <button type="button" class="btn btn-warning btn-flat" style="float:right" data-toggle="modal" data-target="#enterlayawaymodal">Enter Layaway</button>
        </div>
        <div class="card-body">

        <table class="table table-bordered" id="table" width="100%" >

            <thead>
                <tr>
                    <th>Date</th>
                    <th>Layaway #</th>
                    <th>Party</th>
                    <th>Item</th>
                    <th>Barcode</th>
                    <th>Price</th>
                    <th>Balance</th>

                    <th>Creator</th>
                    <th>Branch</th>
                    <th>Create Invoice</th>
                    <th>Delete</th>
                </tr>
            </thead>

            <tbody>

            @foreach ($rows as $row)
                @php($rowlayaway = $row['layaway'])
                <tr>
                    <td data-sort="{{ strtotime($rowlayaway->date) }}"><font color="red"><b>{{ date('d/M/Y', strtotime($rowlayaway->date)) }}<b></font></td>
                    <td><b>{{ $rowlayaway->id }}<b></td>
                    <td>{{ fetchpartyname($rowlayaway->party) }}</td>
                    <td><b>{{ $row['item_code'] }}</b></td>
                    <td>{{ $rowlayaway->item_details_id }}</td>
                    <td>{{ number_format((float) $rowlayaway->price, $amount_accuracy) }} <b>{{ $currencyabb }}</b></td>
                    <td>{{ number_format((float) $rowlayaway->price - $row['tamount'], $amount_accuracy) }} <b>{{ $currencyabb }}</b> <a type="button" href="{{ url('/viewlayawaypayments?id='.$rowlayaway->id) }}"    class="btn btn-primary btnviewlayawaypayments" style="width:100%" ><i  style="color:#ffffff" class="fas fa-eye"></i></a></td>

                    <td>{{ fetchusername($rowlayaway->creator) }}</td>
                    <td><b>{{ fetchbranchname($rowlayaway->branch) }}</b></td>
                    <td>
                    <a type="button" href="{{ url('/createinvoice?branch='.$rowlayaway->branch.'&party='.$rowlayaway->party.'&barcode='.$rowlayaway->item_details_id) }}"   class="btn btn-success btncreateinvoiceviewlayaway" style="width:100%" {{ $row['disabledinvoice'] }}><i  style="color:#ffffff" class="fas fa-cash-register"></i></a>
                    </td>
                    <td>
                    <button type="button" id="{{ $rowlayaway->id }}"   class="btn btn-danger btndeleteviewlayaways" style="width:100%" {{ $row['disabled'] }}><i  style="color:#ffffff" class="far fa-window-close"></i></button>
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
    { extend: 'copy', className: 'btn btn-primary glyphicon glyphicon-duplicate', exportOptions: {columns: [0,1,2,3,4,5,6,7,8]}, title : 'Metal Layaways' },
    { extend: 'csv', className: 'btn btn-primary glyphicon glyphicon-save-file', exportOptions: {columns: [0,1,2,3,4,5,6,7,8]},title : 'Metal Layaways' },
    { extend: 'excel', className: 'btn btn-primary glyphicon glyphicon-list-alt', exportOptions: {columns: [0,1,2,3,4,5,6,7,8]}, title : 'Metal Layaways'},
    { extend: 'pdf', className: 'btn btn-primary glyphicon glyphicon-file', exportOptions: {columns: [0,1,2,3,4,5,6,7,8]}, title : 'Metal Layaways' },
    { extend: 'print', className: 'btn btn-primary glyphicon glyphicon-print', exportOptions: {columns: [0,1,2,3,4,5,6,7,8]}, title : 'Metal Layaways' }
]
    });


    $('#table').on('click','.btndeleteviewlayaways', function() {

                    var ptype = 28;
                    var ptdh = $(this);
                    var pid = $(this).attr("id");

                                swal({
                            title: "Are you sure?",
                            text: "Once deleted, you will not be able to recover the layaway !",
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
