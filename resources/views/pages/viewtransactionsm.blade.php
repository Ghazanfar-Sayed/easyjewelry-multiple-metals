{{-- Port of viewtransactionsm.php --}}
@extends('layouts.app')

@push('head')
<script>
    function modalshow(id){

    $('#attachmentmodal').modal('show');
    $('#attachmentitemid').val(id);
    $('#attachmenttype').val(6);
    pid = id

        $.ajax({

            url:'{{ url('/ajax/ajaxgetattachmentpath') }}',
            type:'post',
            data:{id:pid,type:6},
            success:function(data){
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
            <h1>Metal Transactions</h1>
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
          <a type="button" class="btn btn-warning btn-flat" style="float:right" href="{{ url('/entertransactionm'.$branchgetid) }}">Enter Transaction</a>
          <a type="button" class="btn btn-info btn-flat mr-2" style="float:right" href="{{ url('/entertransactionm'.$branchgetid.'&kind='.\App\Support\MetalTransactionKind::P2P) }}">Enter P2P Transaction</a>
        </div>
        <div class="card-body">

        @include('pages.partials.metal-list-filter', ['metals' => $metals, 'metal' => $metal])

        <table class="table table-bordered" id="table" width="100%" >

            <thead>
                <tr>
                    <th>Date</th>
                    <th>Transaction ID</th>
                    <th>Transaction Ref</th>
                    <th>Type</th>
                    <th>Party / From</th>
                    <th>To Party</th>
                    @if ($metals)
                    <th>Metal</th>
                    @endif
                    <th>Quantity</th>
                    <th>G.Weight</th>
                    <th>P.Weight</th>
                    <th>Creator</th>
                    <th>Branch</th>
                    <th>Created</th>
                    <th>Edited</th>
                    <th>Attachment(s)</th>
                    <th>Print</th>
                    <th>View</th>
                    <th>Edit</th>
                    <th>Delete</th>
                </tr>
            </thead>

            <tbody>

            @foreach ($rows as $row)
                @php($rowtransaction = $row['transaction'])
                @php($rowtransactiondetail = $row['detail'])
                <tr>
                            <td data-sort="{{ strtotime($rowtransaction->date) }}"><font color="red"><b>{{ date('d/M/Y', strtotime($rowtransaction->date)) }}<b></font></td>
                            <td><b>{{ $rowtransaction->id }}<b></td>
                            <td>{{ $rowtransaction->transactionrefnumber }}</td>
                            <td>{!! $row['type'] !!}</td>
                            <td>{{ $row['party'] }}</td>
                            <td>{{ $row['to_party'] }}</td>
                            @if ($row['split'])
                            {{-- several metals: each with its own quantity / weights; ?metal=: that metal's part --}}
                            <td>{{ $row['split']['metal'] }}</td>
                            <td>{!! $row['split']['qty'] !!}</td>
                            <td data-sort="{{ $row['split']['gweight_sort'] }}">{!! $row['split']['gweight'] !!}</td>
                            <td data-sort="{{ $row['split']['pweight_sort'] }}">{!! $row['split']['pweight'] !!}</td>
                            @else
                            <td>{{ $rowtransactiondetail->tqty ?? '' }} <b>Pc(s)</b></td>
                            <td>{{ number_format((float) ($rowtransactiondetail->tgweight ?? 0), $weight_accuracy) }} <b>g</b></td>
                            <td>{{ number_format((float) ($rowtransactiondetail->tpweight ?? 0), $weight_accuracy) }} <b>g</b></td>
                            @endif
                            <td>{{ fetchusername($rowtransaction->creator) }}</td>
                            <td><b>{{ fetchbranchname($rowtransaction->branch) }}</b></td>
                            <td>{{ $row['created_at_formatted'] }}</td>
                            <td>{!! $row['edited_at_formatted'] !!}</td>

                            <td>
                            <button type="button" class="btn btn-{{ $row['attachmentbtncolor'] }}" onclick="modalshow({{ $rowtransaction->id }});"><i class="fas fa-paperclip"></i>  {{ $row['attachmentcount'] }}</button>
                            </td>

                            {!! $row['printpermit'] !!}

                            <td>
                            <a type="button" href="{{ url('/viewtransactionm?id='.$rowtransaction->id) }}"  class="btn btn-primary btnviewviewtransactionm" style="width:100%" ><i  style="color:#ffffff" class="fas fa-eye"></i></a>
                            @if ($role == 1)
                            <a type="button" href="{{ url('/transactionmetalaudit?transaction='.$rowtransaction->id) }}" class="btn btn-info mt-1" style="width:100%" title="Audit Log"><i style="color:#ffffff" class="fas fa-history"></i></a>
                            @endif
                            </td>
                            <td>
                            <a type="button" href="{{ url('/edittransactionm?id='.$rowtransaction->id) }}"  class="btn btn-warning btneditviewtransactionm" style="width:100%" ><i  style="color:#ffffff" class="fas fa-edit"></i></a>
                            </td>
                            <td>
                            <button type="button" id="{{ $rowtransaction->id }}"  class="btn btn-danger btndeleteviewtransactionm" style="width:100%"><i  style="color:#ffffff" class="far fa-window-close"></i></button>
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
    // the exported columns: Date … Edited (one more with the Metal column)
    var exportcolumns = @json(range(0, $metals ? 13 : 12));
    var table = $('#table').DataTable( {
        "scrollX": true,
        "order": [1,'desc'],
        dom: 'Bfrtip',
        buttons: [
    { extend: 'copy', className: 'btn btn-primary glyphicon glyphicon-duplicate', exportOptions: {columns: exportcolumns}, title : 'Metal Transactions' },
    { extend: 'csv', className: 'btn btn-primary glyphicon glyphicon-save-file', exportOptions: {columns: exportcolumns},title : 'Metal Transactions' },
    { extend: 'excel', className: 'btn btn-primary glyphicon glyphicon-list-alt', exportOptions: {columns: exportcolumns}, title : 'Metal Transactions'},
    { extend: 'pdf', className: 'btn btn-primary glyphicon glyphicon-file', exportOptions: {columns: exportcolumns}, title : 'Metal Transactions' },
    { extend: 'print', className: 'btn btn-primary glyphicon glyphicon-print', exportOptions: {columns: exportcolumns}, title : 'Metal Transactions' }
]
    });


    $('#table').on('click','.btndeleteviewtransactionm', function() {


                var ptype = 11;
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
