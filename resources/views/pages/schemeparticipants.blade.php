{{-- Port of schemeparticipants.php --}}
@extends('layouts.app')

@section('content')
  <!-- Content Wrapper. Contains page content -->
  <div class="content-wrapper">
    <!-- Content Header (Page header) -->
    <section class="content-header">
      <div class="container-fluid">
        <div class="row mb-2">
          <div class="col-sm-6">
            <h1>Scheme Participants</h1>
          </div>
        </div>
      </div><!-- /.container-fluid -->
    </section>

    <!-- Main content -->
    <section class="content">

      <!-- Default box -->
      <div class="card">
        <div class="card-header">
          <h3 class="card-title">View Schemes Participants</h3>
          <h3 class="card-title" style="float:right"><b>{{ $rowscheme->name.'        '.$participantcount.'/'.$rowscheme->maxparticipants }}</b></h3>
        </div>
        <div class="card-body">
        <div >
        <label>Add Participant</label>   <i class="fas fa-chevron-circle-right" style="color:red"></i>
                <div class="input-group">
                  <select  class="form-control addparticipantscheme"  name="addparticipantscheme" id="addparticipantscheme" autocomplete="off" @if ($participantcount >= (int) $rowscheme->maxparticipants) disabled @endif><option value="" disabled selected>Select Party</option>{!! fetchselectparty($rowscheme->branch, 0, 1) !!}</select>
                  <div class="input-group-append">
                    <span class="input-group-text"><i class="fas fa-user" style="color:black"></i></span>
                  </div>
          </div>
      </div>

      <br>
      <br>


        <table class="table table-bordered" id="table" width="100%" >

            <thead>
                <tr>
                    <th>ID</th>
                    <th>Party</th>
                    <th>Amount</th>
                    <th>Status</th>
                    <th>View</th>
                    <th>Delete</th>

                </tr>
            </thead>

            <tbody>

            @foreach ($rows as $row)
                @php($rowschemedetails = $row['details'])
                <tr>
                <td><b>{{ $rowschemedetails->count_id }}<b></td>

                <td><b>{{ fetchpartyname($rowschemedetails->party) }}<b></td>
                <td>{{ number_format($row['total'], $amount_accuracy) }} <b>{{ $currencyabb }}</b></td>
                <td>{!! $row['status'] !!}</td>
                <td> <a type="button" href="{{ url('/schemeparticipantdetail?id='.$id.'&party='.$rowschemedetails->party.'&participant='.$rowschemedetails->id) }}" class="btn btn-primary" ><i  style="color:#ffffff" class="fas fa-eye"></i></a></td>
                <td>
                <button type="button" id="{{ $rowschemedetails->id }}"  class="btn btn-danger btndeleteschemeparticipant" style="width:100%" {{ $row['disabled'] }} {{ $row['disabledsalesman'] }}><i  style="color:#ffffff" class="far fa-window-close"></i></button>
                </td>
                </tr>
            @endforeach

            </tbody>

            <tfoot>
              <th colspan="2"></th>
              <th>{{ number_format($totalamount, $amount_accuracy) }} <b>{{ $currencyabb }}</b></th>
              <th colspan="3"></th>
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

  $(".addparticipantscheme").selectize();


    var table = $('#table').DataTable( {
        "scrollX": true,
        "paging": false,
        dom: 'Bfrtip',
        buttons: [
    { extend: 'copy', className: 'btn btn-primary glyphicon glyphicon-duplicate', exportOptions: {columns: [0,1,2,3]}, title : '{{ $rowscheme->name }}'  },
    { extend: 'csv', className: 'btn btn-primary glyphicon glyphicon-save-file', exportOptions: {columns: [0,1,2,3]}, title : '{{ $rowscheme->name }}'  },
    { extend: 'excel', className: 'btn btn-primary glyphicon glyphicon-list-alt', exportOptions: {columns: [0,1,2,3]}, title : '{{ $rowscheme->name }}' },
    { extend: 'pdf', className: 'btn btn-primary glyphicon glyphicon-file', exportOptions: {columns: [0,1,2,3]}, title : '{{ $rowscheme->name }}'  },
    { extend: 'print', className: 'btn btn-primary glyphicon glyphicon-print', exportOptions: {columns: [0,1,2,3]}, title : '{{ $rowscheme->name }}'  }
]
    });

    $("#addparticipantscheme").on("change", function () {

    window.location = "{{ url('/schemeparticipantdetail') }}?party="+$(this).val()+"&id={{ $id }}";

  });


  $('#table').on('click','.btndeleteschemeparticipant', function() {

          var ptype = 27;
          var ptdh = $(this);
          var pid = $(this).attr("id");

                      swal({
                  title: "Are you sure?",
                  text: "Once deleted, you will not be able to recover the scheme participant !",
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
