{{-- Port of viewfixings.php --}}
@extends('layouts.app')

@section('content')
  <!-- Content Wrapper. Contains page content -->
  <div class="content-wrapper">
    <!-- Content Header (Page header) -->
    <section class="content-header">
      <div class="container-fluid">
        <div class="row mb-2">
          <div class="col-sm-6">
            <h1>Metal Fixings</h1>
          </div>
        </div>
      </div><!-- /.container-fluid -->
    </section>

    <!-- Main content -->
    <section class="content">

      <!-- Default box -->
      <div class="card">
        <div class="card-header">
          <h3 class="card-title">View Fixings</h3>
          <a type="button" class="btn btn-warning btn-flat" style="float:right" href="{{ url('/fixmetal'.$branchgetid) }}">Fix Metal</a>
        </div>
        <div class="card-body">

        <table class="table table-bordered" id="table" width="100%" >

            <thead>
                <tr>
                    <th>Date</th>
                    <th>Fixing ID</th>
                    <th>Fixing Type</th>
                    <th>Fixing Ref</th>
                    <th>Party Name</th>
                    <th>Memo</th>
                    <th>P.Weight</th>
                    <th>Amount</th>
                    <th>Creator</th>
                    <th>Branch</th>
                    <th>Created</th>
                    <th>Edited</th>
                    <th>View</th>
                    <th>Edit</th>
                    <th>Delete</th>
                </tr>
            </thead>

            <tbody>

            @foreach ($rows as $r)
                @php($rowfixmetal = $r['fix'])
                <tr>
                    <td data-sort="{{ strtotime($rowfixmetal->date) }}"><font color="red"><b>{{ date("d/M/Y", strtotime($rowfixmetal->date)) }}</b></font></td>
                    <td><b>{{ $rowfixmetal->id }}</b></td>
                    <td>{{ $r['type'] }}</td>
                    <td>{{ $rowfixmetal->fixingrefnumber }}</td>
                    <td>{{ $r['partyname'] }}</td>
                    <td>{{ $rowfixmetal->memo }}</td>
                    <td>{{ number_format((float) $rowfixmetal->pweight, $amount_accuracy) }} <b>g</b></td>
                    <td>{{ number_format((float) $rowfixmetal->amount, $amount_accuracy) }} <b>{{ $r['currencyabb'] }}</b></td>
                    <td>{{ $r['creator'] }}</td>
                    <td><b>{{ $r['branchname'] }}</b></td>

                    {{-- Created Date (created_at) --}}
                    <td>{{ $r['created'] }}</td>

                    {{-- Edited Date (edited_at) with raw timestamp data-sort --}}
                    <td data-sort="{{ $r['edited_sort'] }}">{{ $r['edited'] }}</td>

                    {{-- Action Buttons --}}
                    <td>
                    <a type="button" href="{{ url('/viewfixing?id='.$rowfixmetal->id) }}" class="btn btn-primary btnviewviewfixing" style="width:100%"><i style="color:#ffffff" class="fas fa-eye"></i></a>
                    @if ($role == 1)
                    <a type="button" href="{{ url('/fixmetalaudit?fixing='.$rowfixmetal->id) }}" class="btn btn-info mt-1" style="width:100%" title="Audit Log"><i style="color:#ffffff" class="fas fa-history"></i></a>
                    @endif
                    </td>
                    <td>
                    <a type="button" href="{{ url('/editfixing?id='.$rowfixmetal->id) }}" class="btn btn-warning btneditviewfixing" style="width:100%"><i style="color:#ffffff" class="fas fa-edit"></i></a>
                    </td>
                    <td>
                    <button type="button" id="{{ $rowfixmetal->id }}" class="btn btn-danger btndeleteviewfixing" style="width:100%" {{ $r['disabled'] }}><i style="color:#ffffff" class="far fa-window-close"></i></button>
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
        "order": [[ 11, "desc" ]], // Sorts by Edited date (index 11) newest first
        dom: 'Bfrtip',
        buttons: [
            { extend: 'copy', className: 'btn btn-primary glyphicon glyphicon-duplicate', exportOptions: {columns: [0,1,2,3,4,5,6,7,8,9,10,11]}, title: 'Metal Fixings' },
            { extend: 'csv', className: 'btn btn-primary glyphicon glyphicon-save-file', exportOptions: {columns: [0,1,2,3,4,5,6,7,8,9,10,11]}, title: 'Metal Fixings' },
            { extend: 'excel', className: 'btn btn-primary glyphicon glyphicon-list-alt', exportOptions: {columns: [0,1,2,3,4,5,6,7,8,9,10,11]}, title: 'Metal Fixings' },
            { extend: 'pdf', className: 'btn btn-primary glyphicon glyphicon-file', exportOptions: {columns: [0,1,2,3,4,5,6,7,8,9,10,11]}, title: 'Metal Fixings' },
            { extend: 'print', className: 'btn btn-primary glyphicon glyphicon-print', exportOptions: {columns: [0,1,2,3,4,5,6,7,8,9,10,11]}, title: 'Metal Fixings' }
        ]
    });

    $('#table').on('click','.btndeleteviewfixing', function() {
        var ptype = 19;
        var ptdh = $(this);
        var pid = $(this).attr("id");

        swal({
            title: "Are you sure?",
            text: "Once deleted, you will not be able to recover the fixing !",
            icon: "warning",
            buttons: true,
            dangerMode: true,
        })
        .then((willDelete) => {
            if (willDelete) {
                $.ajax({
                    url: '{{ url('/ajax/ajaxdelete') }}',
                    type: 'post',
                    data: {id: pid, type: ptype},
                    success: function(data){
                        location.reload();
                    }
                });
            }
        });
    });
});
</script>
@endpush
