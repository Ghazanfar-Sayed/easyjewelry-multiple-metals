{{-- Port of viewpurchasereturns.php --}}
@extends('layouts.app')

@section('content')
  <!-- Content Wrapper. Contains page content -->
  <div class="content-wrapper">
    <!-- Content Header (Page header) -->
    <section class="content-header">
      <div class="container-fluid">
        <div class="row mb-2">
          <div class="col-sm-6">
            <h1>Purchase Return Debit Notes</h1>
          </div>
        </div>
      </div><!-- /.container-fluid -->
    </section>

    <!-- Main content -->
    <section class="content">

      <!-- Default box -->
      <div class="card">
        <div class="card-header">
          <h3 class="card-title">View Purchase Return Debit Notes</h3>
          <a type="button" class="btn btn-warning btn-flat" style="float:right" href="{{ url('/enterpurchasereturn'.$branchgetid) }}">Enter Purchase Return Debit Note</a>
        </div>
        <div class="card-body">

        <table class="table table-bordered" id="table" width="100%" >

            <thead>
                <tr>
                    <th>Date</th>
                    <th>Type</th>
                    <th>Purchase Return ID</th>
                    <th>Purchase Return Ref</th>
                    <th>Party Name</th>
                    <th>Total Quantity</th>
                    <th>Total G.Weight</th>
                    <th>Total P.Weight</th>
                    <th>Total Amount</th>
                    <th>Creator</th>
                    <th>Created</th>
                    <th>Edited</th>
                    <th>Branch</th>
                    @if ($role == 1)
                    <th>Log</th>
                    @endif
                    <th>Print</th>
                    <th>View</th>
                    <th>Edit</th>
                    <th>Delete</th>
                </tr>
            </thead>

            <tbody>

            @foreach ($purchasereturns as $rowpurchasereturn)
                @php
                    // Legacy disabled Print for tax-free returns; every return now prints a Debit Note.
                    $disabledvat = "";

                    $disabled = "";
                    if ((int) $rowuser->role == 1) {
                        $disabled = "";
                    } elseif ((int) $rowuser->role == 2) {
                        $disabled = "disabled";
                    }

                    $type = "<font color='red'>Unfix</font>";
                    if ($rowpurchasereturn->purchasereturntype == 2) {
                        $type = "<font color='green'>Fix</font>";
                    }
                @endphp
                <tr>
                    <td data-sort="{{ strtotime((string) $rowpurchasereturn->date) }}"><font color="red"><b>{{ date("d/M/Y", strtotime((string) $rowpurchasereturn->date)) }}<b></font></td>
                    <td>{!! $type !!}</td>
                    <td><b>{{ $rowpurchasereturn->id }}<b></td>
                    <td>{{ $rowpurchasereturn->purchasereturnrefnumber }}</td>
                    <td>{{ fetchpartyname($rowpurchasereturn->party) }}</td>
                    <td>{{ $rowpurchasereturn->totalquantity }} <b>Pc(s)</b></td>
                    <td>{{ number_format((float) $rowpurchasereturn->totalgweight, (int) $weight_accuracy) }} <b>g</b></td>
                    <td>{{ number_format((float) $rowpurchasereturn->totalpweight, (int) $weight_accuracy) }} <b>g</b></td>
                    <td>{{ number_format((float) $rowpurchasereturn->total, (int) $amount_accuracy) }} <b>{{ fetchcurrencyabb($rowpurchasereturn->currency) }}</b></td>
                    <td>{{ fetchusername($rowpurchasereturn->creator) }}</td>
                    <td>{{ ! empty($rowpurchasereturn->created_at) ? date("d/M/Y H:i", strtotime($rowpurchasereturn->created_at)) : '' }}</td>
                    <td><font color="red">{{ ! empty($rowpurchasereturn->edited_at) ? date("d/M/Y H:i", strtotime($rowpurchasereturn->edited_at)) : '' }}</font></td>
                    <td><b>{{ fetchbranchname($rowpurchasereturn->branch) }}</b></td>
                    @if ($role == 1)
                    <td>
                    <a type="button" href="{{ url('/purchasereturnaudit?purchasereturn='.$rowpurchasereturn->id) }}" class="btn btn-info" style="width:100%"><i style="color:#ffffff" class="fas fa-history"></i></a>
                    </td>
                    @endif
                    <td>
                    <a type="button" href="{{ url('/admin/print/debit-note/'.$rowpurchasereturn->id) }}" target="_blank" class="btn btn-success btnprintviewpurchasereturn" style="width:100%" title="Print Debit Note" {{ $disabledvat }}><i  style="color:#ffffff" class="fas fa-print"></i></a>
                    </td>
                    <td>
                    <a type="button" href="{{ url('/viewpurchasereturn?id='.$rowpurchasereturn->id) }}"  class="btn btn-primary btnviewviewpurchasereturn" style="width:100%"><i  style="color:#ffffff" class="fas fa-eye"></i></a>
                    </td>
                    <td>
                    <a type="button" href="{{ url('/editpurchasereturn?id='.$rowpurchasereturn->id) }}"  class="btn btn-warning btneditviewpurchasereturn" style="width:100%" {{ $disabled }}><i  style="color:#ffffff" class="fas fa-edit"></i></a>
                    </td>
                    <td>
                    <button type="button" id="{{ $rowpurchasereturn->id }}"  class="btn btn-danger btndeleteviewpurchasereturn" style="width:100%" {{ $disabled }}><i  style="color:#ffffff" class="far fa-window-close"></i></button>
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
        "order": [0, 'asc'],
        dom: 'Bfrtip',
        buttons: [
    { extend: 'copy', className: 'btn btn-primary glyphicon glyphicon-duplicate', exportOptions: {columns: [0,1,2,3,4,5,6,7,8,9,10,11,12]}, title : 'Purchase Return Debit Notes'  },
    { extend: 'csv', className: 'btn btn-primary glyphicon glyphicon-save-file', exportOptions: {columns: [0,1,2,3,4,5,6,7,8,9,10,11,12]}, title : 'Purchase Return Debit Notes'  },
    { extend: 'excel', className: 'btn btn-primary glyphicon glyphicon-list-alt', exportOptions: {columns: [0,1,2,3,4,5,6,7,8,9,10,11,12]}, title : 'Purchase Return Debit Notes' },
    { extend: 'pdf', className: 'btn btn-primary glyphicon glyphicon-file', exportOptions: {columns: [0,1,2,3,4,5,6,7,8,9,10,11,12]}, title : 'Purchase Return Debit Notes'  },
    { extend: 'print', className: 'btn btn-primary glyphicon glyphicon-print', exportOptions: {columns: [0,1,2,3,4,5,6,7,8,9,10,11,12]}, title : 'Purchase Return Debit Notes'  }
]
    });

    $('#table').on('click','.btndeleteviewpurchasereturn', function() {

                var ptype = 22;
                var ptdh = $(this);
                var pid = $(this).attr("id");

                            swal({
                            title: "Are you sure?",
                            text: "Once deleted, you will not be able to recover the purchase return !",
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
