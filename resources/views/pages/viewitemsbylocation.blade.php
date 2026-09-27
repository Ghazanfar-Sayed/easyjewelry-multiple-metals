{{-- Port of viewitemsbylocation.php --}}
@extends('layouts.app')

@php
  $locationtitle = ($rowlocationcode->code ?? '').' : '.($rowlocationcode->description ?? '');
@endphp

@section('content')
  <!-- Content Wrapper. Contains page content -->
  <div class="content-wrapper">
    <!-- Content Header (Page header) -->
    <section class="content-header">
      <div class="container-fluid">
        <div class="row mb-2">
          <div class="col-sm-6">
            <h1>Metal Items</h1>
          </div>
        </div>
      </div><!-- /.container-fluid -->
    </section>

    <!-- Main content -->
    <section class="content">

      <!-- Default box -->
      <div class="card">
        <div class="card-header">
          <h3 class="card-title">View Items By Location</h3>
          <h3 class="card-title" style="float:right"><b>{{ $rowlocationcode->code ?? '' }}</b> : {{ $rowlocationcode->description ?? '' }}</h3>

        </div>
        <div class="card-body">

        <table class="table table-bordered" id="table" width="100%" >

            <thead>
                <tr>
                    <th>In Date</th>
                    <th>In Type</th>
                    <th>In ID</th>
                    <th>Barcode</th>
                    <th>Item Code</th>
                    <th>Description</th>
                    <th>G.Weight</th>
                    <th>G.Weight Tag</th>
                    <th>P.Weight</th>
                    <th>Remarks</th>
                    <th>Location</th>

                    <th>Branch</th>

                </tr>
            </thead>

            <tbody>
            @foreach ($rows as $row)
                @php($rowbarcode = $row['barcode'])
                <tr>
                    <td data-sort="{{ $row['indatesort'] }}"><font color="red"><b>{{ $row['indate'] }}<b></font></td>
                    <td><b>{{ $row['name'] }}<b></td>
                    <td>{{ $rowbarcode->in_ref_id }}</td>
                    <td><b>{{ $rowbarcode->barcode }}<b></td>
                    <td>{{ $row['itemcode'] }}</td>
                    <td>{{ $rowbarcode->description }}</td>
                    <td>{{ number_format((float) $rowbarcode->gweight, $weight_accuracy) }} <b>g</b></td>
                    <td>{{ number_format((float) $rowbarcode->gweighttag, $weight_accuracy) }} <b>g</b></td>
                    <td>{{ number_format((float) $rowbarcode->pweight, $weight_accuracy) }} <b>g</b></td>
                    <td>{{ $rowbarcode->remarks }}</td>
                    <td>{{ $row['location'] }}</td>
                    <td><b>{{ $row['branchname'] }}</b></td>
                </tr>
            @endforeach
            </tbody>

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
        "order": [0,'desc'],
        "paging": false,
        dom: 'Bfrtip',
        buttons: [
    { extend: 'copy', className: 'btn btn-primary glyphicon glyphicon-duplicate', exportOptions: {columns: [1,2,3,4,5,6,7,8,9,10,11]}, title : '{{ $locationtitle }}' },
    { extend: 'csv', className: 'btn btn-primary glyphicon glyphicon-save-file', exportOptions: {columns: [1,2,3,4,5,6,7,8,9,10,11]}, title : '{{ $locationtitle }}'  },
    { extend: 'excel', className: 'btn btn-primary glyphicon glyphicon-list-alt', exportOptions: {columns: [1,2,3,4,5,6,7,8,9,10,11]}, title : '{{ $locationtitle }}' },
    { extend: 'pdf', className: 'btn btn-primary glyphicon glyphicon-file', exportOptions: {columns: [1,2,3,4,5,6,7,8,9,10,11]}, title : '{{ $locationtitle }}'  },
    { extend: 'print', className: 'btn btn-primary glyphicon glyphicon-print', exportOptions: {columns: [1,2,3,4,5,6,7,8,9,10,11]}, title : '{{ $locationtitle }}'  }
]
    });

});
</script>
@endpush
