{{-- Port of viewopeningsm.php --}}
@extends('layouts.app')

@section('content')
  <!-- Content Wrapper. Contains page content -->
  <div class="content-wrapper">
    <!-- Content Header (Page header) -->
    <section class="content-header">
      <div class="container-fluid">
        <div class="row mb-2">
          <div class="col-sm-6">
            <h1>Metal Openings</h1>
          </div>
        </div>
      </div><!-- /.container-fluid -->
    </section>

    <!-- Main content -->
    <section class="content">

      <!-- Default box -->
      <div class="card">
        <div class="card-header">
          <h3 class="card-title">View Openings</h3>
          <a type="button" class="btn btn-warning btn-flat" style="float:right" href="{{ url('/openmetal'.$branchgetid) }}">Open Metal</a>
        </div>
        <div class="card-body">

        <table class="table table-bordered" id="table" width="100%" >

            <thead>
                <tr>
                    <th>Date</th>
                    <th>Opening ID</th>
                    <th>From</th>
                    <th>Total Quantity</th>
                    <th>Total G.Weight</th>
                    <th>Total P.Weight</th>
                    <th>Total Making</th>
                    <th>Barcoding Status</th>
                    <th>Creator</th>
                    <th>Branch</th>
                    <th>View</th>
                    <th>Edit</th>
                    <th>Delete</th>
                </tr>
            </thead>

            <tbody>

            @foreach ($rows as $r)
                @php($rowopening = $r['opening'])
                <tr>
                    <td data-sort="{{ strtotime($rowopening->date) }}"><font color="red"><b>{{ date("d/M/Y", strtotime($rowopening->date)) }}<b></font></td>
                    <td><b>{{ $rowopening->id }}<b></td>
                    <td>{{ \App\Models\Party::nameOf($rowopening->from_party) }}</td>
                    <td>{{ $rowopening->totalquantity }} <b>Pc(s)</b></td>
                    <td>{{ number_format((float) $rowopening->totalgweight, $weight_accuracy) }} <b>g</b></td>
                    <td>{{ number_format((float) $rowopening->totalpweight, $weight_accuracy) }} <b>g</b></td>
                    <td>{{ number_format((float) $rowopening->totalmaking, $amount_accuracy) }} <b>{{ fetchcurrencyabb(1) }}</b></td>

                    <td>{!! $r['status'] !!} <a type="button" href="{{ url('/barcodeitemsshow?type='.$type.'&id='.$rowopening->id) }}" class="btn btn-primary btn-sm" style="float:right"><i  style="color:#ffffff" class="fas fa-eye"></i></a></td>
                    <td>{{ $r['creator'] }}</td>
                    <td><b>{{ $r['branchname'] }}</b></td>
                    <td>
                    <a type="button" href="{{ url('/viewopening?id='.$rowopening->id) }}"    class="btn btn-primary btnviewviewopening" style="width:100%" ><i  style="color:#ffffff" class="fas fa-eye"></i></a>
                    @if ($role == 1)
                    <a type="button" href="{{ url('/metalopeningaudit?opening='.$rowopening->id) }}" class="btn btn-info mt-1" style="width:100%" title="Audit Log"><i style="color:#ffffff" class="fas fa-history"></i></a>
                    @endif
                    </td>
                    <td>
                    <a type="button" href="{{ url('/editopening?id='.$rowopening->id) }}"    class="btn btn-warning btneditviewopening" style="width:100%" {{ $r['editdisabled'] }}><i  style="color:#ffffff" class="fas fa-edit"></i></a>
                    </td>
                    <td>
                    <button type="button" id="{{ $rowopening->id }}"  class="btn btn-danger btndeleteviewopening" style="width:100%" {{ $r['disabled'] }}><i  style="color:#ffffff" class="far fa-window-close"></i></button>
                    </td>
                </tr>
            @endforeach

            </tbody>

            <tfoot>
              <tr>
                <th colspan="3"></th>
                <th>{{ $totalquantiy }} <b>PC(s)</b></th>
                <th>{{ number_format((float) $totalgweight, $weight_accuracy) }} <b>g</b></th>
                <th>{{ number_format((float) $totalpweight, $weight_accuracy) }} <b>g</b></th>
                <th>{{ number_format((float) $totalmaking, $amount_accuracy) }} <b>{{ fetchcurrencyabb(1) }}</b></th>
                <th colspan="6"></th>
              </tr>
            </tfoot>

        </table>

        <table id="tablebykarat" class="table table-bordered" width="100%" style="margin-top:50px">
  <thead>
        <tr>
            <th>Karat</th>
            <th>Total Weight</th>
            <th>Total Making</th>
        </tr>
    </thead>
    <tbody>
        @foreach ($karat_totals as $karat => $totals)
            @if ($totals['gweight'] > 0 || $totals['ptotalmaking'] > 0)
            <tr>
                <td>{{ $karat }} K</td>
                <td>{{ number_format($totals['gweight'], $weight_accuracy) }} <b>g</b></td>
                <td>{{ number_format($totals['ptotalmaking'], $amount_accuracy) }} <b>{{ fetchcurrencyabb(1) }}</b></td>
            </tr>
            @endif
        @endforeach
    </tbody>
    <tfoot>
        <tr>
            <th>Total</th>
            <th>{{ number_format(array_sum(array_column($karat_totals, 'gweight')), $weight_accuracy) }} <b>g</b></th>
            <th>{{ number_format(array_sum(array_column($karat_totals, 'ptotalmaking')), $amount_accuracy) }} <b>{{ fetchcurrencyabb(1) }}</b></th>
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
        "order": [[0,'desc'], [1,'desc'] ],

        dom: 'Bfrtip',
        buttons: [
    { extend: 'copy', className: 'btn btn-primary glyphicon glyphicon-duplicate', footer: true, exportOptions: {columns: [0,1,2,3,4,5,6,7,8,9]}, title : 'Metal Openings' },
    { extend: 'csv', className: 'btn btn-primary glyphicon glyphicon-save-file', footer: true, exportOptions: {columns: [0,1,2,3,4,5,6,7,8,9]}, title : 'Metal Openings'  },
    { extend: 'excel', className: 'btn btn-primary glyphicon glyphicon-list-alt', footer: true, exportOptions: {columns: [0,1,2,3,4,5,6,7,8,9]}, title : 'Metal Openings' },
    { extend: 'pdf', className: 'btn btn-primary glyphicon glyphicon-file', footer: true , exportOptions: {columns: [0,1,2,3,4,5,6,7,8,9]}, title : 'Metal Openings'  },
    { extend: 'print', className: 'btn btn-primary glyphicon glyphicon-print', footer: true , exportOptions: {columns: [0,1,2,3,4,5,6,7,8,9]}, title : 'Metal Openings'  }
]
    });


       var table = $('#tablebykarat').DataTable( {
        "sorting": false,
        "paging": false,
        "searching": false


    });
    $('#table').on('click','.btndeleteviewopening', function() {

                    var ptype = 14;
                    var ptdh = $(this);
                    var pid = $(this).attr("id");

                                swal({
                            title: "Are you sure?",
                            text: "Once deleted, you will not be able to recover the opening !",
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
