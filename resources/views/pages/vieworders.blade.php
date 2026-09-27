{{-- Port of vieworders.php --}}
@extends('layouts.app')

@section('content')
<script>
    function modalshow(id){

    $('#attachmentmodal').modal('show');
    $('#attachmentitemid').val(id);
    $('#attachmenttype').val(1);
    pid = id

        $.ajax({

            url:'{{ url('/ajax/ajaxgetattachmentpath') }}',
            type:'post',
            data:{id:pid,type:1},
            success:function(data){
                $('.filepaths').html(data);
            }

            });

  }
</script>

  <!-- Content Wrapper. Contains page content -->
  <div class="content-wrapper">
    <!-- Content Header (Page header) -->
    <section class="content-header">
      <div class="container-fluid">
        <div class="row mb-2">
          <div class="col-sm-6">
            <h1>Orders</h1>
          </div>
        </div>
      </div><!-- /.container-fluid -->
    </section>

    <!-- Main content -->
    <section class="content">

      <!-- Default box -->
      <div class="card">
        <div class="card-header">
          <h3 class="card-title">View Orders</h3>
          <a type="button" class="btn btn-warning btn-flat" style="float:right" href="{{ url('/enterorder'.$branchgetid) }}">Enter Order</a>
        </div>
        <div class="card-body">

        <table class="table table-bordered" id="table" width="100%" >

            <thead>
                <tr>

                    <th>Date</th>
                    <th>Order ID</th>
                    <th>Party</th>
                    <th>Details</th>
                    <th>Creator</th>
                    <th>Branch</th>
                    <th>Status</th>
                    <th>Attachment(s)</th>
                    <th>Edit</th>
                    <th>Delete</th>
                </tr>
            </thead>

            <tbody>

            @foreach ($rows as $row)
                @php($roworder = $row['order'])
                <tr>

                    <td data-sort="{{ strtotime((string) $roworder->date) }}"><font color="red"><b>{{ date('d/M/Y', strtotime((string) $roworder->date)) }}<b></font></td>
                    <td><b>{{ $roworder->id }}</b></td>
                    <td>{{ fetchpartyname($roworder->party) }}</td>
                    <td>{!! $roworder->details !!}</td>
                    <td>{{ fetchusername($roworder->creator) }}</td>
                    <td><b>{{ fetchbranchname($roworder->branch) }}</b></td>
                    <td>
                          <select class="form-control orderstatus"  id="{{ $roworder->id }}" required>
                            <option value="" disabled selected>Select Status</option>
                            <option value="0" >Received</option>
                            <option value="1" >Require Further Details</option>
                            <option value="2" >In Process</option>
                            <option value="3" >Shipped</option>
                            <option value="4" >Ready</option>
                          </select>
                    </td>
                    <td>
                    <button type="button" class="btn btn-{{ $row['attachmentbtncolor'] }}" onclick="modalshow({{ $roworder->id }});"><i class="fas fa-paperclip"></i>  {{ $row['attachmentcount'] }}</button>
                    </td>
                    <td>
                    <a type="button" href="{{ url('/editorder?id='.$roworder->id) }}"   class="btn btn-warning btneditvieworder" style="width:100%" ><i  style="color:#ffffff" class="fas fa-edit"></i></a>
                    </td>
                    <td>
                    <button type="button" id="{{ $roworder->id }}"  class="btn btn-danger btndeletevieworder" style="width:100%" ><i  style="color:#ffffff" class="far fa-window-close"></i></button>
                    </td>
                </tr>

                <script>
                $(".orderstatus#{{ $roworder->id }}").val({{ (int) $roworder->status }});
                </script>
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
    { extend: 'copy', className: 'btn btn-primary glyphicon glyphicon-duplicate', exportOptions: {columns: [0,1,2,3,4,5]}, title: 'Orders'  },
    { extend: 'csv', className: 'btn btn-primary glyphicon glyphicon-save-file', exportOptions: {columns: [0,1,2,3,4,5]},title: 'Orders'  },
    { extend: 'excel', className: 'btn btn-primary glyphicon glyphicon-list-alt', exportOptions: {columns: [0,1,2,3,4,5]}, title: 'Orders' },
    { extend: 'pdf', className: 'btn btn-primary glyphicon glyphicon-file', exportOptions: {columns: [0,1,2,3,4,5]}, title: 'Orders'  },
    { extend: 'print', className: 'btn btn-primary glyphicon glyphicon-print', exportOptions: {columns: [0,1,2,3,4,5]}, title: 'Orders'  }
]
    });

    $('#table').on('click','.btndeletevieworder', function() {

        var ptype = 23;
        var ptdh = $(this);
        var pid = $(this).attr("id");

                    swal({
                title: "Are you sure?",
                text: "Once deleted, you will not be able to recover the order !",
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


$('#table').on('change keyup','.orderstatus', function() {

          $.ajax({
          url:"{{ url('/ajax/ajaxsetorderstatus') }}",
          method:"POST",
          data:{
              status:$(this).val(), id:$(this).attr("id")
          }
        });
      });





});
</script>
@endpush
