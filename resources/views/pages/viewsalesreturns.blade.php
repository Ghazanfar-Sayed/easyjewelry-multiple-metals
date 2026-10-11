{{-- Port of viewsalesreturns.php --}}
@extends('layouts.app')

@section('content')
  <!-- Content Wrapper. Contains page content -->
  <div class="content-wrapper">
    <!-- Content Header (Page header) -->
    <section class="content-header">
      <div class="container-fluid">
        <div class="row mb-2">
          <div class="col-sm-6">
            <h1>Sales Return Credit Notes</h1>
          </div>
        </div>
      </div><!-- /.container-fluid -->
    </section>

    <!-- Main content -->
    <section class="content">

      <!-- Default box -->
      <div class="card">
        <div class="card-header">
          <h3 class="card-title">View Sales Return Credit Notes</h3>
          <a type="button" class="btn btn-warning btn-flat" style="float:right" href="{{ url('/entersalesreturn'.$branchgetid) }}">Enter Sales Return Credit Note</a>
        </div>
        <div class="card-body">

        <table class="table table-bordered" id="table" width="100%" >

            <thead>
                <tr>
                    <th>Date</th>
                    <th>Type</th>
                    <th>Sales Return ID</th>
                    <th>Sales Return Ref</th>
                    <th>Party Name</th>
                    <th>Total Quantity</th>
                    <th>Total G.Weight</th>
                    <th>Total P.Weight</th>
                    <th>Total Amount</th>
                    <th>Barcoding Status</th>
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

            @foreach ($rows as $entry)
            @php($rowsalesreturn = $entry['row'])
            @php($disabled = $entry['disabled'])
                <tr>
                    <td data-sort="{{ strtotime($rowsalesreturn->date) }}"><font color="red"><b>{{ date('d/M/Y', strtotime($rowsalesreturn->date)) }}<b></font></td>
                    <td>{!! $entry['salesreturntype'] !!}</td>
                    <td><b>{{ $rowsalesreturn->id }}<b></td>
                    <td>{{ $rowsalesreturn->salesreturnrefnumber }}</td>
                    <td>{{ fetchpartyname($rowsalesreturn->party) }}</td>
                    <td>{{ $rowsalesreturn->totalquantity }} <b>Pc(s)</b></td>
                    <td>{{ number_format((float) $rowsalesreturn->totalgweight, (int) $weight_accuracy) }} <b>g</b></td>
                    <td>{{ number_format((float) $rowsalesreturn->totalpweight, (int) $weight_accuracy) }} <b>g</b></td>
                    <td>{{ number_format((float) $rowsalesreturn->total, (int) $amount_accuracy) }} <b>{{ fetchcurrencyabb($rowsalesreturn->currency) }}</b></td>
                    <td>{!! $entry['status'] !!} <a type="button" href="{{ url('/barcodeitemsshow?type='.$type.'&id='.$rowsalesreturn->id) }}" class="btn btn-primary btn-sm" style="float:right"><i  style="color:#ffffff" class="fas fa-eye"></i></a></td>
                    <td>{{ fetchusername($rowsalesreturn->creator) }}</td>
                    <td>{{ $rowsalesreturn->created_at }}</td>
                    <td><font color="red">{{ $rowsalesreturn->edited_at }}</font></td>
                    <td><b>{{ fetchbranchname($rowsalesreturn->branch) }}</b></td>
                    @if ($role == 1)
                    <td>
                    <a type="button" href="{{ url('/salesreturnaudit?salesreturn='.$rowsalesreturn->id) }}" class="btn btn-info" style="width:100%"><i style="color:#ffffff" class="fas fa-history"></i></a>
                    </td>
                    @endif
                    {{-- Legacy had this button commented out; it now prints the (Tax) Credit Note. --}}
                    <td>
                    <a type="button" href="{{ url('/admin/print/credit-note/'.$rowsalesreturn->id) }}" target="_blank" class="btn btn-success btnprintviewsalesreturn" style="width:100%" title="Print Credit Note"><i  style="color:#ffffff" class="fas fa-print"></i></a>
                    </td>
                    <td>
                    <a type="button" href="{{ url('/viewsalesreturn?id='.$rowsalesreturn->id) }}"    class="btn btn-primary btnviewviewsalesreturn" style="width:100%" ><i  style="color:#ffffff" class="fas fa-eye"></i></a>
                    </td>
                    <td>
                    <a type="button" href="{{ url('/editsalesreturn?id='.$rowsalesreturn->id) }}"    class="btn btn-warning btneditviewsalesreturn" style="width:100%" {{ $disabled }}><i  style="color:#ffffff" class="fas fa-edit"></i></a>
                    </td>
                    <td>
                    <button type="button" id="{{ $rowsalesreturn->id }}"  class="btn btn-danger btndeleteviewsalesreturn" style="width:100%" {{ $disabled }}><i  style="color:#ffffff" class="far fa-window-close"></i></button>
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
    { extend: 'copy', className: 'btn btn-primary glyphicon glyphicon-duplicate', exportOptions: {columns: [0,1,2,3,4,5,6,7,8,9,10,11,12,13]}, title : 'Sales Return Credit Notes' },
    { extend: 'csv', className: 'btn btn-primary glyphicon glyphicon-save-file', exportOptions: {columns: [0,1,2,3,4,5,6,7,8,9,10,11,12,13]}, title : 'Sales Return Credit Notes'  },
    { extend: 'excel', className: 'btn btn-primary glyphicon glyphicon-list-alt', exportOptions: {columns: [0,1,2,3,4,5,6,7,8,9,10,11,12,13]}, title : 'Sales Return Credit Notes' },
    { extend: 'pdf', className: 'btn btn-primary glyphicon glyphicon-file', exportOptions: {columns: [0,1,2,3,4,5,6,7,8,9,10,11,12,13]}, title : 'Sales Return Credit Notes'  },
    { extend: 'print', className: 'btn btn-primary glyphicon glyphicon-print', exportOptions: {columns: [0,1,2,3,4,5,6,7,8,9,10,11,12,13]}, title : 'Sales Return Credit Notes'  }
]
    });

    $('#table').on('click','.btndeleteviewsalesreturn', function() {

                var ptype = 21;
                var ptdh = $(this);
                var pid = $(this).attr("id");

                            swal({
                            title: "Are you sure?",
                            text: "Once deleted, you will not be able to recover the sales return !",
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
