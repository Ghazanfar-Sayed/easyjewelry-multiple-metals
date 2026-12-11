{{-- Port of viewtransfersbt.php --}}
@extends('layouts.app')

@section('content')
  <!-- Content Wrapper. Contains page content -->
  <div class="content-wrapper">
    <!-- Content Header (Page header) -->
    <section class="content-header">
      <div class="container-fluid">
        <div class="row mb-2">
          <div class="col-sm-6">
            <h1>Bank Transfers</h1>
          </div>
        </div>
      </div><!-- /.container-fluid -->
    </section>

    <!-- Main content -->
    <section class="content">

      <!-- Default box -->
      <div class="card">
        <div class="card-header">
          <h3 class="card-title">View Transfers</h3>
          <a type="button" class="btn btn-warning btn-flat" style="float:right" href="{{ url('/entertransferbt'.$branchgetid) }}">Enter Transfer</a>
        </div>
        <div class="card-body">

        <table class="table table-bordered" id="table" width="100%" >

            <thead>
                <tr>

                    <th>Date</th>
                    <th>Transfer ID</th>
                    <th>Memo</th>
                    <th>From Bank</th>
                    <th>Amount</th>
                    <th>To Bank</th>
                    <th>Amount</th>
                    <th>Exchange Rate</th>
                    <th>Creator</th>
                    <th>Created At</th>
                    <th>Edited At</th>
                    <!--<th>Branch</th>-->
                    <th>Print</th>
                    <th>View</th>
                    <th>Edit</th>
                    <th>Delete</th>

                </tr>
            </thead>

            <tbody>

            @foreach ($rows as $row)
                @php($rowtransfer = $row['transfer'])
                <tr>
                            <td data-sort="{{ strtotime($rowtransfer->date) }}"><font color="red"><b>{{ date('d/M/Y', strtotime($rowtransfer->date)) }}<b></font></td>
                            <td><b>{{ $rowtransfer->id }}<b></td>
                            <td>{{ $rowtransfer->memo }}</td>
                            <td>{!! $row['from_account'] !!}</td>
                            <td>{{ number_format((float) $rowtransfer->amount, $amount_accuracy) }} <b>{{ $row['from_currency_abb'] }}</b></td>

                            <td>{!! $row['to_account'] !!}</td>
                            <td>{{ number_format((float) $rowtransfer->to_amount, $amount_accuracy) }} <b>{{ $row['to_currency_abb'] }}</b></td>
                            {{-- the rate saved with the transfer (to amount = amount × rate); none on a transfer saved before it was kept --}}
                            <td>{{ (float) $rowtransfer->exchangerate > 0 ? number_format((float) $rowtransfer->exchangerate, (int) cfg('exchange_rate_accuracy', 4)) : '—' }}</td>

                            <td>{{ fetchusername($rowtransfer->creator) }}</td>
                            <td>{{ $row['created_text'] }}</td>
                            <td>{{ $row['edited_text'] }}</td>
                            {{-- <td><b>{{ fetchbranchname($rowtransfer->branch) }}</b></td> --}}

                    <td>
                            @if (\App\Support\MoneyVoucher::canPrint('bank_transfer.print', $rowtransfer->creator))
                            <a type="button" href="{{ url('/banktransferprint?id='.$rowtransfer->id) }}" target="_blank" class="btn btn-success btnprintviewtransferbt" style="width:100%" title="Print voucher"><i style="color:#ffffff" class="fas fa-print"></i></a>
                            @endif
                            </td>
                            <td>
                            <a type="button" href="{{ url('/viewtransferbt?id='.$rowtransfer->id) }}"   class="btn btn-primary btnviewviewtransferbt" style="width:100%" ><i  style="color:#ffffff" class="fas fa-eye"></i></a>
                            @if ($role == 1)
                            <a type="button" href="{{ url('/banktransferaudit?transfer='.$rowtransfer->id) }}" class="btn btn-info mt-1" style="width:100%" title="Audit Log"><i style="color:#ffffff" class="fas fa-history"></i></a>
                            @endif
                            </td>
                            <td>
                            <a type="button" href="{{ url('/edittransferbt?id='.$rowtransfer->id) }}"   class="btn btn-warning btneditviewtransferbt" style="width:100%" ><i  style="color:#ffffff" class="fas fa-edit"></i></a>
                            </td>
                            <td>
                            <button type="button" id="{{ $rowtransfer->id }}"  class="btn btn-danger btndeleteviewtransferbt" style="width:100%"><i  style="color:#ffffff" class="far fa-window-close"></i></button>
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
        "order": [0,'desc'],
        dom: 'Bfrtip',
        buttons: [
    { extend: 'copy', className: 'btn btn-primary glyphicon glyphicon-duplicate', exportOptions: {columns: [0,1,2,3,4,5,6,7,8,9,10]}, title : 'Bank Transfers' },
    { extend: 'csv', className: 'btn btn-primary glyphicon glyphicon-save-file', exportOptions: {columns: [0,1,2,3,4,5,6,7,8,9,10]},title : 'Bank Transfers' },
    { extend: 'excel', className: 'btn btn-primary glyphicon glyphicon-list-alt', exportOptions: {columns: [0,1,2,3,4,5,6,7,8,9,10]}, title : 'Bank Transfers'},
    { extend: 'pdf', className: 'btn btn-primary glyphicon glyphicon-file', exportOptions: {columns: [0,1,2,3,4,5,6,7,8,9,10]}, title : 'Bank Transfers' },
    { extend: 'print', className: 'btn btn-primary glyphicon glyphicon-print', exportOptions: {columns: [0,1,2,3,4,5,6,7,8,9,10]}, title : 'Bank Transfers' }
]
    });

    $('#table').on('click','.btndeleteviewtransferbt', function() {

        var ptype = 18;
        var ptdh = $(this);
        var pid = $(this).attr("id");

        swal({
            title: "Are you sure?",
            text: "Once deleted, you will not be able to recover the transfer !",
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
