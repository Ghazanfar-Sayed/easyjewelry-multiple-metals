{{-- Port of viewpositions.php --}}
@extends('layouts.app')

@section('content')
  <!-- Content Wrapper. Contains page content -->
  <div class="content-wrapper">
    <!-- Content Header (Page header) -->
    <section class="content-header">
      <div class="container-fluid">
        <div class="row mb-2">
          <div class="col-sm-6">
            <h1>Trading</h1>
          </div>
        </div>
      </div><!-- /.container-fluid -->
    </section>

    <!-- Main content -->
    <section class="content">

      <!-- Default box -->
      <div class="card">
        <div class="card-header">
          <h3 class="card-title">View Positions</h3>
          <button type="button" class="btn btn-warning btn-flat" style="float:right" data-toggle="modal" data-target="#openpositionmodal">Open Position</button>
        </div>
        <div class="card-body">

        <table class="table table-bordered" id="table" width="100%" >

            <thead>
                <tr>
                    <th>Date</th>
                    <th>Position #</th>
                    <th>Type</th>
                    <th>Party</th>
                    <th>Reference</th>
                    <th>Quantity</th>
                    <th>Rate</th>

                    <th>PnL</th>
                    <th>Close</th>
                    <th>Delete</th>
                </tr>
            </thead>

            <tbody>

            @foreach ($rows as $row)
                @php($rowposition = $row['position'])
                <tr>
                    <td data-sort="{{ strtotime((string) $rowposition->date) }}"><font color="red"><b>{{ date('d/M/Y', strtotime((string) $rowposition->date)) }}<b></font></td>
                    <td><b>{{ $rowposition->id }}<b></td>
                    <td><b>{!! $row['type'] !!}<b></td>
                    <td>{{ fetchpartyname($rowposition->party) }}</td>
                    <td>{{ $rowposition->reference }}</td>
                    <td>{{ number_format($row['remaining'], $exchange_rate_accuracy) }} <b>Ounce(s)</b></td>
                    <td>{{ number_format((float) $rowposition->metalozrate, $amount_accuracy) }} <b>USD</b></td>

                    <td><b>{!! $row['pnl'] !!}</b></td>

                    <td>
                    <button type="button" id="{{ $rowposition->id }}"   data-remainingquantity="{{ $row['remaining'] }}" class="btn btn-warning btncloseposition" style="width:100%" ><i  style="color:#ffffff" class="fas fa-pen"></i></button>
                    </td>
                    <td>
                    <button type="button" id="{{ $rowposition->id }}"   class="btn btn-danger btndeleteviewpositions" style="width:100%" {{ $row['disabled'] }}><i  style="color:#ffffff" class="far fa-window-close"></i></button>
                    </td>

                </tr>
            @endforeach

            </tbody>



            <tfoot>

                    <tr>
                    <th colspan="5"></th>
                    <th>{{ number_format($totalopenlots, $exchange_rate_accuracy) }} <b>Ounce(s)</b></th>
                    <th></th>

                    <th>{{ number_format($totalpnl, $amount_accuracy) }} <b>{{ fetchcurrencyabb(1) }}</b></th>
                    <th colspan="2"></th>

                    </tr>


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
    { extend: 'copy', className: 'btn btn-primary glyphicon glyphicon-duplicate', exportOptions: {columns: [0,1,2,3,4,5,6,7]}, title : 'Positions', footer : true  },
    { extend: 'csv', className: 'btn btn-primary glyphicon glyphicon-save-file', exportOptions: {columns: [0,1,2,3,4,5,6,7]},title : 'Positions', footer : true  },
    { extend: 'excel', className: 'btn btn-primary glyphicon glyphicon-list-alt', exportOptions: {columns: [0,1,2,3,4,5,6,7]}, title : 'Positions', footer : true },
    { extend: 'pdf', className: 'btn btn-primary glyphicon glyphicon-file', exportOptions: {columns: [0,1,2,3,4,5,6,7]}, title : 'Positions', footer : true  },
    { extend: 'print', className: 'btn btn-primary glyphicon glyphicon-print', exportOptions: {columns: [0,1,2,3,4,5,6,7]}, title : 'Positions', footer : true  }
]
    });

    $('#table').on('click','.btncloseposition', function() {

          var id = $(this).attr("id");
          var remainingquantity = $(this).attr("data-remainingquantity").replace(/,/g,'')
          $('#positionidcloseposition').val(id);

          AutoNumeric.getAutoNumericElement('#quantitycloseposition').update({maximumValue : remainingquantity});



              $('#closepositionmodal').modal({
              backdrop: 'static',
              keyboard: false
              });

          });


    $('#table').on('click','.btndeleteviewpositions', function() {

                    var ptype = 32;
                    var ptdh = $(this);
                    var pid = $(this).attr("id");

                                swal({
                            title: "Are you sure?",
                            text: "Once deleted, you will not be able to recover the position !",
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
