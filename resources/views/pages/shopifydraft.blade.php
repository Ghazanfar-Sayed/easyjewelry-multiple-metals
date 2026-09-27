{{-- Port of shopifydraft.php --}}
@extends('layouts.app')

@section('content')
  <!-- Content Wrapper. Contains page content -->
  <div class="content-wrapper">
    <!-- Content Header (Page header) -->
    <section class="content-header">
      <div class="container-fluid">
        <div class="row mb-2">
          <div class="col-sm-6">
            <h1>Shopify</h1>
          </div>
        </div>
      </div><!-- /.container-fluid -->
    </section>

    <!-- Main content -->
    <section class="content">

      <!-- Default box -->
      <div class="card">
        <div class="card-header">
          <h3 class="card-title">Draft</h3>
          <div class="card-tools">
            <button type="button" class="btn btn-tool" data-card-widget="collapse" title="Collapse">
              <i class="fas fa-minus"></i>
            </button>
            <button type="button" class="btn btn-tool" data-card-widget="remove" title="Remove">
              <i class="fas fa-times"></i>
            </button>
          </div>
        </div>
        <div class="card-body">


        <table class="table table-bordered" id="table" width="100%" >

            <thead>
                <tr>
                    <th>Barcode</th>
                    <th>Item Code</th>
                    <th>Description</th>
                    <th>G.Weight Tag</th>
                    <th>Status</th>
                    <th>Complete</th>



                </tr>
            </thead>

            <tbody>

            @foreach ($rows as $row)
                <tr>
                <td><b>{{ $row['barcode'] }}<b></td>
                <td>{{ $row['item_code'] }}</td>
                <td>{{ $row['description'] }}</td>
                <td>{{ $row['gweighttag'] }} <b>g</b></td>
                <td><span class="badge badge-warning">Draft</span></td>
                <td>
                            <a  class="btn btn-success btncompleteshopifydraft" target="_blank" rel="noopener noreferrer" href="https://admin.shopify.com/store/{{ $store_id }}/products/{{ $row['product_id'] }}"   role="button" style="width:100%"><i   class="fas fa-pen"></i></a>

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
        "order": [0,'desc'],
        buttons: [
    { extend: 'copy', className: 'btn btn-primary glyphicon glyphicon-duplicate', exportOptions: {columns: [0,1,2,3,4]}, title : 'Draft Items' },
    { extend: 'csv', className: 'btn btn-primary glyphicon glyphicon-save-file', exportOptions: {columns: [0,1,2,3,4]}, title : 'Draft Items' },
    { extend: 'excel', className: 'btn btn-primary glyphicon glyphicon-list-alt', exportOptions: {columns: [0,1,2,3,4]}, title : 'Draft Items'},
    { extend: 'pdf', className: 'btn btn-primary glyphicon glyphicon-file', exportOptions: {columns: [0,1,2,3,4]}, title : 'Draft Items'},
    { extend: 'print', className: 'btn btn-primary glyphicon glyphicon-print', exportOptions: {columns: [0,1,2,3,4]}, title : 'Draft Items' }
]
    });








});
</script>
@endpush
