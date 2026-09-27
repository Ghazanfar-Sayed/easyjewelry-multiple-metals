{{-- Port of viewstocktakings.php --}}
@extends('layouts.app')

@section('content')
  <!-- Content Wrapper. Contains page content -->
  <div class="content-wrapper">
    <!-- Content Header (Page header) -->
    <section class="content-header">
      <div class="container-fluid">
        <div class="row mb-2">
          <div class="col-sm-6">
            <h1>Metal Stocktakings</h1>
          </div>
        </div>
      </div><!-- /.container-fluid -->
    </section>

    <!-- Main content -->
    <section class="content">

      <!-- Default box -->
      <div class="card">
        <div class="card-header">
          <h3 class="card-title">View Stocktakings</h3>
          <a type="button" class="btn btn-warning btn-flat" style="float:right" href="{{ url('/newstocktaking'.$branchgetid) }}">New Stocktaking</a>
        </div>
        <div class="card-body">

        <table class="table table-bordered" id="table" width="100%" >

            <thead>
                <tr>
                    <th>Date</th>
                    <th>Stocktaking ID</th>
                    <th>Total Available Quantity</th>
                    <th>Total Available G.Weight</th>
                    <th>Total Available P.Weight</th>
                    <th>Total Missing Quantity</th>
                    <th>Total Missing  G.Weight</th>
                    <th>Total Missing P.Weight</th>
                    <th>Creator</th>
                    <th>Branch</th>
                    <th>View</th>
                    <th>Edit</th>
                    <th>Delete</th>
                </tr>
            </thead>

            <tbody>
            @foreach ($rows as $row)
                @php($rowstocktaking = $row['stocktaking'])
                <tr>

                    <td data-sort="{{ $row['datesort'] }}"><font color="red"><b>{{ $row['date'] }}<b></font></td>
                    <td><b>{{ $rowstocktaking->id }}<b></td>
                    <td><font color="green">{{ $rowstocktaking->totalavailablequantity }} <b>Pc(s)</b></font></td>
                    <td><font color="green">{{ number_format((float) $rowstocktaking->totalavailablegweight, $weight_accuracy) }} <b>g</b></font></td>
                    <td><font color="green">{{ number_format((float) $rowstocktaking->totalavailablepweight, $weight_accuracy) }} <b>g</b></font></td>
                    <td><font color="red">{{ $rowstocktaking->totalmissingquantity }} <b>Pc(s)</b></font></td>
                    <td><font color="red">{{ number_format((float) $rowstocktaking->totalmissinggweight, $weight_accuracy) }} <b>g</b></font></td>
                    <td><font color="red">{{ number_format((float) $rowstocktaking->totalmissingpweight, $weight_accuracy) }} <b>g</b></font></td>
                    <td>{{ $row['creator'] }}</td>
                    <td><b>{{ $row['branchname'] }}</b></td>
                    <td>
                    <a type="button" href="{{ url('/viewstocktaking?id='.$rowstocktaking->id) }}"    class="btn btn-primary btnviewviewstocktaking" style="width:100%"><i  style="color:#ffffff" class="fas fa-eye"></i></a>
                    </td>
                    <td>
                    <a type="button" href="{{ url('/editstocktaking?id='.$rowstocktaking->id) }}"    class="btn btn-warning btneditviewstocktaking" style="width:100%" {{ $disabled }}><i  style="color:#ffffff" class="fas fa-edit"></i></a>
                    </td>
                    <td>
                    <button type="button" id="{{ $rowstocktaking->id }}"  class="btn btn-danger btndeleteviewstocktaking" style="width:100%" {{ $disabled }}><i  style="color:#ffffff" class="far fa-window-close"></i></button>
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
    { extend: 'copy', className: 'btn btn-primary glyphicon glyphicon-duplicate', exportOptions: {columns: [0,1,2,3,4,5,6,7,8,9]}, title : 'Metal Stocktakings' },
    { extend: 'csv', className: 'btn btn-primary glyphicon glyphicon-save-file', exportOptions: {columns: [0,1,2,3,4,5,6,7,8,9]}, title : 'Metal Stocktakings'  },
    { extend: 'excel', className: 'btn btn-primary glyphicon glyphicon-list-alt', exportOptions: {columns: [0,1,2,3,4,5,6,7,8,9]}, title : 'Metal Stocktakings' },
    { extend: 'pdf', className: 'btn btn-primary glyphicon glyphicon-file', exportOptions: {columns: [0,1,2,3,4,5,6,7,8,9]}, title : 'Metal Stocktakings'  },
    { extend: 'print', className: 'btn btn-primary glyphicon glyphicon-print', exportOptions: {columns: [0,1,2,3,4,5,6,7,8,9]}, title : 'Metal Stocktakings'  }
]
    });


    $('#table').on('click','.btndeleteviewstocktaking', function() {

                    var ptype = 20;
                    var ptdh = $(this);
                    var pid = $(this).attr("id");

                                swal({
                            title: "Are you sure?",
                            text: "Once deleted, you will not be able to recover the stocktaking !",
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
