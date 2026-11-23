{{-- Port of viewusers.php --}}
@extends('layouts.app')

@section('content')
  <!-- Content Wrapper. Contains page content -->
  <div class="content-wrapper">
    <!-- Content Header (Page header) -->
    <section class="content-header">
      <div class="container-fluid">
        <div class="row mb-2">
          <div class="col-sm-6">
            <h1>Users</h1>
          </div>
        </div>
      </div><!-- /.container-fluid -->
    </section>

    <!-- Main content -->
    <section class="content">

      <!-- Default box -->
      <div class="card">
        <div class="card-header">
          <h3 class="card-title">View Users</h3>
          <button type="button" class="btn btn-warning btn-flat" style="float:right" data-toggle="modal" data-target="#addusermodal" data-backdrop="static" data-keyboard="false" >Add User</button>
        </div>
        <div class="card-body">

        <table class="table table-bordered" id="table" width="100%" >

            <thead>
                <tr>

                    <th>ID</th>
                    <th>Name</th>
                    <th>Email</th>
                    <th>Role</th>
                    <th>Branch</th>
                    <th>Status</th>
                    <th>Password</th>
                    <th>Edit</th>
                    <th>Delete</th>
                </tr>
            </thead>

            <tbody>

            @foreach ($rows as $row)
                @php($rowlistuser = $row['user'])
                <tr>

                    <td><b>{{ $rowlistuser->userid }}<b></td>
                    <td>{{ $rowlistuser->username }}</td>
                    <td>{{ $rowlistuser->useremail }}</td>
                    <td><b>{{ fetchrolename($rowlistuser->role) }}<b></td>
                    <td><b>{{ $row['branch'] }}<b></td>
                    <td>{!! $row['status'] !!}@if ($row['twofactor'])> <span class="badge badge-success" title="Two-factor authentication on">2FA</span>@endif</td>
                    <td><button class="btn btn-info btngeneratepassowrd"  id="{{ $rowlistuser->userid }}"  type="button" style="width:100%" data-toggle="modal" data-target="#generatepasswordmodal" data-backdrop="static" data-keyboard="false"  {{ $row['sameuserdisabled'] }} {{ $row['deleteddisabled'] }} {{ $row['admindisabled'] }}>Generate Password</button></td>
                    <td>
                    <button type="button" id="{{ $rowlistuser->userid }}"   class="btn btn-warning btneditviewuser" style="width:100%" {{ $row['deleteddisabled'] }} {{ $row['admindisabled'] }}><i  style="color:#ffffff" class="fas fa-edit"></i></button>
                    </td>
                    <td>
                    <button type="button" id="{{ $rowlistuser->userid }}"  title="Delete" class="btn btn-danger btndeleteviewuser" style="width:100%" {{ $row['sameuserdisabled'] }} {{ $row['deleteddisabled'] }} {{ $row['admindisabled'] }}><i  style="color:#ffffff" class="far fa-window-close"></i></button>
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
        "paging": false,
        dom: 'Bfrtip',
        buttons: [
    { extend: 'copy', className: 'btn btn-primary glyphicon glyphicon-duplicate', exportOptions: {columns: [0,1,2,3,4,5]}, title: 'Users' },
    { extend: 'csv', className: 'btn btn-primary glyphicon glyphicon-save-file', exportOptions: {columns: [0,1,2,3,4,5]}, title: 'Users'  },
    { extend: 'excel', className: 'btn btn-primary glyphicon glyphicon-list-alt', exportOptions: {columns: [0,1,2,3,4,5]}, title: 'Users' },
    { extend: 'pdf', className: 'btn btn-primary glyphicon glyphicon-file', exportOptions: {columns: [0,1,2,3,4,5]}, title: 'Users' },
    { extend: 'print', className: 'btn btn-primary glyphicon glyphicon-print', exportOptions: {columns: [0,1,2,3,4,5]}, title: 'Users' }
]
    });

    $('#table').on('click','.btngeneratepassowrd', function() {

        $('#useridforpassword').val($(this).attr("id"));
    });

    $('#table').on('click','.btneditviewuser', function() {

                var ptype = 1;
                var pid = $(this).attr("id");


                $.ajax({

                          url:"{{ url('/ajax/ajaxedit') }}",
                          method:"get",
                          data:{id:pid,type:ptype},
                          success:function(data){
                            $('#edituserid').val(data['userid']);
                            $('#usernameedituser').val(data['username']);
                            $('#useremailedituser').val(data['useremail']);
                            $('#branchedituser').val(data['branch']);
                            $('#roleedituser').val(data['role']);

                          }

                    })

                    $('#editusermodal').modal({
                backdrop: 'static',
                keyboard: false
            });

    });

    $('#table').on('click','.btndeleteviewuser', function() {

                    var ptype = 1;
                    var ptdh = $(this);
                    var pid = $(this).attr("id");

                                swal({
                            title: "Are you sure?",
                            text: "Once deleted, you will not be able to recover the user !",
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
