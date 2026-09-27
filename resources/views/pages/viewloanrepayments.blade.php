{{-- Port of viewloanrepayments.php --}}
@extends('layouts.app')

@section('content')
  <!-- Content Wrapper. Contains page content -->
  <div class="content-wrapper">
    <!-- Content Header (Page header) -->
    <section class="content-header">
      <div class="container-fluid">
        <div class="row mb-2">
          <div class="col-sm-6">
            <h1>Loans</h1>
          </div>
        </div>
      </div><!-- /.container-fluid -->
    </section>

    <!-- Main content -->
    <section class="content">

      <!-- Default box -->
      <div class="card">
        <div class="card-header">
          <h3 class="card-title">View Loan Repayments</h3>
          <h3 class="card-title" style="float:right">{{ $partyname }}</h3>
        </div>
        <div class="card-body">
        <form type="action" method="post"  action="" >
        @csrf


        <button type="button" class="btn btn-warning btn-flat" style="float:right" data-toggle="modal" data-target="#enterloanrepaymentmodal" {{ $disabled }}>Receive Loan Repayment</button>

</br>
</br>


        <table class="table table-bordered" id="table" width="100%" >


            <thead>
                <tr>
                    <th>#</th>
                    <th>Date</th>
                    <th>Amount</th>
                    <th>Type</th>
                    <th>Method</th>
                    <th>Bank</th>
                    <th>Creator</th>
                    <th>Delete</th>

                </tr>
            </thead>

            <tbody>

            @foreach ($payments as $rowpayment)
                @php
                    $type = '';
                    if ((int) $rowpayment->type == 1) {
                        $type = 'Loan';
                    } elseif ((int) $rowpayment->type == 2) {
                        $type = 'Interest';
                    }

                    $method = '';
                    if ((int) $rowpayment->method == 1) {
                        $method = 'Cash';
                    } elseif ((int) $rowpayment->method == 2) {
                        $method = 'Credit/Debit Card';
                    } elseif ((int) $rowpayment->method == 3) {
                        $method = 'Zelle';
                    } elseif ((int) $rowpayment->method == 4) {
                        $method = 'Cheque';
                    } elseif ((int) $rowpayment->method == 5) {
                        $method = 'Bank Wire';
                    }
                @endphp
                <tr>
                    <td><b>{{ $rowpayment->id }}</b></td>
                    <td><font color="red"><b>{{ date('d/M/Y', strtotime($rowpayment->date)) }}<b></font></td>
                    <td>{{ number_format((float) $rowpayment->amount, $amount_accuracy) }} <b>{{ $currencyabb }}</b></td>
                    <td>{{ $type }}</td>

                    <td>{{ $method }}</td>
                    <td>{{ fetchaccountname($rowpayment->bank) }}</td>
                    <td>{{ fetchusername($rowpayment->creator) }}</td>
                    <td>
                    <button type="button" id="{{ $rowpayment->id }}"  class="btn btn-danger btndeleteviewloanrepayments" style="width:100%" {{ $disabled }}><i  style="color:#ffffff" class="far fa-window-close"></i></button>
                    </td>

                </tr>
            @endforeach

            </tbody>

        </table>


            </form>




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
        "paging" : false,
        buttons: [
    { extend: 'copy', className: 'btn btn-primary glyphicon glyphicon-duplicate', exportOptions: {columns: [0,1,2,3,4,5]}, title : '{{ $partyname }}'  },
    { extend: 'csv', className: 'btn btn-primary glyphicon glyphicon-save-file', exportOptions: {columns: [0,1,2,3,4,5]}, title : '{{ $partyname }}'  },
    { extend: 'excel', className: 'btn btn-primary glyphicon glyphicon-list-alt', exportOptions: {columns: [0,1,2,3,4,5]}, title : '{{ $partyname }}' },
    { extend: 'pdf', className: 'btn btn-primary glyphicon glyphicon-file', exportOptions: {columns: [0,1,2,3,4,5]}, title : '{{ $partyname }}'  },
    { extend: 'print', className: 'btn btn-primary glyphicon glyphicon-print', exportOptions: {columns: [0,1,2,3,4,5]}, title : '{{ $partyname }}'  }
]
    });


    $('#table').on('click','.btndeleteviewloanrepayments', function() {

            var ptype = 30;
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
