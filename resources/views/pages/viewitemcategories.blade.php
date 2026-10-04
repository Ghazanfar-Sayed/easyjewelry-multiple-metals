{{-- Item categories (new page, same layout as viewfields.php) --}}
@extends('layouts.app')

@section('content')
  <!-- Content Wrapper. Contains page content -->
  <div class="content-wrapper">
    <!-- Content Header (Page header) -->
    <section class="content-header">
      <div class="container-fluid">
        <div class="row mb-2">
          <div class="col-sm-6">
            <h1>Item Categories</h1>
          </div>
        </div>
      </div><!-- /.container-fluid -->
    </section>

    <!-- Main content -->
    <section class="content">

      <!-- Default box -->
      <div class="card">
        <div class="card-header">
          <h3 class="card-title">View Categories</h3>
          <button type="button" class="btn btn-warning btn-flat" style="float:right" data-toggle="modal" data-target="#additemcategorymodal" data-backdrop="static" data-keyboard="false">Add Category</button>
        </div>
        <div class="card-body">

        <table class="table table-bordered" id="table" width="100%" >

            <thead>
                <tr>
                    <th width="5%">ID</th>
                    <th>Name</th>
                    <th>Items</th>
                    <th width="5%">Edit</th>
                    <th width="5%">Delete</th>
                </tr>
            </thead>

            <tbody>
            @foreach ($rows as $row)
                <tr>
                    <td><b>{{ $row->id }}</b></td>
                    <td>{{ $row->name }}</td>
                    <td>{{ $row->items }}</td>
                    <td>
                    <button type="button" id="{{ $row->id }}" class="btn btn-warning btneditviewitemcategory" style="width:100%"><i style="color:#ffffff" class="fas fa-edit"></i></button>
                    </td>
                    <td>
                    <button type="button" id="{{ $row->id }}" class="btn btn-danger btndeleteviewitemcategory" style="width:100%" {{ $row->items > 0 ? 'disabled' : '' }} @if ($row->items > 0) title="Category is used by items and cannot be deleted" @endif><i style="color:#ffffff" class="far fa-window-close"></i></button>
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
        dom: 'Bfrtip',
        order: [[1, 'asc']],
        buttons: [
    { extend: 'copy', className: 'btn btn-primary glyphicon glyphicon-duplicate', exportOptions: {columns: [0,1,2]}, title: 'Item Categories' },
    { extend: 'csv', className: 'btn btn-primary glyphicon glyphicon-save-file', exportOptions: {columns: [0,1,2]}, title: 'Item Categories' },
    { extend: 'excel', className: 'btn btn-primary glyphicon glyphicon-list-alt', exportOptions: {columns: [0,1,2]}, title: 'Item Categories' },
    { extend: 'pdf', className: 'btn btn-primary glyphicon glyphicon-file', exportOptions: {columns: [0,1,2]}, title: 'Item Categories' },
    { extend: 'print', className: 'btn btn-primary glyphicon glyphicon-print', exportOptions: {columns: [0,1,2]}, title: 'Item Categories' }
]
    });

    $('#table').on('click','.btneditviewitemcategory', function() {

        var ptype = 39;
        var pid = $(this).attr("id");

        $.ajax({
                url:"{{ url('/ajax/ajaxedit') }}",
                method:"get",
                data:{id:pid,type:ptype},
                success:function(data){
                    $('#edititemcategoryid').val(data['id']);
                    $('#nameedititemcategory').val(data['name']);
                }
            })

        $('#edititemcategorymodal').modal({
            backdrop: 'static',
            keyboard: false
        });
    });

    $('#table').on('click','.btndeleteviewitemcategory', function() {

        var ptype = 39;
        var pid = $(this).attr("id");

        swal({
            title: "Are you sure?",
            text: "Once deleted, you will not be able to recover the category !",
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
