{{-- Party types (new page, same layout as viewitemcategories; App\Models\PartyType) --}}
@extends('layouts.app')

@section('content')
  <!-- Content Wrapper. Contains page content -->
  <div class="content-wrapper">
    <!-- Content Header (Page header) -->
    <section class="content-header">
      <div class="container-fluid">
        <div class="row mb-2">
          <div class="col-sm-6">
            <h1>Party Types</h1>
          </div>
        </div>
      </div><!-- /.container-fluid -->
    </section>

    <!-- Main content -->
    <section class="content">

      <!-- Default box -->
      <div class="card">
        <div class="card-header">
          <h3 class="card-title">View Party Types</h3>
          <button type="button" class="btn btn-warning btn-flat" style="float:right" data-toggle="modal" data-target="#addpartytypemodal" data-backdrop="static" data-keyboard="false">Add Party Type</button>
        </div>
        <div class="card-body">

        <table class="table table-bordered" id="table" width="100%" >

            <thead>
                <tr>
                    <th width="5%">ID</th>
                    <th>Name</th>
                    <th>Partners &amp; Equities</th>
                    <th>No TRN</th>
                    <th>Parties</th>
                    <th width="5%">Edit</th>
                    <th width="5%">Delete</th>
                </tr>
            </thead>

            <tbody>
            @foreach ($rows as $row)
                <tr>
                    <td><b>{{ $row->id }}</b></td>
                    <td>{{ $row->name }} @if ($row->builtin)<span class="badge badge-secondary">Built-in</span>@endif</td>
                    <td>{{ $row->is_partner ? 'Yes' : 'No' }}</td>
                    <td>{{ $row->no_trn ? 'Yes' : 'No' }}</td>
                    <td>{{ $row->parties }}</td>
                    <td>
                    <button type="button" id="{{ $row->id }}" class="btn btn-warning btneditviewpartytype" style="width:100%"><i style="color:#ffffff" class="fas fa-edit"></i></button>
                    </td>
                    <td>
                    @php($locked = $row->builtin || $row->inuse)
                    <button type="button" id="{{ $row->id }}" class="btn btn-danger btndeleteviewpartytype" style="width:100%" {{ $locked ? 'disabled' : '' }} @if ($locked) title="{{ $row->builtin ? 'Built-in type: it can be renamed but not deleted' : 'Party type is used by parties and cannot be deleted' }}" @endif><i style="color:#ffffff" class="far fa-window-close"></i></button>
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
    var builtin = @json(\App\Models\PartyType::BUILT_IN);

    var table = $('#table').DataTable( {
        "scrollX": true,
        dom: 'Bfrtip',
        order: [[0, 'asc']],
        buttons: [
    { extend: 'copy', className: 'btn btn-primary glyphicon glyphicon-duplicate', exportOptions: {columns: [0,1,2,3,4]}, title: 'Party Types' },
    { extend: 'csv', className: 'btn btn-primary glyphicon glyphicon-save-file', exportOptions: {columns: [0,1,2,3,4]}, title: 'Party Types' },
    { extend: 'excel', className: 'btn btn-primary glyphicon glyphicon-list-alt', exportOptions: {columns: [0,1,2,3,4]}, title: 'Party Types' },
    { extend: 'pdf', className: 'btn btn-primary glyphicon glyphicon-file', exportOptions: {columns: [0,1,2,3,4]}, title: 'Party Types' },
    { extend: 'print', className: 'btn btn-primary glyphicon glyphicon-print', exportOptions: {columns: [0,1,2,3,4]}, title: 'Party Types' }
]
    });

    $('#table').on('click','.btneditviewpartytype', function() {

        var ptype = 40;
        var pid = $(this).attr("id");

        $.ajax({
                url:"{{ url('/ajax/ajaxedit') }}",
                method:"get",
                data:{id:pid,type:ptype},
                success:function(data){
                    var isbuiltin = builtin.indexOf(parseInt(data['id'], 10)) !== -1;
                    $('#editpartytypeid').val(data['id']);
                    $('#nameeditpartytype').val(data['name']);
                    $('#ispartnereditpartytype').prop('checked', data['is_partner'] == 1).prop('disabled', isbuiltin);
                    $('#notrneditpartytype').prop('checked', data['no_trn'] == 1).prop('disabled', isbuiltin);
                    $('.builtinpartytypenote').toggle(isbuiltin);
                }
            })

        $('#editpartytypemodal').modal({
            backdrop: 'static',
            keyboard: false
        });
    });

    $('#table').on('click','.btndeleteviewpartytype', function() {

        var ptype = 40;
        var pid = $(this).attr("id");

        swal({
            title: "Are you sure?",
            text: "Once deleted, you will not be able to recover the party type !",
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
