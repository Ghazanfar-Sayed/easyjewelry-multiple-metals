{{-- Metal types (new page, same layout as viewitemcategories) --}}
@extends('layouts.app')

@section('content')
  <!-- Content Wrapper. Contains page content -->
  <div class="content-wrapper">
    <!-- Content Header (Page header) -->
    <section class="content-header">
      <div class="container-fluid">
        <div class="row mb-2">
          <div class="col-sm-6">
            <h1>Metal Types</h1>
          </div>
        </div>
      </div><!-- /.container-fluid -->
    </section>

    <!-- Main content -->
    <section class="content">

      <!-- Default box -->
      <div class="card">
        <div class="card-header">
          <h3 class="card-title">View Metal Types</h3>
          <button type="button" class="btn btn-warning btn-flat" style="float:right" data-toggle="modal" data-target="#addmetaltypemodal" data-backdrop="static" data-keyboard="false">Add Metal Type</button>
        </div>
        <div class="card-body">

        <p class="text-muted">Every item has one metal type and every branch trades one or more; a branch's documents only offer the items of its metals. Gold is priced by the karat rates, every other metal by its rate per pure gram.</p>

        <table class="table table-bordered" id="table" width="100%" >

            <thead>
                <tr>
                    <th width="5%">ID</th>
                    <th>Name</th>
                    <th>Rate (AED / pure g)</th>
                    <th>Items</th>
                    <th>Branches</th>
                    <th width="5%">Edit</th>
                    <th width="5%">Delete</th>
                </tr>
            </thead>

            <tbody>
            @foreach ($rows as $row)
                <tr>
                    <td><b>{{ $row->id }}</b></td>
                    <td>{{ $row->name }}</td>
                    <td>{{ $row->gold ? 'Karat rates' : number_format($row->rate, 2) }}</td>
                    <td>{{ $row->items }}</td>
                    <td>{{ $row->branches }}</td>
                    <td>
                    <button type="button" id="{{ $row->id }}" class="btn btn-warning btneditviewmetaltype" style="width:100%"><i style="color:#ffffff" class="fas fa-edit"></i></button>
                    </td>
                    <td>
                    <button type="button" id="{{ $row->id }}" class="btn btn-danger btndeleteviewmetaltype" style="width:100%" {{ $row->inuse ? 'disabled' : '' }} @if ($row->inuse) title="{{ $row->gold ? 'Gold is always kept' : 'Metal type is in use and cannot be deleted' }}" @endif><i style="color:#ffffff" class="far fa-window-close"></i></button>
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
        ordering: false,
        buttons: [
    { extend: 'copy', className: 'btn btn-primary glyphicon glyphicon-duplicate', exportOptions: {columns: [0,1,2,3,4]}, title: 'Metal Types' },
    { extend: 'csv', className: 'btn btn-primary glyphicon glyphicon-save-file', exportOptions: {columns: [0,1,2,3,4]}, title: 'Metal Types' },
    { extend: 'excel', className: 'btn btn-primary glyphicon glyphicon-list-alt', exportOptions: {columns: [0,1,2,3,4]}, title: 'Metal Types' },
    { extend: 'pdf', className: 'btn btn-primary glyphicon glyphicon-file', exportOptions: {columns: [0,1,2,3,4]}, title: 'Metal Types' },
    { extend: 'print', className: 'btn btn-primary glyphicon glyphicon-print', exportOptions: {columns: [0,1,2,3,4]}, title: 'Metal Types' }
]
    });

    $('#table').on('click','.btneditviewmetaltype', function() {

        var ptype = 43;
        var pid = $(this).attr("id");

        $.ajax({
                url:"{{ url('/ajax/ajaxedit') }}",
                method:"get",
                data:{id:pid,type:ptype},
                success:function(data){
                    var gold = Number(data['id']) === {{ \App\Support\Metal::GOLD }};
                    $('#editmetaltypeid').val(data['id']);
                    $('#nameeditmetaltype').val(data['name']);
                    $('#rateeditmetaltype').val(gold ? '' : data['rate']);
                    $('#rateeditmetaltypebox').toggle(! gold);
                    $('#goldeditmetaltypebox').toggle(gold);
                }
            })

        $('#editmetaltypemodal').modal({
            backdrop: 'static',
            keyboard: false
        });
    });

    $('#table').on('click','.btndeleteviewmetaltype', function() {

        var ptype = 43;
        var pid = $(this).attr("id");

        swal({
            title: "Are you sure?",
            text: "Once deleted, you will not be able to recover the metal type !",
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
