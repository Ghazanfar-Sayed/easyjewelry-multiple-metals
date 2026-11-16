{{-- Port of viewjournals.php --}}
@extends('layouts.app')

@section('content')
  <!-- Content Wrapper. Contains page content -->
  <div class="content-wrapper">
    <!-- Content Header (Page header) -->
    <section class="content-header">
      <div class="container-fluid">
        <div class="row mb-2">
          <div class="col-sm-6">
            <h1>Journals</h1>
          </div>
        </div>
      </div><!-- /.container-fluid -->
    </section>

    <!-- Main content -->
    <section class="content">

      <!-- Default box -->
      <div class="card">
        <div class="card-header">

          <h3 class="card-title">View Journals</h3>
          <a type="button" class="btn btn-warning btn-flat" style="float:right" href="{{ url('/enterjournal') }}">Enter Journal</a>
        </div>
        <div class="card-body">

        <table class="table table-bordered" id="table" width="100%" >

            <thead>
                <tr>
                    <th>Date</th>
                    <th>Journal ID</th>
                    <th>From</th>
                    <th>To</th>
                    <th>Memo</th>
                    <th>Amount</th>
                    <th>Creator</th>
                    <th>Editor</th>
                    <th>Branch</th>

                    <th>View</th>
                    <th>Edit</th>
                    <th>Delete</th>
                </tr>
            </thead>

            <tbody>

            @foreach ($rows as $row)
                @php($rowjournal = $row['journal'])
                <tr>
                    <td data-sort="{{ $row['datesort'] }}"><font color="red"><b>{{ $row['datefmt'] }}<b></font></td>
                    <td><b>{{ $rowjournal->id }}</b></td>
                    <td>{!! $row['from_account'] !!}</td>
                    <td>{!! $row['to_account'] !!}</td>
                    <td>{{ $rowjournal->memo }}</td>
                    <td>{{ number_format((float) $rowjournal->amount, $amount_accuracy) }} <b>{{ fetchcurrencyabb($rowjournal->currency) }}</b></td>
                    <td><b>{{ fetchusername($rowjournal->creator) }}</b></br>{{ $row['createdfmt'] }}</td>
                    <td>{!! $row['editorhtml'] !!}</td>
                    <td><b>{{ fetchbranchname($rowjournal->branch) }}</b></td>


                    <td>
                            <a type="button" href="{{ url('/viewjournal?id='.$rowjournal->id) }}"   class="btn btn-primary btnviewviewjournal" style="width:100%" {{ $row['disabled'] }}><i  style="color:#ffffff" class="fas fa-eye"></i></a>
                            @if ($role == 1)
                            <a type="button" href="{{ url('/journalaudit?journal='.$rowjournal->id) }}" class="btn btn-info mt-1" style="width:100%" title="Audit Log"><i style="color:#ffffff" class="fas fa-history"></i></a>
                            @endif
                            </td>
                    @if ($row['ct_year'])
                    {{-- the Corporate Tax provision: changed only from the Corporate Tax page --}}
                    <td>
                            <a href="{{ \App\Services\CorporateTaxService::lockUrl($row['ct_year']) }}" class="badge badge-secondary" style="white-space:normal" title="{{ \App\Services\CorporateTaxService::lockMessage($row['ct_year']) }}"><i class="fas fa-lock"></i> {{ \App\Services\CorporateTaxService::lockBadge($row['ct_year']) }}</a>
                            </td>
                    <td></td>
                    @else
                    <td>
                            <a type="button" href="{{ url('/editjournal?id='.$rowjournal->id) }}"   class="btn btn-warning btneditviewjournal" style="width:100%" {{ $row['disabled'] }}><i  style="color:#ffffff" class="fas fa-edit"></i></a>
                            </td>
                    <td>
                            <button type="button" id="{{ $rowjournal->id }}"  class="btn btn-danger btndeleteviewjournal" style="width:100%" {{ $row['disabled'] }}><i  style="color:#ffffff" class="far fa-window-close"></i></button>
                            </td>
                    @endif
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
        "order": [0,'desc'],
        buttons: [
    { extend: 'copy', className: 'btn btn-primary glyphicon glyphicon-duplicate', exportOptions: {columns: [0,1,2,3,4,5,6,7,8]}, title: 'Journals'  },
    { extend: 'csv', className: 'btn btn-primary glyphicon glyphicon-save-file', exportOptions: {columns: [0,1,2,3,4,5,6,7,8]},title: 'Journals'  },
    { extend: 'excel', className: 'btn btn-primary glyphicon glyphicon-list-alt', exportOptions: {columns: [0,1,2,3,4,5,6,7,8]}, title: 'Journals' },
    { extend: 'pdf', className: 'btn btn-primary glyphicon glyphicon-file', exportOptions: {columns: [0,1,2,3,4,5,6,7,8]}, title: 'Journals'  },
    { extend: 'print', className: 'btn btn-primary glyphicon glyphicon-print', exportOptions: {columns: [0,1,2,3,4,5,6,7,8]}, title: 'Journals'  }
]
    });


    $('#table').on('click','.btndeleteviewjournal', function() {

                    var ptype = 37;
                    var ptdh = $(this);
                    var pid = $(this).attr("id");

                                swal({
                            title: "Are you sure?",
                            text: "Once deleted, you will not be able to recover the journal !",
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
