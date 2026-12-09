{{-- List of Purchase Fixing vouchers (new, no legacy file; viewfixings' shape) --}}
@extends('layouts.app')

@section('content')
  <!-- Content Wrapper. Contains page content -->
  <div class="content-wrapper">
    <!-- Content Header (Page header) -->
    <section class="content-header">
      <div class="container-fluid">
        <div class="row mb-2">
          <div class="col-sm-6">
            <h1>Fixings &amp; Premium</h1>
          </div>
        </div>
      </div><!-- /.container-fluid -->
    </section>

    <!-- Main content -->
    <section class="content">

      <!-- Default box -->
      <div class="card">
        <div class="card-header">
          <h3 class="card-title">View Fixings &amp; Premium</h3>
          <a type="button" class="btn btn-warning btn-flat" style="float:right" href="{{ url('/purchasefixing'.$branchgetid) }}">Fixing &amp; Premium</a>
        </div>
        <div class="card-body">

        <div class="row mb-2">
          @if (count($metals) > 1)
          <div class="col-md-3">
            <select class="form-control" id="pfmetalfilter">
              <option value="">All metals</option>
              @foreach ($metals as $value => $label)
                <option value="{{ $value }}" @selected($metal === (int) $value)>{{ $label }}</option>
              @endforeach
            </select>
          </div>
          @endif
          <div class="col-md-3">
            <select class="form-control" id="pfpositionfilter">
              <option value="">Buy &amp; Sell</option>
              <option value="1" @selected($position === 1)>Buy (Currency to Metal)</option>
              <option value="2" @selected($position === 2)>Sell (Metal to Currency)</option>
            </select>
          </div>
        </div>

        <table class="table table-bordered" id="table" width="100%" >

            <thead>
                <tr>
                    <th>Date</th>
                    <th>Document No</th>
                    <th>Fixing Type</th>
                    <th>Position</th>
                    <th>Reference No</th>
                    <th>Supplier</th>
                    <th>Memo</th>
                    @if (count($metals) > 1)
                    <th>Metal</th>
                    @endif
                    <th>P.Weight</th>
                    <th>Total</th>
                    <th>Outstanding</th>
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
                @php($rowfixing = $r['fix'])
                <tr>
                    <td data-sort="{{ strtotime($rowfixing->date) }}"><font color="red"><b>{{ date("d/M/Y", strtotime($rowfixing->date)) }}</b></font></td>
                    <td><b>{{ $r['number'] }}</b></td>
                    <td>{{ $r['type'] }}</td>
                    <td><span class="badge {{ $r['position'] === 'Sell' ? 'badge-warning' : 'badge-success' }}">{{ $r['position'] }}</span></td>
                    <td>{{ $rowfixing->reference_number }}</td>
                    <td>{{ $r['partyname'] }}</td>
                    <td>{{ $rowfixing->memo }}</td>
                    @if (count($metals) > 1)
                    <td>{{ $r['metalname'] }}</td>
                    @endif
                    <td>{{ number_format((float) $rowfixing->pure_weight, (int) cfg('weight_accuracy')) }} <b>g</b></td>
                    <td>{{ number_format((float) $rowfixing->total, $amount_accuracy) }} <b>{{ $r['currencyabb'] }}</b></td>
                    <td>{{ number_format((float) $rowfixing->outstanding, $amount_accuracy) }} <b>{{ $r['currencyabb'] }}</b></td>
                    <td>{{ $r['creator'] }}</td>
                    <td><b>{{ $r['branchname'] }}</b></td>

                    {{-- Created Date (created_at) --}}
                    <td>{{ $r['created'] }}</td>

                    {{-- Edited Date (edited_at) with raw timestamp data-sort --}}
                    <td data-sort="{{ $r['edited_sort'] }}">{{ $r['edited'] }}</td>

                    {{-- Action Buttons --}}
                    <td>
                    <a type="button" href="{{ url('/viewpurchasefixing?id='.$rowfixing->id) }}" class="btn btn-primary btnviewviewpurchasefixing" style="width:100%"><i style="color:#ffffff" class="fas fa-eye"></i></a>
                    </td>
                    <td>
                    <a type="button" href="{{ url('/editpurchasefixing?id='.$rowfixing->id) }}" class="btn btn-warning btneditviewpurchasefixing" style="width:100%"><i style="color:#ffffff" class="fas fa-edit"></i></a>
                    </td>
                    <td>
                    <button type="button" id="{{ $rowfixing->id }}" class="btn btn-danger btndeleteviewpurchasefixing" style="width:100%" {{ $r['disabled'] }}><i style="color:#ffffff" class="far fa-window-close"></i></button>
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
    var metalcolumn = {{ count($metals) > 1 ? 1 : 0 }};
    var exportcolumns = @json(range(0, count($metals) > 1 ? 14 : 13));
    var table = $('#table').DataTable( {
        "scrollX": true,
        "order": [[ 13 + metalcolumn, "desc" ]], // Sorts by Edited date newest first
        dom: 'Bfrtip',
        buttons: [
            { extend: 'copy', className: 'btn btn-primary glyphicon glyphicon-duplicate', exportOptions: {columns: exportcolumns}, title: 'Fixings & Premium' },
            { extend: 'csv', className: 'btn btn-primary glyphicon glyphicon-save-file', exportOptions: {columns: exportcolumns}, title: 'Fixings & Premium' },
            { extend: 'excel', className: 'btn btn-primary glyphicon glyphicon-list-alt', exportOptions: {columns: exportcolumns}, title: 'Fixings & Premium' },
            { extend: 'pdf', className: 'btn btn-primary glyphicon glyphicon-file', exportOptions: {columns: exportcolumns}, title: 'Fixings & Premium' },
            { extend: 'print', className: 'btn btn-primary glyphicon glyphicon-print', exportOptions: {columns: exportcolumns}, title: 'Fixings & Premium' }
        ]
    });

    @if (count($metals) > 1)
    $('#pfmetalfilter').on('change', function () {
        window.location = pfFilterUrl();
    });
    @endif

    function pfFilterUrl(){
        var params = [];
        var metal = $('#pfmetalfilter').val();
        var position = $('#pfpositionfilter').val();
        if (metal !== null && metal !== undefined && metal !== '') { params.push('metal=' + metal); }
        if (position !== '') { params.push('position=' + position); }
        return "{{ url('/viewpurchasefixings') }}" + (params.length ? '?' + params.join('&') : '');
    }
    $('#pfpositionfilter').on('change', function () {
        window.location = pfFilterUrl();
    });

    $('#table').on('click','.btndeleteviewpurchasefixing', function() {
        var ptype = 45;
        var pid = $(this).attr("id");

        swal({
            title: "Are you sure?",
            text: "Once deleted, you will not be able to recover the purchase fixing !",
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
                    },
                    error: function(xhr){
                        var r = xhr.responseJSON || {};
                        swal(r.title || "Not deleted !", r.message || "The purchase fixing was not deleted.", "error");
                    }
                });
            }
        });
    });
});
</script>
@endpush
