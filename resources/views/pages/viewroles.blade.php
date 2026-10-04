{{-- Users > Roles (classic UI); the panel has the same screen at /admin/roles --}}
@extends('layouts.app')

@section('content')
  <!-- Content Wrapper. Contains page content -->
  <div class="content-wrapper">
    <!-- Content Header (Page header) -->
    <section class="content-header">
      <div class="container-fluid">
        <div class="row mb-2">
          <div class="col-sm-6">
            <h1>Roles</h1>
          </div>
        </div>
      </div><!-- /.container-fluid -->
    </section>

    <!-- Main content -->
    <section class="content">

      <!-- Default box -->
      <div class="card">
        <div class="card-header">
          <h3 class="card-title">View Roles</h3>
          <a type="button" class="btn btn-warning btn-flat" style="float:right" href="{{ url('/editrole') }}">New Role</a>
        </div>
        <div class="card-body">

        <table class="table table-bordered" id="table" width="100%" >

            <thead>
                <tr>
                    <th>ID</th>
                    <th>Role</th>
                    <th>Users</th>
                    <th>Permissions</th>
                    <th>Edit</th>
                    <th>Delete</th>
                </tr>
            </thead>

            <tbody>

            @foreach ($roles as $rowrole)
                @php($blocked = $rowrole->deleteBlockedReason())
                <tr>
                    <td><b>{{ $rowrole->id }}</b></td>
                    <td><b>{{ $rowrole->name }}</b></td>
                    <td>{{ $rowrole->users_count }}</td>
                    <td>
                        @foreach ($rowrole->summary() as $line)
                            <span class="badge {{ $rowrole->isAdmin() ? 'badge-success' : 'badge-secondary' }}" style="font-size:90%;margin:1px">{{ $line }}</span>
                        @endforeach
                    </td>
                    <td>
                    <a type="button" href="{{ url('/editrole?id='.$rowrole->id) }}" class="btn btn-warning" style="width:100%"><i  style="color:#ffffff" class="fas fa-edit"></i></a>
                    </td>
                    <td>
                    <button type="button" id="{{ $rowrole->id }}" title="{{ $blocked ?? 'Delete' }}" class="btn btn-danger btndeleteviewrole" style="width:100%" {{ $blocked ? 'disabled' : '' }}><i  style="color:#ffffff" class="far fa-window-close"></i></button>
                    </td>
                </tr>
            @endforeach

            </tbody>

        </table>

        <form method="post" action="{{ url('/viewroles') }}" id="deleteroleform">
            @csrf
            <input type="hidden" name="deleterole" id="deleterole">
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
    $('#table').DataTable( {
        "scrollX": true,
        "paging": false,
        "order": [[ 0, "asc" ]]
    });

    $('#table').on('click','.btndeleteviewrole', function() {
        var pid = $(this).attr("id");

        swal({
            title: "Are you sure?",
            text: "Once deleted, you will not be able to recover the role !",
            icon: "warning",
            buttons: true,
            dangerMode: true,
        })
        .then((willDelete) => {
            if (willDelete) {
                $('#deleterole').val(pid);
                $('#deleteroleform').submit();
            }
        });
    });
});
</script>
@endpush
