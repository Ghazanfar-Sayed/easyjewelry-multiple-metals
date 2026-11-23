{{-- Port of viewbranches.php --}}
@extends('layouts.app')

@section('content')
  <!-- Content Wrapper. Contains page content -->
  <div class="content-wrapper">
    <!-- Content Header (Page header) -->
    <section class="content-header">
      <div class="container-fluid">
        <div class="row mb-2">
          <div class="col-sm-6">
            <h1>Branches</h1>
          </div>
        </div>
      </div><!-- /.container-fluid -->
    </section>

    <!-- Main content -->
    <section class="content">

      <!-- Default box -->
      <div class="card">
        <div class="card-header">
          <h3 class="card-title">View Branches</h3>
          <button type="button" class="btn btn-warning btn-flat" style="float:right" data-toggle="modal" data-target="#addbranchmodal" data-backdrop="static" data-keyboard="false">Add Branch</button>
        </div>
        <div class="card-body">

        <table class="table table-bordered" id="table" width="100%" >

            <thead>
                <tr>

                    <th>ID</th>
                    <th>Name</th>
                    <th>Email</th>
                    <th>Landline Number</th>
                    <th>Mobile Number</th>
                    <th>Address</th>
                    <th>Closing Date</th>
                    <th>Metal Types</th>
                    <th>Edit</th>
                    <th>Delete</th>
                </tr>
            </thead>

            <tbody>

            @foreach ($rows as $row)
                @php($rowbranch = $row['branch'])
                <tr>

                    <td><b>{{ $rowbranch->id }}<b></td>
                    <td>{{ $rowbranch->name }}</td>
                    <td>{{ $rowbranch->email }}</td>
                    <td>{{ $rowbranch->landline_number }}</td>
                    <td>{{ $rowbranch->mobile_number }}</td>
                    <td>{!! $rowbranch->address !!}</td>
                    <td>{{ \App\Support\ClosingDate::dayMonth($rowbranch->closing_date) }}</td>
                    <td>{{ implode(', ', \App\Support\Metal::options($rowbranch->id)) }}</td>
                    <td>
                    <button type="button" id="{{ $rowbranch->id }}"   class="btn btn-warning btneditviewbranch" style="width:100%"><i  style="color:#ffffff" class="fas fa-edit"></i></button>
                    </td>
                    <td @if ($row['inuse']) title="{{ $row['inuse'] }}" @endif>
                    <button type="button" id="{{ $rowbranch->id }}"   class="btn btn-danger btndeleteviewbranch" style="width:100%" {{ $row['disabled'] }}><i  style="color:#ffffff" class="far fa-window-close"></i></button>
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
        buttons: [
    { extend: 'copy', className: 'btn btn-primary glyphicon glyphicon-duplicate', exportOptions: {columns: [0,1,2,3,4,5,6,7]}, title : 'Branches' },
    { extend: 'csv', className: 'btn btn-primary glyphicon glyphicon-save-file', exportOptions: {columns: [0,1,2,3,4,5,6,7]}, title : 'Branches'  },
    { extend: 'excel', className: 'btn btn-primary glyphicon glyphicon-list-alt', exportOptions: {columns: [0,1,2,3,4,5,6,7]}, title : 'Branches' },
    { extend: 'pdf', className: 'btn btn-primary glyphicon glyphicon-file', exportOptions: {columns: [0,1,2,3,4,5,6,7]}, title : 'Branches'  },
    { extend: 'print', className: 'btn btn-primary glyphicon glyphicon-print', exportOptions: {columns: [0,1,2,3,4,5,6,7]}, title : 'Branches'  }
]
    });

    $('#table').on('click','.btneditviewbranch', function() {

                var ptype = 6;
                var pid = $(this).attr("id");


                $.ajax({

                          url:"{{ url('/ajax/ajaxedit') }}",
                          method:"get",
                          data:{id:pid,type:ptype},
                          success:function(data){
                            $('#editbranchid').val(data['id']);
                            $('#nameeditbranch').val(data['name']);
                            $('#emaileditbranch').val(data['email']);
                            $('#landlinenumbereditbranch').val(data['landline_number']);
                            $('#mobilenumbereditbranch').val(data['mobile_number']);
                            $('#addresseditbranch').val(data['address']);
                            $('#emirateeditbranch').val(data['emirate'] || '');
                            $('#closingdateeditbranch').val(data['closing_date'] ? data['closing_date'].split('-').reverse().join('/') : ''); // stored MM-DD -> dd/mm
                            $('#closingpasswordeditbranch').val('');
                            $('#metaltypeseditbranch')[0].selectize.setValue((data['metal_types'] || []).map(String)); // metal types (new)


                          }

                    })

                    $('#editbranchmodal').modal({
                backdrop: 'static',
                keyboard: false
            });
    });

    $('#table').on('click','.btndeleteviewbranch', function() {


                    var ptype = 6;
                    var ptdh = $(this);
                    var pid = $(this).attr("id");

                                swal({
                            title: "Are you sure?",
                            text: "Once deleted, you will not be able to recover the branch !",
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
