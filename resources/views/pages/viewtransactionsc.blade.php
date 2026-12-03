{{-- Port of viewtransactionsc.php --}}
@extends('layouts.app')

@push('head')
<script>
    function modalshow(id){
        $('#attachmentmodal').modal('show');
        $('#attachmentitemid').val(id);
        $('#attachmenttype').val(5);
        pid = id;

        $.ajax({
            url: '{{ url('/ajax/ajaxgetattachmentpath') }}',
            type: 'post',
            data: {id: pid, type: 5},
            success: function(data){
                $('.filepaths').html(data);
            }
        });
    }
</script>
@endpush

@section('content')
  <!-- Content Wrapper. Contains page content -->
  <div class="content-wrapper">
    <!-- Content Header (Page header) -->
    <section class="content-header">
      <div class="container-fluid">
        <div class="row mb-2">
          <div class="col-sm-6">
            <h1>Currency Transactions</h1>
          </div>
        </div>
      </div><!-- /.container-fluid -->
    </section>

    <!-- Main content -->
    <section class="content">

      <!-- Default box -->
      <div class="card">
        <div class="card-header">
          <h3 class="card-title">View Transaction</h3>
          <a type="button" class="btn btn-warning btn-flat" style="float:right" href="{{ url('/entertransactionc'.$branchgetid) }}">Enter Transaction</a>
          {{-- PORT-ERA ADDITION: P2P currency transaction (App\Support\CurrencyTransactionKind) --}}
          <a type="button" class="btn btn-info btn-flat mr-2" style="float:right" href="{{ url('/entertransactionc'.($branchgetid !== '' ? $branchgetid.'&' : '?').'kind=p2p') }}">P2P Currency Transaction</a>
        </div>
        <div class="card-body">

        <table class="table table-bordered" id="table" width="100%" >

            <thead>
                <tr>
                    <th>Date</th>
                    <th>Transaction ID</th>
                    <th>Transaction Ref</th>
                    <th>Type</th>
                    <th>Method</th>
                    <th>Party Name</th>
                    <th>Amount</th>
                    <th>Creator</th>
                    <th>Branch</th>
                    <th>Attachment(s)</th>
                    <th>Created</th>
                    <th>Edited</th>
                    <th>Print</th>
                    <th>View</th>
                    <th>Edit</th>
                    <th>Delete</th>
                </tr>
            </thead>

            <tbody>

            @foreach ($rows as $row)
                @php($rowtransaction = $row['transaction'])
                <tr>
                            <td data-sort="{{ strtotime($rowtransaction->date) }}"><font color="red"><b>{{ date('d/M/Y', strtotime($rowtransaction->date)) }}</b></font></td>
                            <td><b>{{ $rowtransaction->id }}</b></td>
                            <td>{{ $rowtransaction->transactionrefnumber }}</td>
                            <td>{!! $row['type'] !!}</td>
                            <td>{{ $row['method'] }}</td>
                            <td>{{ $row['partyname'] }}</td>
                            <td>{{ number_format((float) $rowtransaction->amount, $amount_accuracy) }} <b>{{ fetchcurrencyabb($rowtransaction->currency) }}</b>@if ($row['toamount'] !== null && $row['toamount'][1] !== fetchcurrencyabb($rowtransaction->currency))<br><small>→ {{ number_format((float) $row['toamount'][0], $amount_accuracy) }} <b>{{ $row['toamount'][1] }}</b></small>@endif</td>
                            <td>{{ fetchusername($rowtransaction->creator) }}</td>
                            <td><b>{{ fetchbranchname($rowtransaction->branch) }}</b></td>

                            <!-- Attachment(s) -->
                            <td>
                            <button type="button" class="btn btn-{{ $row['attachmentbtncolor'] }}" onclick="modalshow({{ $rowtransaction->id }});"><i class="fas fa-paperclip"></i> {{ $row['attachmentcount'] }}</button>
                            </td>

                            <!-- Created Date (created_at) -->
                            <td data-sort="{{ $row['created_sort'] }}">{{ $row['created_text'] }}</td>

                            <!-- Edited Date (edited_at) -->
                            <td data-sort="{{ $row['edited_sort'] }}">{{ $row['edited_text'] }}</td>

                            <!-- Actions -->
                            {!! $row['printpermit'] !!}
                            <td>
                            <a type="button" href="{{ url('/viewtransactionc?id='.$rowtransaction->id) }}" class="btn btn-primary btnviewviewtransactionc" style="width:100%" {{ $row['disabled'] }}><i style="color:#ffffff" class="fas fa-eye"></i></a>
                            @if ($role == 1)
                            <a type="button" href="{{ url('/transactioncurrencyaudit?transaction='.$rowtransaction->id) }}" class="btn btn-info mt-1" style="width:100%" title="Audit Log"><i style="color:#ffffff" class="fas fa-history"></i></a>
                            @endif
                            </td>
                            <td>
                            <a type="button" href="{{ url('/edittransactionc?id='.$rowtransaction->id) }}" class="btn btn-warning btneditviewtransactionc" style="width:100%" {{ $row['disabled'] }}><i style="color:#ffffff" class="fas fa-edit"></i></a>
                            </td>
                            <td>
                            <button type="button" id="{{ $rowtransaction->id }}" class="btn btn-danger btndeleteviewtransactionc" style="width:100%" {{ $row['disabled'] }}><i style="color:#ffffff" class="far fa-window-close"></i></button>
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
    var table = $('#table').DataTable({
        "scrollX": true,
        // Order by Edited (col 11) DESC, Created (col 10) DESC, Date (col 0) DESC
        "order": [[11, "desc"], [10, "desc"], [0, "desc"]],
        dom: 'Bfrtip',
        buttons: [
            { extend: 'copy', className: 'btn btn-primary glyphicon glyphicon-duplicate', exportOptions: {columns: [0,1,2,3,4,5,6,7,8,10,11]}, title: 'Currency Transactions' },
            { extend: 'csv', className: 'btn btn-primary glyphicon glyphicon-save-file', exportOptions: {columns: [0,1,2,3,4,5,6,7,8,10,11]}, title: 'Currency Transactions' },
            { extend: 'excel', className: 'btn btn-primary glyphicon glyphicon-list-alt', exportOptions: {columns: [0,1,2,3,4,5,6,7,8,10,11]}, title: 'Currency Transactions' },
            { extend: 'pdf', className: 'btn btn-primary glyphicon glyphicon-file', exportOptions: {columns: [0,1,2,3,4,5,6,7,8,10,11]}, title: 'Currency Transactions' },
            { extend: 'print', className: 'btn btn-primary glyphicon glyphicon-print', exportOptions: {columns: [0,1,2,3,4,5,6,7,8,10,11]}, title: 'Currency Transactions' }
        ]
    });

    $('#table').on('click','.btndeleteviewtransactionc', function() {
        var ptype = 10;
        var ptdh = $(this);
        var pid = $(this).attr("id");

        swal({
            title: "Are you sure?",
            text: "Once deleted, you will not be able to recover the transaction !",
            icon: "warning",
            buttons: true,
            dangerMode: true,
        })
        .then((willDelete) => {
            if (willDelete) {
                $.ajax({
                    url: '{{ url('/ajax/ajaxdelete') }}',
                    type: 'post',
                    data: {id: pid, type: ptype},
                    success: function(data){
                        location.reload();
                    }
                });
            }
        });
    });
});
</script>
@endpush
