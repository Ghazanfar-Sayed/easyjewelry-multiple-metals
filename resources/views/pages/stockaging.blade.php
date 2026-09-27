{{-- Port of stockaging.php --}}
@extends('layouts.app')

@section('content')
  <!-- Content Wrapper. Contains page content -->
  <div class="content-wrapper">
    <!-- Content Header (Page header) -->
    <section class="content-header">
      <div class="container-fluid">
        <div class="row mb-2">
          <div class="col-sm-6">
            <h1>Report</h1>
          </div>
        </div>
      </div><!-- /.container-fluid -->
    </section>

    <!-- Main content -->
    <section class="content">

      <!-- Default box -->
      <div class="card">
        <div class="card-header">
          <h3 class="card-title">Stock Aging</h3>

        </div>
        <div class="card-body">



        <table class="table table-bordered" id="table" width="100%" >

            <thead>
                <tr>
                 <th>Barcode</th>
                    <th>Item Code</th>
                    <th>G.Weight</th>
                    <th>P.Weight</th>
                    <th>Age</th>

                </tr>
            </thead>

            <tbody>
                @foreach ($rows as $row)
                @php($rowitem = $row['item'])
                        <tr>
                        <td><b>{{ $rowitem->barcode }}</b></td>
                        <td><b>{{ $row['item_code'] }}</b></td>
                        <td data-sort="{{ $rowitem->gweight }}">{{ number_format((float) $rowitem->gweight, $weight_accuracy) }} <b>g</b></td>
                        <td data-sort="{{ $rowitem->pweight }}">{{ number_format((float) $rowitem->pweight, $weight_accuracy) }} <b>g</b></td>
                        <td data-sort="{{ $row['abs_diff'] }}">{{ $row['abs_diff'] }} <b>Day(s)</b></td>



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
        paging : false,
        "order": [4,'desc'],

        buttons: [
    { extend: 'copy', className: 'btn btn-primary glyphicon glyphicon-duplicate', exportOptions: {columns: [0,1,2,3,4]}, title : 'Stock Aging', footer : true  },
    { extend: 'csv', className: 'btn btn-primary glyphicon glyphicon-save-file', exportOptions: {columns: [0,1,2,3,4]}, title : 'Stock Aging', footer : true   },
    { extend: 'excel', className: 'btn btn-primary glyphicon glyphicon-list-alt', exportOptions: {columns: [0,1,2,3,4]}, title : 'Stock Aging', footer : true  },
    { extend: 'pdf', className: 'btn btn-primary glyphicon glyphicon-file', exportOptions: {columns: [0,1,2,3,4]}, title : 'Stock Aging', footer : true   },
    { extend: 'print', className: 'btn btn-primary glyphicon glyphicon-print', exportOptions: {columns: [0,1,2,3,4]}, title : 'Stock Aging', footer : true   }
]
    });





});
</script>
@endpush
