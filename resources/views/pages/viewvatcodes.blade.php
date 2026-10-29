{{-- VAT codes (new page, same layout as viewitemcategories; App\Models\VatCode) --}}
@extends('layouts.app')

@section('content')
  <!-- Content Wrapper. Contains page content -->
  <div class="content-wrapper">
    <!-- Content Header (Page header) -->
    <section class="content-header">
      <div class="container-fluid">
        <div class="row mb-2">
          <div class="col-sm-6">
            <h1>VAT Codes</h1>
          </div>
        </div>
      </div><!-- /.container-fluid -->
    </section>

    <!-- Main content -->
    <section class="content">

      <!-- Default box -->
      <div class="card">
        <div class="card-header">
          <h3 class="card-title">View VAT Codes</h3>
          @if (\App\Support\LegacyAccess::can('vat_code.create'))
          <button type="button" class="btn btn-warning btn-flat" style="float:right" data-toggle="modal" data-target="#addvatcodemodal" data-backdrop="static" data-keyboard="false">Add VAT Code</button>
          @endif
        </div>
        <div class="card-body">

        <p class="text-muted small">The VAT code of an item sets whether it is taxable: a code with a rate above 0 is taxable, one at 0 is not.</p>

        <table class="table table-bordered" id="table" width="100%" >

            <thead>
                <tr>
                    <th width="5%">ID</th>
                    <th>Code</th>
                    <th>Name</th>
                    <th>Rate</th>
                    <th>Taxable</th>
                    <th>Items</th>
                    <th width="5%">Edit</th>
                    <th width="5%">Delete</th>
                </tr>
            </thead>

            <tbody>
            @foreach ($rows as $row)
                <tr>
                    <td><b>{{ $row->id }}</b></td>
                    <td><b>{{ $row->code }}</b></td>
                    <td>{{ $row->name }}</td>
                    <td data-sort="{{ $row->rate }}">{{ rtrim(rtrim(number_format((float) $row->rate, 2, '.', ''), '0'), '.') }}%</td>
                    <td>{{ \App\Models\VatCode::taxableOf($row->rate) === 1 ? 'Taxable' : 'Non-Taxable' }}</td>
                    <td>{{ $row->items }}</td>
                    <td>
                    <button type="button" id="{{ $row->id }}" class="btn btn-warning btneditviewvatcode" style="width:100%"><i style="color:#ffffff" class="fas fa-edit"></i></button>
                    </td>
                    <td>
                    <button type="button" id="{{ $row->id }}" class="btn btn-danger btndeleteviewvatcode" style="width:100%" {{ $row->items > 0 ? 'disabled' : '' }} @if ($row->items > 0) title="VAT code is used by items and cannot be deleted" @endif><i style="color:#ffffff" class="far fa-window-close"></i></button>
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
        buttons: ['copy', 'csv', 'excel', 'pdf', 'print'].map(function (extend) {
            return { extend: extend, className: 'btn btn-primary', exportOptions: {columns: [0,1,2,3,4,5]}, title: 'VAT Codes' };
        })
    });

    $('#table').on('click','.btneditviewvatcode', function() {

        var ptype = 43;
        var pid = $(this).attr("id");

        $.ajax({
                url:"{{ url('/ajax/ajaxedit') }}",
                method:"get",
                data:{id:pid,type:ptype},
                success:function(data){
                    $('#editvatcodeid').val(data['id']);
                    $('#codeeditvatcode').val(data['code']);
                    $('#nameeditvatcode').val(data['name']);
                    $('#rateeditvatcode').val(data['rate']);
                }
            })

        $('#editvatcodemodal').modal({
            backdrop: 'static',
            keyboard: false
        });
    });

    $('#table').on('click','.btndeleteviewvatcode', function() {

        var ptype = 43;
        var pid = $(this).attr("id");

        swal({
            title: "Are you sure?",
            text: "Once deleted, you will not be able to recover the VAT code !",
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
