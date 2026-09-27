{{-- Port of viewnonbarcodes.php --}}
@extends('layouts.app')

@section('content')
  <!-- Content Wrapper. Contains page content -->
  <div class="content-wrapper">
    <!-- Content Header (Page header) -->
    <section class="content-header">
      <div class="container-fluid">
        <div class="row mb-2">
          <div class="col-sm-6">
            <h1>Metal Non-Barcodeables</h1>
          </div>
        </div>
      </div><!-- /.container-fluid -->
    </section>

    <!-- Main content -->
    <section class="content">

      <!-- Default box -->
      <div class="card">
        <div class="card-header">
          <h3 class="card-title">View Non-Barcodeables</h3>
          <h3 class="card-title" style="float:right">{{ $item_code }}</h3>
        </div>
        <div class="card-body">

        <table class="table table-bordered" id="table" width="100%" >
            <thead>
                <tr>
                   <th>Date</th>
                    <th>Type</th>
                    <th>ID</th>
                    <th>Item Code</th>
                    <th>Quantity</th>
                    <th>G.Weight</th>
                    <th>P.Weight</th>
                    <th>Credit</th>
                    <th>Debit</th>
                    <th>Balance</th>
                    <th>Branch</th>
                </tr>
            </thead>

            <tbody>
            @foreach ($transactions as $row)
                <tr{!! $row['row_style'] !!}>
                <td data-sort="{{ $row['timestamp'] }}"><font color="red"><b>{{ date('d/M/Y', $row['timestamp']) }}<b></font></td>
                <td><b>{{ $row['type'] }}<b></td>
                <td>{{ $row['id'] }}</td>
                <td>{{ $item_code }}</td>
                <td>{{ number_format((float) $row['quantity'], 0) }} <b>PC(s)</b></td>
                <td>{{ number_format((float) $row['gweight'], $weight_accuracy) }} <b>g</b></td>
                <td>{{ number_format((float) $row['pweight'], $weight_accuracy) }} <b>g</b></td>
                @if ($row['is_in'])
                <td style="background-color: #e3f2fd; color: #0d47a1;">{{ number_format((float) $row['gweight'], $weight_accuracy) }} <b>g</b></td>
                <td>-</td>
                @else
                <td>-</td>
                <td style="background-color: #ffebee; color: #b71c1c;">{{ number_format((float) $row['gweight'], $weight_accuracy) }} <b>g</b></td>
                @endif
                <td><b>{{ number_format((float) $row['balance'], $weight_accuracy) }} g</b></td>

                <td><b>{{ $row['branch'] }}</b></td>
                </tr>
            @endforeach
            </tbody>

            <tfoot>
              <tr>
                  <th colspan="4"></th>
                  <th>{{ $total_quantity }} <b>Pc(s)</b></th>
                  <th>{{ number_format((float) $total_gweight, $weight_accuracy) }} <b>g</b></th>
                  <th>{{ number_format((float) $total_pweight, $weight_accuracy) }} <b>g</b></th>
                  <th style="background-color: #e3f2fd; color: #0d47a1;">{{ number_format((float) $total_credit, $weight_accuracy) }} <b>g</b></th>
                  <th style="background-color: #ffebee; color: #b71c1c;">{{ number_format((float) $total_debit, $weight_accuracy) }} <b>g</b></th>
                  <th></th>
                  <th></th>
              </tr>
            </tfoot>

        </table>

        <br>
        <br>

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
        "order": [], // Respect PHP initial sorting order so matching rows show first
        "paging": false,
        dom: 'Bfrtip',
        buttons: [
    { extend: 'copy', className: 'btn btn-primary glyphicon glyphicon-duplicate', exportOptions: {columns: [0,1,2,3,4,5,6,7,8,9,10]}, title : '{{ $item_code }}' },
    { extend: 'csv', className: 'btn btn-primary glyphicon glyphicon-save-file', exportOptions: {columns: [0,1,2,3,4,5,6,7,8,9,10]}, title : '{{ $item_code }}' },
    { extend: 'excel', className: 'btn btn-primary glyphicon glyphicon-list-alt', exportOptions: {columns: [0,1,2,3,4,5,6,7,8,9,10]}, title : '{{ $item_code }}' },
    { extend: 'pdf', className: 'btn btn-primary glyphicon glyphicon-file', exportOptions: {columns: [0,1,2,3,4,5,6,7,8,9,10]}, title : '{{ $item_code }}' },
    { extend: 'print', className: 'btn btn-primary glyphicon glyphicon-print', exportOptions: {columns: [0,1,2,3,4,5,6,7,8,9,10]}, title : '{{ $item_code }}' }
]
    });
});
</script>
@endpush
