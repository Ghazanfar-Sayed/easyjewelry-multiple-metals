{{-- Port of viewchecksbylocation.php --}}
@extends('layouts.app')

@section('content')
  <!-- Content Wrapper. Contains page content -->
  <div class="content-wrapper">
    <!-- Content Header (Page header) -->
    <section class="content-header">
      <div class="container-fluid">
        <div class="row mb-2">
          <div class="col-sm-6">
            <h1>Inventory Locations</h1>
          </div>
        </div>
      </div><!-- /.container-fluid -->
    </section>

    <!-- Main content -->
    <section class="content">

      <!-- Default box -->
      <div class="card">
        <div class="card-header">
          <h3 class="card-title">View Location Checks</h3>
          <h3 class="card-title" style="float:right"><b>{{ $locationcode }}</b></h3>
        </div>
        <div class="card-body">
        <form type="action" method="post"  action="" >
        @csrf


        <button type="button" class="btn btn-warning btn-flat" style="float:right" data-toggle="modal" data-target="#checklocationmodal">Check Location</button>

</br>
</br>


        <table class="table table-bordered" id="table" width="100%" >


            <thead>
                <tr>
                    <th>#</th>
                    <th>Date</th>
                    <th>Remarks</th>
                    <th>Creator</th>
                    <th>Delete</th>

                </tr>
            </thead>

            <tbody>
            @foreach ($rows as $row)
                @php($rowlastcheck = $row['check'])
                <tr>

                <td><b>{{ $rowlastcheck->id }}</b></td>
                <td data-sort="{{ $row['datesort'] }}"><font color="red"><b>{{ $row['date'] }}<b></font></td>
                <td>{{ $rowlastcheck->remarks }}</td>
                <td>{{ $row['creator'] }}</td>
                <td>
                <button type="button" id="{{ $rowlastcheck->id }}"  class="btn btn-danger btndeleteviewchecksbylocation" style="width:100%" {{ $disabled }}><i  style="color:#ffffff" class="far fa-window-close"></i></button>
                </td>

                </tr>
            @endforeach

            </tbody>

        </table>


            </form>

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
        "paging" : false,
        buttons: [
    { extend: 'copy', className: 'btn btn-primary glyphicon glyphicon-duplicate', exportOptions: {columns: [0,1,2,3]}, title : '{{ $locationcode }}'  },
    { extend: 'csv', className: 'btn btn-primary glyphicon glyphicon-save-file', exportOptions: {columns: [0,1,2,3]}, title : '{{ $locationcode }}'  },
    { extend: 'excel', className: 'btn btn-primary glyphicon glyphicon-list-alt', exportOptions: {columns: [0,1,2,3]}, title : '{{ $locationcode }}' },
    { extend: 'pdf', className: 'btn btn-primary glyphicon glyphicon-file', exportOptions: {columns: [0,1,2,3]}, title : '{{ $locationcode }}'  },
    { extend: 'print', className: 'btn btn-primary glyphicon glyphicon-print', exportOptions: {columns: [0,1,2,3]}, title : '{{ $locationcode }}'  }
]
    });


    $('#table').on('click','.btndeleteviewchecksbylocation', function() {

            var ptype = 35;
            var ptdh = $(this);
            var pid = $(this).attr("id");

                        swal({
                    title: "Are you sure?",
                    text: "Once deleted, you will not be able to recover the check !",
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
