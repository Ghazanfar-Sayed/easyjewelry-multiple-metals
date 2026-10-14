{{-- Port of viewreminders.php --}}
@extends('layouts.app')

@section('content')
  <!-- Content Wrapper. Contains page content -->
  <div class="content-wrapper">
    <!-- Content Header (Page header) -->
    <section class="content-header">
      <div class="container-fluid">
        <div class="row mb-2">
          <div class="col-sm-6">
            <h1>Reminders</h1>
          </div>
        </div>
      </div><!-- /.container-fluid -->
    </section>

    <!-- Main content -->
    <section class="content">

      <!-- Default box -->
      <div class="card">
        <div class="card-header">
          <h3 class="card-title">View Reminders</h3>
          <button type="button" class="btn btn-warning btn-flat" style="float:right" data-toggle="modal" data-target="#addremindermodal">Add Reminder</button>
          <div class="card-tools">
            <button type="button" class="btn btn-tool" data-card-widget="collapse" title="Collapse">
              <i class="fas fa-minus"></i>
            </button>
            <button type="button" class="btn btn-tool" data-card-widget="remove" title="Remove">
              <i class="fas fa-times"></i>
            </button>
          </div>
        </div>
        <div class="card-body">

        <table class="table table-bordered" id="table" width="100%" >

            <thead>
                <tr>
                   <th>Remaining Day(s)</th>
                    <th>ID</th>
                    <th>Date</th>
                    <th>Memo</th>
                    <th>Creator</th>
                    <th>Edit</th>
                    <th>Delete</th>
                </tr>
            </thead>

            <tbody>

            @php($disabled = '')
            @foreach ($rows as $row)
                @php($rowreminder = $row['reminder'])
                <tr>
                  {{-- Remaining days cell --}}
                  <td data-sort='{{ $row['diff'] }}' style='color:{{ $row['color'] }}; font-weight:bold;'>{{ $row['text'] }}</td>

                    <td><b>{{ $rowreminder->id }}<b></td>
                    <td>{{ $rowreminder->date }}</td>


                    <td>{!! $rowreminder->memo !!}</td>
                    <td><b>{{ fetchusername($rowreminder->creator) }}</b></br>{{ date('d/m/Y h:i A', strtotime((string) $rowreminder->created_at)) }}</td>
                    <td>
                    <button type="button" id="{{ $rowreminder->id }}"  class="btn btn-warning btneditviewreminder" style="width:100%"><i  style="color:#ffffff" class="fas fa-edit"></i></button>
                    </td>
                    <td>
                    <button type="button" id="{{ $rowreminder->id }}"  class="btn btn-danger btndeleteviewreminder" style="width:100%" {{ $disabled }}><i  style="color:#ffffff" class="far fa-window-close"></i></button>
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
        "order": [0,'asc'],

        buttons: [
    { extend: 'copy', className: 'btn btn-primary glyphicon glyphicon-duplicate', exportOptions: {columns: [0,1,2,3]}, title: 'Reminders'  },
    { extend: 'csv', className: 'btn btn-primary glyphicon glyphicon-save-file', exportOptions: {columns: [0,1,2,3]}, title: 'Reminders' },
    { extend: 'excel', className: 'btn btn-primary glyphicon glyphicon-list-alt', exportOptions: {columns: [0,1,2,3]}, title: 'Reminders'},
    { extend: 'pdf', className: 'btn btn-primary glyphicon glyphicon-file', exportOptions: {columns: [0,1,2,3]}, title: 'Reminders' },
    { extend: 'print', className: 'btn btn-primary glyphicon glyphicon-print', exportOptions: {columns: [0,1,2,3]}, title: 'Reminders' }
]
    });



    $('#table').on('click', '.btneditviewreminder', function() {

                var pid = $(this).attr("id");

                $.ajax({
                          url:"{{ url('/ajax/ajaxedit') }}",
                          method:"get",
                          data:{id:pid,type:38},
                          success:function(data){
                            if (!data) { return; }
                            var d = String(data['date']).split('-');
                            $('#editreminderid').val(data['id']);
                            $('#dateeditreminder').datepicker('setDate', new Date(d[0], d[1] - 1, d[2]));
                            $('#memoeditreminder').val(data['memo']);
                          }
                    });

                $('#editremindermodal').modal({
                    backdrop: 'static',
                    keyboard: false
                });
    });

    $('#table').on('click', '.btndeleteviewreminder', function(){


                    var ptype = 38;
                    var ptdh = $(this);
                    var pid = $(this).attr("id");

                                swal({
                            title: "Are you sure?",
                            text: "Once deleted, you will not be able to recover the reminder !",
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
