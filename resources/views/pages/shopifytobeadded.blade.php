{{-- Port of shopifytobeadded.php --}}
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
          <h3 class="card-title">To Be Added</h3>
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
                    <th width="7%" >Details </th>
                    <th width="7%">Add</th>


                </tr>
            </thead>

            <tbody>

            @foreach ($rows as $row)
                <tr>

                                <td><b>{{ $row['barcode'] }}<b></td>
                                <td>{{ $row['item_code'] }}</td>
                                <td>{{ $row['description'] }}</td>
                                <td>{{ $row['gweighttag'] }} <b>g</b></td>
                                {{-- <td><span class="badge badge-danger">To Be Added</span></td> --}}
                                {{-- <td><a  class="btn btn-success btnaddshopifytobeadded" id="{{ $row['barcode'] }}"   role="button" style="width:100%"><i   class="fas fa-plus"></i></a></td> --}}



                                <td><input class="categoryshopifytobeadded" id="{{ $row['category'] }}" style="display:none" /> {!! $row['status'] !!}
                                <button type="button" id="{{ $row['barcode'] }}"   class="btn btn-secondary btnviewdetailsshopifytobeadded btn-sm"  style="float:right" ><i  style="color:#ffffff" class="fas fa-pen"></i></button>
                                </td>



                                <td>
                                <a  class="btn btn-success" target="_blank" rel="noopener noreferrer" href="{{ url('/shopifyproductupload?id='.$row['barcode']) }}"   role="button" style="width:100%"><i   class="fas fa-plus"></i></a>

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
    { extend: 'copy', className: 'btn btn-primary glyphicon glyphicon-duplicate', exportOptions: {columns: [0,1,2,3,4]}, title : 'To Be Added Items' },
    { extend: 'csv', className: 'btn btn-primary glyphicon glyphicon-save-file', exportOptions: {columns: [0,1,2,3,4]}, title : 'To Be Added Items' },
    { extend: 'excel', className: 'btn btn-primary glyphicon glyphicon-list-alt', exportOptions: {columns: [0,1,2,3,4]}, title : 'To Be Added Items'},
    { extend: 'pdf', className: 'btn btn-primary glyphicon glyphicon-file', exportOptions: {columns: [0,1,2,3,4]}, title : 'To Be Added Items'},
    { extend: 'print', className: 'btn btn-primary glyphicon glyphicon-print', exportOptions: {columns: [0,1,2,3,4]}, title : 'To Be Added Items' }
]
    });

    $('#table').on('click','.btnaddshopifytobeadded', function() {

          var pid = $(this).attr("id");

          $('.skuaddtoshopify').val(pid);


              $('#addtoshopifymodal').modal({
          backdrop: 'static',
          keyboard: false
          });
      });



      $('#table').on('click','.btnviewdetailsshopifytobeadded', function() {

          var pid = $(this).attr("id");
          var pcategory = $(this).parent().find(".categoryshopifytobeadded").attr("id");

          $('.itemviewdetails').val(pid);
          $('#categoryviewdetails').val(pcategory);
          $('#categoryviewdetails').trigger('change');


              $('#viewdetailsmodal').modal({
              backdrop: 'static',
              keyboard: false
              });

              });








});
</script>
@endpush
