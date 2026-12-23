{{-- Port of viewexpenses.php --}}
@extends('layouts.app')

@section('content')
<script>
    function modalshow(id){

    $('#attachmentmodal').modal('show');
    $('#attachmentitemid').val(id);
    $('#attachmenttype').val(2);
    pid = id

        $.ajax({

            url:'{{ url('/ajax/ajaxgetattachmentpath') }}',
            type:'post',
            data:{id:pid,type:2},
            success:function(data){
                $('.filepaths').html(data);
            }

            });

  }
</script>

  <!-- Content Wrapper. Contains page content -->
  <div class="content-wrapper">
    <!-- Content Header (Page header) -->
    <section class="content-header">
      <div class="container-fluid">
        <div class="row mb-2">
          <div class="col-sm-6">
            <h1>Cheques</h1>
          </div>
        </div>
      </div><!-- /.container-fluid -->
    </section>

    <!-- Main content -->
    <section class="content">

      <!-- Default box -->
      <div class="card">
        <div class="card-header">

          <h3 class="card-title">View Cheques</h3>
          <a type="button" class="btn btn-warning btn-flat" style="float:right" href="{{ url('/enterexpense') }}">Enter Cheque</a>
        </div>
        <div class="card-body">

        <table class="table table-bordered" id="table" width="100%" >

            <thead>
                <tr>
                    <th>Date</th>
                    <th>Cheque ID</th>
                    <th>Payment terms</th>
                    <th>Cheque number</th>
                    <th>Cheque date</th>
                    <th>Bank</th>
                    <th>Party</th>

                    <th>Memo</th>
                    <th>Amount</th>
                    <th>Exchange Rate</th>
                    <th>Creator</th>
                    <th>Editor</th>
                    <th>Branch</th>


                    <th>Attachment(s)</th>

                    <th>Print</th>
                    <th>View</th>
                    <th>Edit</th>
                    <th>Delete</th>
                </tr>
            </thead>

            <tbody>

            @foreach ($rows as $row)
                @php($rowexpense = $row['expense'])
                <tr>
                    <td data-sort="{{ $row['datesort'] }}"><font color="red"><b>{{ $row['datefmt'] }}<b></font></td>
                    <td><b>{{ $rowexpense->id }}</b></td>
                    <td><span class="badge badge-{{ $row['oncredit'] ? 'info' : 'success' }}">{{ $row['paymentterms'] }}</span></td>
                    <td>{{ $rowexpense->chequenumber !== '' ? $rowexpense->chequenumber : '-' }}</td>
                    <td data-sort="{{ $rowexpense->chequedate }}">{{ $rowexpense->chequedate ? date('d/m/Y', strtotime($rowexpense->chequedate)) : '-' }}@if (\App\Support\PostDatedCheque::is($rowexpense->chequedate, date('Y-m-d')))<br><span class="badge badge-warning">Post dated</span>@endif</td>
                    <td>{!! $row['expense_account'] !!}</td>
                    <td>{{ fetchpartyname($rowexpense->party) }}</td>
                    <td>{{ $rowexpense->memo }}</td>
                    <td>{{ number_format((float) $rowexpense->total, $amount_accuracy) }} <b>{{ fetchcurrencyabb($rowexpense->currency) }}</b></td>
                    {{-- the rate saved with the cheque (its currency -> AED); none on a cheque saved without one --}}
                    <td>{{ (float) $rowexpense->exchangerate > 0 ? number_format((float) $rowexpense->exchangerate, (int) cfg('exchange_rate_accuracy', 4)) : '—' }}</td>
                    <td><b>{{ fetchusername($rowexpense->creator) }}</b>{!! $row['createdhtml'] !!}</td>
                    <td>{!! $row['editorhtml'] !!}</td>
                    <td><b>{{ fetchbranchname($rowexpense->branch) }}</b></td>
                    <td>
                            <button type="button" class="btn btn-{{ $row['attachmentbtncolor'] }}" onclick="modalshow({{ $rowexpense->id }});"><i class="fas fa-paperclip"></i>  {{ $row['attachmentcount'] }}</button>
                            </td>
                    <td>
                            @if (\App\Support\MoneyVoucher::canPrint('cheque.print', $rowexpense->creator))
                            <a type="button" href="{{ url('/chequeprint?id='.$rowexpense->id) }}" target="_blank" class="btn btn-success btnprintviewexpense" style="width:100%" title="Print voucher"><i style="color:#ffffff" class="fas fa-print"></i></a>
                            @endif
                            </td>
                    <td>
                            <a type="button" href="{{ url('/viewexpense?id='.$rowexpense->id) }}"   class="btn btn-primary btnviewviewexpense" style="width:100%" {{ $row['disabled'] }}><i  style="color:#ffffff" class="fas fa-eye"></i></a>
                            @if ($role == 1)
                            <a type="button" href="{{ url('/chequeaudit?cheque='.$rowexpense->id) }}" class="btn btn-info mt-1" style="width:100%" title="Audit Log"><i style="color:#ffffff" class="fas fa-history"></i></a>
                            @endif
                            </td>
                    <td>
                            @if (\App\Support\PostedDocument::rowPosted($rowexpense))<span class="btn btn-secondary disabled" style="width:100%" title="Posted for e-invoicing: final, it cannot be changed">POSTED</span>@else<a type="button" href="{{ url('/editexpense?id='.$rowexpense->id) }}"   class="btn btn-warning btneditviewexpense" style="width:100%" {{ $row['disabled'] }}><i  style="color:#ffffff" class="fas fa-edit"></i></a>@endif
                            </td>
                    <td>
                            @if (\App\Support\PostedDocument::rowPosted($rowexpense))<span class="btn btn-secondary disabled" style="width:100%" title="Posted for e-invoicing: final, it cannot be changed">POSTED</span>@else<button type="button" id="{{ $rowexpense->id }}"  class="btn btn-danger btndeleteviewexpense" style="width:100%" {{ $row['disabled'] }}><i  style="color:#ffffff" class="far fa-window-close"></i></button>@endif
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
    { extend: 'copy', className: 'btn btn-primary glyphicon glyphicon-duplicate', exportOptions: {columns: [0,1,2,3,4,5,6,7,8,9,10,11,12]}, title: 'Cheques'  },
    { extend: 'csv', className: 'btn btn-primary glyphicon glyphicon-save-file', exportOptions: {columns: [0,1,2,3,4,5,6,7,8,9,10,11,12]},title: 'Cheques'  },
    { extend: 'excel', className: 'btn btn-primary glyphicon glyphicon-list-alt', exportOptions: {columns: [0,1,2,3,4,5,6,7,8,9,10,11,12]}, title: 'Cheques' },
    { extend: 'pdf', className: 'btn btn-primary glyphicon glyphicon-file', exportOptions: {columns: [0,1,2,3,4,5,6,7,8,9,10,11,12]}, title: 'Cheques'  },
    { extend: 'print', className: 'btn btn-primary glyphicon glyphicon-print', exportOptions: {columns: [0,1,2,3,4,5,6,7,8,9,10,11,12]}, title: 'Cheques'  }
]
    });


    $('#table').on('click','.btndeleteviewexpense', function() {

                    var ptype = 15;
                    var ptdh = $(this);
                    var pid = $(this).attr("id");

                                swal({
                            title: "Are you sure?",
                            text: "Once deleted, you will not be able to recover the expense !",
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
