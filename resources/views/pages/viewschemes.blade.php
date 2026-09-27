{{-- Port of viewschemes.php --}}
@extends('layouts.app')

@section('content')
  <!-- Content Wrapper. Contains page content -->
  <div class="content-wrapper">
    <!-- Content Header (Page header) -->
    <section class="content-header">
      <div class="container-fluid">
        <div class="row mb-2">
          <div class="col-sm-6">
            <h1>Schemes</h1>
          </div>
        </div>
      </div><!-- /.container-fluid -->
    </section>

    <!-- Main content -->
    <section class="content">

      <!-- Default box -->
      <div class="card">
        <div class="card-header">
          <h3 class="card-title">View Schemes</h3>
          <a type="button" class="btn btn-warning btn-flat" style="float:right" href="{{ url('/createscheme'.$branchgetid) }}">Create Scheme</a>
        </div>
        <div class="card-body">

        <table class="table table-bordered" id="table" width="100%" >

            <thead>
                <tr>
                    <th>Name</th>
                    <th>Start Date</th>
                    <th>Period</th>
                    <th>Amount</th>
                    <th>Max Participants</th>
                    <th>Status</th>
                    <th>Participants</th>
                    <th>Total Running Amount</th>
                    <th>Delete</th>

                </tr>
            </thead>

            <tbody>

            @foreach ($rows as $row)
                @php($rowscheme = $row['scheme'])
                <tr>

                    <td><b>{{ $rowscheme->name }}<b></td>
                    <td data-sort="{{ strtotime($rowscheme->startdate) }}"><b>{{ date('d/M/Y', strtotime($rowscheme->startdate)) }}<b></td>
                    <td>{{ $rowscheme->period }} <b>Month(s)</b></td>
                    <td>{{ number_format((float) $rowscheme->amount, $amount_accuracy) }} <b>{{ $currencyabb }}</b></td>
                    <td>{{ $rowscheme->maxparticipants }} <b>People</b></td>
                    <td>{!! $row['status'] !!}</td>
                    <td>{{ $row['participants'] }} <b>People </b> <a type="button" href="{{ url('/schemeparticipants?id='.$rowscheme->id) }}" class="btn btn-primary " ><i  style="color:#ffffff" class="fas fa-eye"></i></a></td>
                    <td>{{ number_format($row['schemeamount'], $amount_accuracy) }} <b>{{ $currencyabb }}</b></td>

                    <td>
                    <button type="button" id="{{ $rowscheme->id }}"  class="btn btn-danger btndeleteviewscheme" style="width:100%" {{ $row['disabled'] }}><i  style="color:#ffffff" class="far fa-window-close"></i></button>
                    </td>

                </tr>
            @endforeach

            </tbody>

            <tfoot>
              <th colspan="7"></th>
              <th>{{ number_format($totalschemesamount, $amount_accuracy) }} <b>{{ $currencyabb }}</b></th>
              <th></th>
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
        "order": [1,'desc'],
        dom: 'Bfrtip',
        buttons: [
    { extend: 'copy', className: 'btn btn-primary glyphicon glyphicon-duplicate', exportOptions: {columns: [0,1,2,3,4,5,6]}, title : 'Schemes'  },
    { extend: 'csv', className: 'btn btn-primary glyphicon glyphicon-save-file', exportOptions: {columns: [0,1,2,3,4,5,6]}, title : 'Schemes'  },
    { extend: 'excel', className: 'btn btn-primary glyphicon glyphicon-list-alt', exportOptions: {columns: [0,1,2,3,4,5,6]}, title : 'Schemes' },
    { extend: 'pdf', className: 'btn btn-primary glyphicon glyphicon-file', exportOptions: {columns: [0,1,2,3,4,5,6]}, title : 'Schemes'  },
    { extend: 'print', className: 'btn btn-primary glyphicon glyphicon-print', exportOptions: {columns: [0,1,2,3,4,5,6]}, title : 'Schemes'  }
]
    });

    $('#table').on('click','.btndeleteviewscheme', function() {

          var ptype = 26;
          var ptdh = $(this);
          var pid = $(this).attr("id");

                      swal({
                  title: "Are you sure?",
                  text: "Once deleted, you will not be able to recover the scheme !",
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
