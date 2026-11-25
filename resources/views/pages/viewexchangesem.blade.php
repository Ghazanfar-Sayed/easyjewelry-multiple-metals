{{-- Port of viewexchangesem.php --}}
@extends('layouts.app')

@push('head')
<script>
    function modalselectpartymetalexchangeshow(id){
        $('#metalexchangeidselectparty').val(id);
        var ptype = 166;
        var pid = id;

        $.ajax({
            url: "{{ url('/ajax/ajaxedit') }}",
            method: "get",
            data: {id: pid, type: ptype},
            success: function(data){
                console.log(data);
                $('#partymetalexchange').data('selectize').setValue(data['party'], false);
            }
        });

        $('#selectpartymetalexchangemodal').modal('show');
        return false;
    }
</script>
@endpush

@section('content')
  <!-- Content Wrapper. Contains page content -->
  <div class="content-wrapper">
    <!-- Content Header (Page header) -->
    <section class="content-header">
      <div class="container-fluid">
        <div class="row mb-2">
          <div class="col-sm-6">
            <h1>Metal Exchanges</h1>
          </div>
        </div>
      </div><!-- /.container-fluid -->
    </section>

    <!-- Main content -->
    <section class="content">

      <!-- Default box -->
      <div class="card">
        <div class="card-header" style="background-color: #d1ecf1;">
          <h3 class="card-title" style="color: #0c5460; font-weight: bold;">View Exchanges</h3>
          <a type="button" class="btn btn-warning btn-flat" style="float:right" href="{{ url('/exchangemetal'.$branchgetid) }}">Exchange Metal</a>
        </div>
        <div class="card-body">

        @include('pages.partials.metal-list-filter', ['metals' => $metals, 'metal' => $metal])

        <table class="table table-bordered" id="table" width="100%" >

            <thead>
                <tr>
                    <th>Date</th>
                    <th>Exchange ID</th>
                    <th>Memo</th>
                    @if ($metals)
                    <th>Metal</th>
                    @endif
                    <th>Out G.Weight (g)</th>
                    <th>In G.Weight (g)</th>
                    <th>Out P.Weight (g)</th>
                    <th>In P.Weight (g)</th>
                    <th style="background-color: #f2d6d8; color: #58151c;">Pure in/out difference</th>
                    <th>Barcoding Status</th>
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
                @php($rowexchange = $r['row'])
                @php($rowmetalexchangedetailsout = $r['out'])
                @php($rowmetalexchangedetailsin = $r['in'])
                <tr>
                    <td data-sort="{{ strtotime((string) $rowexchange->date) }}"><font color="red"><b>{{ date("d/M/Y", strtotime((string) $rowexchange->date)) }}</b></font></td>
                    <td><b>{{ $rowexchange->id }}</b></td>
                    <td>{{ $rowexchange->memo }}</td>
                    @if ($r['split'])
                    {{-- several metals: each with its own weights and difference; ?metal=: that metal's part --}}
                    <td>{{ $r['split']['metal'] }}</td>
                    <td>{!! $r['split']['out_g'] !!}</td>
                    <td>{!! $r['split']['in_g'] !!}</td>
                    <td>{!! $r['split']['out_p'] !!}</td>
                    <td><a onclick="modalselectpartymetalexchangeshow({{ $rowexchange->id }});">{!! $r['split']['in_p'] !!}</a></td>
                    <td data-sort="{{ $r['pure_diff'] }}" {!! $r['td_style'] !!}>@if ($r['split']['diff'] !== null){!! $r['split']['diff'] !!}@else{{ $r['diff_content'] }}@endif</td>
                    @else
                    <td>{{ number_format((float) ($rowmetalexchangedetailsout->tgweightout ?? 0), $weight_accuracy) }} <b>g</b></td>
                    <td>{{ number_format((float) ($rowmetalexchangedetailsin->tgweightin ?? 0), $weight_accuracy) }} <b>g</b></td>
                    <td>{{ number_format((float) ($rowmetalexchangedetailsout->tpweightout ?? 0), $weight_accuracy) }} <b>g</b></td>
                    <td>{{ number_format((float) ($rowmetalexchangedetailsin->tpweightin ?? 0), $weight_accuracy) }} <a onclick="modalselectpartymetalexchangeshow({{ $rowexchange->id }});"><b>g</b></a></td>
                    <td data-sort="{{ $r['pure_diff'] }}" {!! $r['td_style'] !!}>{{ $r['diff_content'] }}</td>
                    @endif
                    <td>{!! $r['status'] !!} <a type="button" href="{{ url('/barcodeitemsshow?type='.$type.'&id='.$rowexchange->id) }}" class="btn btn-primary btn-sm" style="float:right"><i style="color:#ffffff" class="fas fa-eye"></i></a></td>
                    <td>{{ fetchusername($rowexchange->creator) }}</td>
                    <td><b>{{ fetchbranchname($rowexchange->branch) }}</b></td>
                    <td data-sort="{{ ! empty($rowexchange->created_at) ? strtotime($rowexchange->created_at) : 0 }}">@if (! empty($rowexchange->created_at) && $rowexchange->created_at != '0000-00-00 00:00:00'){{ date("d/M/Y h:i A", strtotime($rowexchange->created_at)) }}@endif</td>
                    <td data-sort="{{ $r['has_edited'] ? strtotime($r['edited_at']) : 0 }}">@if ($r['has_edited']){{ date("d/M/Y h:i A", strtotime($r['edited_at'])) }}@endif</td>
                    <td>
                    <a type="button" href="{{ url('/viewexchangemetal?id='.$rowexchange->id) }}" class="btn btn-primary btnviewviewexchange" style="width:100%"><i style="color:#ffffff" class="fas fa-eye"></i></a>
                    @if ($role == 1)
                    <a type="button" href="{{ url('/exchangemetalaudit?exchange='.$rowexchange->id) }}" class="btn btn-info mt-1" style="width:100%" title="Audit Log"><i style="color:#ffffff" class="fas fa-history"></i></a>
                    @endif
                    </td>
                    <td>
                    <a type="button" href="{{ url('/editexchangemetal?id='.$rowexchange->id) }}" class="btn btn-warning btneditviewexchange" style="width:100%" {{ $r['disabled'] }}><i style="color:#ffffff" class="fas fa-edit"></i></a>
                    </td>
                    <td>
                    <button type="button" id="{{ $rowexchange->id }}" class="btn btn-danger btndeleteviewexchange" style="width:100%" {{ $r['disabled'] }}><i style="color:#ffffff" class="far fa-window-close"></i></button>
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
    var metalcolumn = {{ $metals ? 1 : 0 }};
    var exportcolumns = @json(range(0, $metals ? 13 : 12));
    var table = $('#table').DataTable( {
        "scrollX": true,
        "pageLength": 100,
        "lengthMenu": [[10, 25, 50, 100, 250, -1], [10, 25, 50, 100, 250, "All"]],
        // Sorts by Edited DESC first, then Created DESC, then Date DESC (one more column with the Metal column)
        "order": [[ 12 + metalcolumn, "desc" ], [ 11 + metalcolumn, "desc" ], [ 0, "desc" ]],
        dom: 'Bfrtip',
        buttons: [
            { extend: 'copy', className: 'btn btn-primary glyphicon glyphicon-duplicate', exportOptions: {columns: exportcolumns}, title: 'Metal Exchanges' },
            { extend: 'csv', className: 'btn btn-primary glyphicon glyphicon-save-file', exportOptions: {columns: exportcolumns}, title: 'Metal Exchanges' },
            { extend: 'excel', className: 'btn btn-primary glyphicon glyphicon-list-alt', exportOptions: {columns: exportcolumns}, title: 'Metal Exchanges' },
            { extend: 'pdf', className: 'btn btn-primary glyphicon glyphicon-file', exportOptions: {columns: exportcolumns}, title: 'Metal Exchanges' },
            { extend: 'print', className: 'btn btn-primary glyphicon glyphicon-print', exportOptions: {columns: exportcolumns}, title: 'Metal Exchanges' }
        ]
    });

    $('#table').on('click','.btndeleteviewexchange', function() {
        var ptype = 17;
        var ptdh = $(this);
        var pid = $(this).attr("id");

        swal({
            title: "Are you sure?",
            text: "Once deleted, you will not be able to recover the exchange !",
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
