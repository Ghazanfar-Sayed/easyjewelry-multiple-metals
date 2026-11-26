{{-- Port-era feature, no legacy file — Metal Revaluations list --}}
@extends('layouts.app')

@section('content')

  <div class="content-wrapper">

    <section class="content-header">
      <div class="container-fluid">
        <div class="row mb-2">
          <div class="col-sm-6">
            <h1>Metal Revaluations</h1>
          </div>
          <div class="col-sm-6">
            <a href="{{ url('/metalrevaluation'.$branchgetid) }}" class="btn btn-success btn-flat" style="float:right">
              <i class="fas fa-balance-scale"></i> Revalue Metal
            </a>
          </div>
        </div>
      </div>
    </section>

    <section class="content">

      <div class="card">
        <div class="card-header">
          <h3 class="card-title">Revaluations</h3>
        </div>

        <div class="card-body">

          @if ($showmetals)
            {{-- the revaluations holding that metal; their weights and amount show that metal's part only --}}
            <form method="get" action="{{ url('/viewmetalrevaluations') }}" class="form-inline mb-3" id="revaluationmetalfilter">
              <label for="revaluationmetal" class="mr-2"><b>Metal</b></label>
              <select name="metal" id="revaluationmetal" class="form-control" onchange="this.form.submit()">
                <option value="">All metals</option>
                @foreach ($metals as $metalid => $label)
                  <option value="{{ $metalid }}" @selected($metal === $metalid)>{{ $label }}</option>
                @endforeach
              </select>
            </form>
          @endif

          <table class="table table-bordered table-striped" id="table">
            <thead>
              <tr>
                <th>Date</th>
                <th>#</th>
                <th>Reference</th>
                <th>Status</th>
                <th>Rows</th>
                <th>Kinds</th>
                @if ($showmetals)
                <th>Metal</th>
                @endif
                <th>Old G.Weight (g)</th>
                <th>New G.Weight (g)</th>
                <th style="background-color:#f2d6d8; color:#58151c;">Weight difference</th>
                <th style="background-color:#f2d6d8; color:#58151c;">Amount difference</th>
                <th>Creator</th>
                <th>Posted by</th>
                <th>Branch</th>
                <th>Created</th>
                <th>View</th>
                <th>Edit</th>
                <th>Delete</th>
              </tr>
            </thead>

            <tbody>
              @foreach ($rows as $r)
                @php($row = $r['row'])
                <tr>
                  <td data-sort="{{ strtotime((string) $row->date) }}">
                    <font color="red"><b>{{ date('d/M/Y', strtotime((string) $row->date)) }}</b></font>
                  </td>
                  <td><b>{{ $row->id }}</b></td>
                  <td>{{ $row->reference }}</td>
                  <td>
                    @if ($r['posted'])
                      <span class="badge badge-success">Posted</span>
                    @else
                      <span class="badge badge-warning">Draft</span>
                    @endif
                  </td>
                  <td>{{ (int) $row->line_count }}</td>
                  <td>{{ $r['kinds'] }}</td>
                  {{-- a metal chosen: that metal's part; several metals: each with its own weight; else as stored --}}
                  @php($rowmetals = $r['metals'])
                  @php($part = $r['part'])
                  @php($splitrow = $r['splitrow'])
                  @if ($showmetals)
                  <td class="ej-metal">
                    @if ($part !== null)
                      {{ \App\Support\Metal::label($metal) }}
                    @elseif ($splitrow)
                      {{ \App\Support\MetalDocumentSplit::format($rowmetals, 'new_gweight', $weight_accuracy) }}
                    @else
                      {{ \App\Support\MetalDocumentSplit::names($rowmetals) }}
                    @endif
                  </td>
                  @endif
                  @if ($splitrow)
                  <td data-sort="{{ (float) $row->old_gweight }}">{{ \App\Support\MetalDocumentSplit::format($rowmetals, 'old_gweight', $weight_accuracy) }}</td>
                  <td data-sort="{{ (float) $row->new_gweight }}">{{ \App\Support\MetalDocumentSplit::format($rowmetals, 'new_gweight', $weight_accuracy) }}</td>
                  @else
                  <td>{{ number_format((float) ($part['old_gweight'] ?? $row->old_gweight), $weight_accuracy) }} <b>g</b></td>
                  <td>{{ number_format((float) ($part['new_gweight'] ?? $row->new_gweight), $weight_accuracy) }} <b>g</b></td>
                  @endif
                  @php($wdiff = (float) ($part['weight_difference'] ?? $row->weight_difference))
                  <td data-sort="{{ $wdiff }}"
                      style="font-weight:bold;@if ($wdiff < 0) background-color:#f8d7da; color:red;@elseif ($wdiff > 0) background-color:#d1ecf1; color:blue;@else background-color:#e2e3e5;@endif">
                    @if ($splitrow)
                    {{ \App\Support\MetalDocumentSplit::format($rowmetals, 'weight_difference', $weight_accuracy, 'g', true) }}
                    @else
                    {{ ($wdiff > 0 ? '+' : '').number_format($wdiff, $weight_accuracy) }} <b>g</b>
                    @endif
                  </td>
                  @php($adiff = (float) ($part['amount_difference'] ?? $row->amount_difference))
                  <td data-sort="{{ $adiff }}"
                      style="font-weight:bold;@if ($adiff < 0) background-color:#f8d7da; color:red;@elseif ($adiff > 0) background-color:#d1ecf1; color:blue;@else background-color:#e2e3e5;@endif">
                    {{ ($adiff > 0 ? '+' : '').number_format($adiff, $amount_accuracy) }}
                  </td>
                  <td>{{ $r['creator'] }}</td>
                  <td>{{ $r['poster'] }}</td>
                  <td><b>{{ $r['branch_name'] }}</b></td>
                  <td data-sort="{{ ! empty($row->created_at) ? strtotime($row->created_at) : 0 }}">
                    @if (! empty($row->created_at)){{ date('d/M/Y h:i A', strtotime($row->created_at)) }}@endif
                  </td>
                  <td>
                    <a type="button" href="{{ url('/viewmetalrevaluation?id='.$row->id) }}"
                       class="btn btn-primary btnviewviewmetalrevaluation" style="width:100%">
                      <i style="color:#ffffff" class="fas fa-eye"></i>
                    </a>
                    @if ($role == 1)
                      <a type="button" href="{{ url('/metalrevaluationaudit?revaluation='.$row->id) }}"
                         class="btn btn-info mt-1" style="width:100%" title="Audit Log">
                        <i style="color:#ffffff" class="fas fa-history"></i>
                      </a>
                    @endif
                  </td>
                  <td>
                    {{-- only a draft can be edited: a posted revaluation is immutable --}}
                    <a type="button" href="{{ url('/metalrevaluation?id='.$row->id) }}"
                       class="btn btn-warning btneditviewmetalrevaluation" style="width:100%"
                       {{ $r['disabled'] }} @if ($r['posted']) title="A posted revaluation cannot be edited — enter a new one to correct it" @endif>
                      <i style="color:#ffffff" class="fas fa-edit"></i>
                    </a>
                  </td>
                  <td>
                    <button type="button" id="{{ $row->id }}"
                            class="btn btn-danger btndeleteviewmetalrevaluation" style="width:100%"
                            {{ $r['disabled'] }} @if ($r['posted']) title="A posted revaluation cannot be deleted" @endif>
                      <i style="color:#ffffff" class="far fa-window-close"></i>
                    </button>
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
  </div>

@endsection

@push('scripts')
<script>
$(document).ready(function () {

  // the Metal column (a branch that trades several metals) shifts the exported columns by one
  var revaluationexportcolumns = {!! json_encode($showmetals ? range(0, 14) : range(0, 13)) !!};

  $('#table').DataTable({
    "scrollX": true,
    "pageLength": 100,
    "lengthMenu": [[10, 25, 50, 100, 250, -1], [10, 25, 50, 100, 250, "All"]],
    // newest first: edited_at is nullable here, so the id is the reliable order
    "order": [[1, "desc"]],
    dom: 'Bfrtip',
    buttons: [
      { extend: 'copy', className: 'btn btn-primary glyphicon glyphicon-duplicate', exportOptions: {columns: revaluationexportcolumns}, title: 'Metal Revaluations' },
      { extend: 'csv', className: 'btn btn-primary glyphicon glyphicon-save-file', exportOptions: {columns: revaluationexportcolumns}, title: 'Metal Revaluations' },
      { extend: 'excel', className: 'btn btn-primary glyphicon glyphicon-list-alt', exportOptions: {columns: revaluationexportcolumns}, title: 'Metal Revaluations' },
      { extend: 'pdf', className: 'btn btn-primary glyphicon glyphicon-file', exportOptions: {columns: revaluationexportcolumns}, title: 'Metal Revaluations' },
      { extend: 'print', className: 'btn btn-primary glyphicon glyphicon-print', exportOptions: {columns: revaluationexportcolumns}, title: 'Metal Revaluations' }
    ]
  });

  $('#table').on('click', '.btndeleteviewmetalrevaluation', function () {
    var ptype = 42;
    var pid = $(this).attr("id");

    swal({
      title: "Delete this draft?",
      text: "Only a draft can be deleted, and it cannot be recovered.",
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
          success: function (data) {
            location.reload();
          }
        });
      }
    });
  });

});
</script>
@endpush
