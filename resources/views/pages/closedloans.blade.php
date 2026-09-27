{{-- Port of closedloans.php --}}
@extends('layouts.app')

@section('content')
  <!-- Content Wrapper. Contains page content -->
  <div class="content-wrapper">
    <!-- Content Header (Page header) -->
    <section class="content-header">
      <div class="container-fluid">
        <div class="row mb-2">
          <div class="col-sm-6">
            <h1>Reports</h1>
          </div>
        </div>
      </div><!-- /.container-fluid -->
    </section>

    <!-- Main content -->
    <section class="content">

      <!-- Default box -->
      <div class="card">
        <div class="card-header">
          <h3 class="card-title">Closed Loans</h3>
        </div>
        <div class="card-body">

        <table class="table table-bordered" id="table" width="100%" >

            <thead>
                <tr>

                    <th>Date</th>
                    <th>Loan #</th>
                    <th>Party</th>
                    <th>Amount</th>
                    <th>Duration</th>
                    <th>MIR</th>
                    <th>Closing Date</th>
                    <th>Closing Amount</th>
                    <th>Interest Received</th>
                    <th>Creator</th>


                </tr>
            </thead>

            <tbody>

            @foreach ($rows as $row)
                @php($rowloan = $row['loan'])
                <tr>
                    <td data-sort="{{ strtotime($rowloan->date) }}"><font color="red"><b>{{ date('d/M/Y', strtotime($rowloan->date)) }}<b></font></td>
                    <td><b>{{ $rowloan->id }}<b></td>
                    <td>{{ fetchpartyname($rowloan->party) }}</td>
                    <td>{{ number_format((float) $rowloan->amount, $amount_accuracy) }} <b>{{ $currencyabb }}</b></td>
                    <td>{{ $rowloan->duration }} <b>Month(s)</b></td>
                    <td>{{ $rowloan->mir }} <b>%</b></td>
                    <td data-sort="{{ strtotime((string) $rowloan->end_date) }}"><font color="red"><b>{{ date('d/M/Y', (int) strtotime((string) $rowloan->end_date)) }}<b></font></td>
                    <td>{{ number_format((float) $rowloan->amount - $row['tamount'], $amount_accuracy) }} <b>{{ $currencyabb }}</b></td>
                    <td><font color="black">{{ number_format($row['interestamount'], $amount_accuracy) }} <b>{{ $currencyabb }}</b></font></td>

                    <td>{{ fetchusername($rowloan->creator) }}</td>


                </tr>
            @endforeach

            </tbody>

            <tfoot>
              <th colspan="8"></th>
              <th ><font color="">{{ number_format($totalinterestamount, $amount_accuracy) }} <b>{{ $currencyabb }}</b></font></th>
              <th ></th>
            </tfoot>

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
        "order": [0,'desc'],
        dom: 'Bfrtip',
        buttons: [
    { extend: 'copy', className: 'btn btn-primary glyphicon glyphicon-duplicate', exportOptions: {columns: [0,1,2,3,4,5,6,7,8,9]}, title : 'Closed Loans' },
    { extend: 'csv', className: 'btn btn-primary glyphicon glyphicon-save-file', exportOptions: {columns: [0,1,2,3,4,5,6,7,8,9]},title : 'Closed Loans' },
    { extend: 'excel', className: 'btn btn-primary glyphicon glyphicon-list-alt', exportOptions: {columns: [0,1,2,3,4,5,6,7,8,9]}, title : 'Closed Loans'},
    { extend: 'pdf', className: 'btn btn-primary glyphicon glyphicon-file', exportOptions: {columns: [0,1,2,3,4,5,6,7,8,9]}, title : 'Closed Loans' },
    { extend: 'print', className: 'btn btn-primary glyphicon glyphicon-print', exportOptions: {columns: [0,1,2,3,4,5,6,7,8,9]}, title : 'Closed Loans' }
]
    });




});
</script>
@endpush
