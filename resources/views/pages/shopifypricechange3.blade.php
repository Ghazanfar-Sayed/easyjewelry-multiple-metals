{{-- Port of shopifypricechange3.php --}}
@extends('layouts.app')

@section('content')
<form type="action" method="post"  action="{{ url('/shopifypricechange3') }}" >
@csrf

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
          <h3 class="card-title">Price Change</h3>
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

                    <th><input type="checkbox" class="form-control" id="checkAll"   checked/></th>
                    <th>Barcode</th>
                    <th>Item Code</th>
                    <th>Description</th>
                    <th>G.Weight Tag</th>



                </tr>
            </thead>

            <tbody>

            @foreach ($rows as $row)
                <tr>
                <td>{!! $row['select'] !!}</td>
                <td><b>{{ $row['sku'] }}<b></td>
                <td>{{ $row['itemcode'] }}</td>
                <td>{{ $row['description'] }}</td>
                <td>{{ $row['gweighttag'] }} <b>g</b><input name="variant[]" value="{{ $row['variant_id'] }}" style="display:none"  /> <input name="weight[]" value="{{ $row['weight'] }}" style="display:none"/> <input name="diamond[]" value="{{ $row['diamond'] }}" style="display:none"/></td>
                </tr>
            @endforeach



            </tbody>

        </table>



        <br>
        <br>

                <div class="input-group" style="width:20%;float:right">
                  <input type="text" class="form-control autonumericexchangerate" name="metalgrate" id="metalgrate" placeholder="Rate (g/AED)"   autocomplete="off"  required>

                  <div class="input-group-append">
                    <span class="input-group-text"><b>g/AED</b></span>
                  </div>

                  <button type="submit" class="btn btn-success btn-flat" id="shopfiyupdateprices" name="shopfiyupdateprices" value="shopfiyupdateprices" style="float:right;margin-left:10px">Save</button>

                </div>


        </div>
        <!-- /.card-body -->

      </div>
      <!-- /.card -->

    </section>
    <!-- /.content -->
  </div>
  <!-- /.content-wrapper -->

                  </form>
@endsection

@push('scripts')
<script>
$(document).ready (function (){
    var table = $('#table').DataTable( {
        "scrollX": true,
        "paging": false,
        dom: 'Bfrtip',
        "order": [0,'desc'],
        buttons: [
    { extend: 'copy', className: 'btn btn-primary glyphicon glyphicon-duplicate', exportOptions: {columns: [1,2,3,4]}, title : 'Price Change' },
    { extend: 'csv', className: 'btn btn-primary glyphicon glyphicon-save-file', exportOptions: {columns: [1,2,3,4]}, title : 'Price Change' },
    { extend: 'excel', className: 'btn btn-primary glyphicon glyphicon-list-alt', exportOptions: {columns: [1,2,3,4]}, title : 'Price Change'},
    { extend: 'pdf', className: 'btn btn-primary glyphicon glyphicon-file', exportOptions: {columns: [1,2,3,4]}, title : 'Price Change'},
    { extend: 'print', className: 'btn btn-primary glyphicon glyphicon-print', exportOptions: {columns: [1,2,3,4]}, title : 'Price Change' }
]
    });

        // Toggle all product radio buttons when "Select All" is clicked
        $('#checkAll').on('click', function() {
        const isChecked = $(this).is(':checked');

        // Set each product radio to match the "Select All" radio button state
        $('.eachitem').prop('checked', isChecked);
    });

    // Deselect "Select All" if any product radio is deselected
    $('.eachitem').on('click', function() {
        if (!$(this).is(':checked')) {
            $('#checkAll').prop('checked', false);
        }
    });




    var exchange_rate_accuracy = {{ $exchange_rate_accuracy }};


    const autonumericexchangerate = {
       modifyValueOnWheel: false,
      unformatOnSubmit : true,
      minimumValue: 0,
      decimalPlaces : exchange_rate_accuracy,
     };

  AutoNumeric.multiple(".autonumericexchangerate",null, autonumericexchangerate);










});
</script>
@endpush
