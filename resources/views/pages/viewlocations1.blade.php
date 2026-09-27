{{-- Port of viewlocations1.php (identical to viewlocations.php) --}}
@extends('layouts.app')

@section('content')
  <!-- Content Wrapper. Contains page content -->
  <div class="content-wrapper">
    <!-- Content Header (Page header) -->
    <section class="content-header">
      <div class="container-fluid">
        <div class="row mb-2">
          <div class="col-sm-6">
            <h1>Inventory Locations</h1>
          </div>
        </div>
      </div><!-- /.container-fluid -->
    </section>

    <!-- Main content -->
    <section class="content">

      <!-- Default box -->
      <div class="card">
        <div class="card-header">
          <h3 class="card-title">View Locations</h3>


          <button id="showhidezero" class="btn btn-primary" style="float:right;margin-left:10px">
            @if ($showzeroflag == 0)
              Show Zero
            @else
              Hide Zero
            @endif
          </button>


          <button type="button" class="btn btn-warning btn-flat" style="float:right" data-toggle="modal" data-target="#addlocationmodal" data-backdrop="static" data-keyboard="false">Add Location</button>

        </div>
        <div class="card-body">

        <table class="table table-bordered" id="table" width="100%" >

            <thead>
                <tr>

                    <th>ID</th>
                    <th>Code</th>
                    <th>Description</th>
                    <th>Initial Weight</th>
                    <th>Total Quantity</th>
                    <th>Total Weight</th>
                    <th>Last Check</th>
                    <th>Stocktaking</th>
                    <th>View</th>
                    <th>Report</th>
                    <th>Edit</th>
                    <th>Delete</th>
                </tr>
            </thead>

            <tbody>
            @foreach ($rows as $row)
                @php($rowlocation = $row['location'])
                <tr>

                    <td ><b>{{ $rowlocation->id }}<b></td>
                    <td>{{ $rowlocation->code }}</td>
                    <td>{{ $rowlocation->description }}</td>
                    <td>{{ number_format((float) $rowlocation->weight, $weight_accuracy) }} <b>g</b></td>

                    <td>{{ number_format($row['quantity'], 0) }} <b>Pc(s)</b></td>
                    <td>{{ number_format((float) $rowlocation->weight + $row['gweight'], $weight_accuracy) }} <b>g</b></td>
                    {!! $row['lastcheckdate'] !!}
                    <td align="center"><a type="button" class="btn btn-secondary" href="{{ url('/newstocktaking?branch='.($rowlocation->branch ?? '').'&location='.$rowlocation->id) }}"><i class="fas fa-clipboard-check"></i></a></td>
                    <td align="center"><a type="button" class="btn btn-primary" href="{{ url('/viewitemsbylocation?id='.$rowlocation->id) }}"><i class="fas fa-eye"></i></a></td>
                    <td align="center"><a type="button" class="btn btn-success" href="{{ url('/changelocationhistorybyinventory?id='.$rowlocation->id) }}"><i class="fas fa-clipboard-check"></i></a></td>
                    <td>
                    <button type="button" id="{{ $rowlocation->id }}"   class="btn btn-warning bteneditviewlocation" style="width:100%" ><i  style="color:#ffffff" class="fas fa-edit"></i></button>
                    </td>
                    <td>
                    <button type="button" id="{{ $rowlocation->id }}"  class="btn btn-danger btndeleteviewlocation" style="width:100%" {{ $row['disabled'] }}><i  style="color:#ffffff" class="far fa-window-close"></i></button>
                    </td>
                </tr>
            @endforeach

                <tr>

                <td ><b>-<b></td>
                <td>-</td>
                <td>Unspecified</td>
                <td>-</td>

                <td>{{ number_format($unspecifiedquantity, 0) }} <b>Pc(s)</b></td>
                <td>{{ number_format($unspecifiedgweight, $weight_accuracy) }} <b>g</b></td>
                <td></td>
                <td></td>
                <td align="center"><a type="button" class="btn btn-primary" href="{{ url('/viewitemsbylocation?id=0') }}"><i class="fas fa-eye"></i></a></td>
                <td></td>
                <td>
                <button type="button" id="0"   class="btn btn-warning bteneditviewlocation" style="width:100%" disabled><i  style="color:#ffffff" class="fas fa-edit"></i></button>
                </td>
                <td>
                <button type="button" id="0"  class="btn btn-danger btndeleteviewlocation" style="width:100%" disabled><i  style="color:#ffffff" class="far fa-window-close"></i></button>
                </td>
                </tr>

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
        "paging": false,
        buttons: [
    { extend: 'copy', className: 'btn btn-primary glyphicon glyphicon-duplicate', exportOptions: {columns: [0,1,2,3,4,5,6]}, title: 'Locations', footer : true  },
    { extend: 'csv', className: 'btn btn-primary glyphicon glyphicon-save-file', exportOptions: {columns: [0,1,2,3,4,5,6]}, title: 'Locations', footer : true },
    { extend: 'excel', className: 'btn btn-primary glyphicon glyphicon-list-alt', exportOptions: {columns: [0,1,2,3,4,5,6]}, title: 'Locations', footer : true},
    { extend: 'pdf', className: 'btn btn-primary glyphicon glyphicon-file', exportOptions: {columns: [0,1,2,3,4,5,6]}, title: 'Locations', footer : true},
    { extend: 'print', className: 'btn btn-primary glyphicon glyphicon-print', exportOptions: {columns: [0,1,2,3,4,5,6]}, title: 'Locations', footer : true}
]
    });

    $('#table').on('click','.bteneditviewlocation', function() {

                 var ptype = 14;
                var pid = $(this).attr("id");


                $.ajax({

                          url:"{{ url('/ajax/ajaxedit') }}",
                          method:"get",
                          data:{id:pid,type:ptype},
                          success:function(data){
                            $('#editlocationid').val(data['id']);
                            $('#codeeditlocation').val(data['code']);
                            $('#descriptioneditlocation').val(data['description']);
                            AutoNumeric.getAutoNumericElement('#weighteditlocation').set(data['weight']);


                          }

                    })

                    $('#editlocationmodal').modal({
                backdrop: 'static',
                keyboard: false
            });
    });

    $('#table').on('click','.btndeleteviewlocation', function() {


                    var ptype = 31;
                    var ptdh = $(this);
                    var pid = $(this).attr("id");

                                swal({
                            title: "Are you sure?",
                            text: "Once deleted, you will not be able to recover the location !",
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

                $("#showhidezero").on("click", function () {


                  var showhidezero = {{ $showzeroflag }};

                  if(showhidezero == 0 || showhidezero == ""){
                    showhidezero = 1;
                  }else{
                    showhidezero = 0;

                  }

                    window.location = window.location.pathname+"?showzero="+showhidezero;

                });


});
</script>
@endpush
