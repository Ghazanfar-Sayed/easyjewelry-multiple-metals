{{-- Port of viewsalesreturns.php --}}
@extends('layouts.app')

@section('content')
  <!-- Content Wrapper. Contains page content -->
  <div class="content-wrapper">
    <!-- Content Header (Page header) -->
    <section class="content-header">
      <div class="container-fluid">
        <div class="row mb-2">
          <div class="col-sm-6">
            <h1>Sales Return Credit Notes</h1>
          </div>
        </div>
      </div><!-- /.container-fluid -->
    </section>

    <!-- Main content -->
    <section class="content">

      <!-- Default box -->
      <div class="card">
        <div class="card-header">
          <h3 class="card-title">View Sales Return Credit Notes</h3>
          <a type="button" class="btn btn-warning btn-flat" style="float:right" href="{{ url('/entersalesreturn'.$branchgetid) }}">Enter Sales Return Credit Note</a>
        </div>
        <div class="card-body">

        @if ($showmetal)
          {{-- App\Support\ReturnMetal: the returns of one metal, or the old Mixed ones --}}
          <form method="get" action="{{ url('/viewsalesreturns') }}" class="form-inline mb-3" id="salesreturnmetalfilter">
            <label for="salesreturnmetal" class="mr-2"><b>Metal</b></label>
            <select name="metal" id="salesreturnmetal" class="form-control" onchange="this.form.submit()">
              <option value="">All metals</option>
              @foreach ($metals as $metalid => $label)
                <option value="{{ $metalid }}" @selected($metal === $metalid)>{{ $label }}</option>
              @endforeach
              <option value="{{ \App\Http\Controllers\Pages\ViewsalesreturnsController::MIXED }}" @selected($metal === \App\Http\Controllers\Pages\ViewsalesreturnsController::MIXED)>{{ \App\Support\DocumentMetal::MIXED }}</option>
            </select>
          </form>
        @endif

        <table class="table table-bordered" id="table" width="100%" >

            <thead>
                <tr>
                    <th>Date</th>
                    <th>Type</th>
                    <th>Sales Return ID</th>
                    <th>Sales Return Ref</th>
                    <th>Party Name</th>
                    <th>Total Quantity</th>
                    <th>Total G.Weight</th>
                    <th>Total P.Weight</th>
                    <th>Total Amount</th>
                    <th>Barcoding Status</th>
                    <th>Creator</th>
                    <th>Created</th>
                    <th>Edited</th>
                    <th>Branch</th>
                    @if ($showmetal)<th>Metal</th>@endif
                    @if ($role == 1)
                    <th>Log</th>
                    @endif
                    <th>Print</th>
                    <th>View</th>
                    <th>Edit</th>
                    <th>Delete</th>
                </tr>
            </thead>

            <tbody>

            @foreach ($rows as $entry)
            @php($rowsalesreturn = $entry['row'])
            @php($disabled = $entry['disabled'])
                <tr>
                    <td data-sort="{{ strtotime($rowsalesreturn->date) }}"><font color="red"><b>{{ date('d/M/Y', strtotime($rowsalesreturn->date)) }}<b></font></td>
                    <td>{!! $entry['salesreturntype'] !!}</td>
                    <td><b>{{ $rowsalesreturn->id }}<b></td>
                    <td>{{ $rowsalesreturn->salesreturnrefnumber }}</td>
                    <td>{{ fetchpartyname($rowsalesreturn->party) }}</td>
                    <td>{{ $rowsalesreturn->totalquantity }} <b>Pc(s)</b></td>
                    <td>{{ number_format((float) $rowsalesreturn->totalgweight, (int) $weight_accuracy) }} <b>g</b></td>
                    <td>{{ number_format((float) $rowsalesreturn->totalpweight, (int) $weight_accuracy) }} <b>g</b></td>
                    <td>{{ number_format((float) $rowsalesreturn->total, (int) $amount_accuracy) }} <b>{{ fetchcurrencyabb($rowsalesreturn->currency) }}</b></td>
                    <td>{!! $entry['status'] !!} <a type="button" href="{{ url('/barcodeitemsshow?type='.$type.'&id='.$rowsalesreturn->id) }}" class="btn btn-primary btn-sm" style="float:right"><i  style="color:#ffffff" class="fas fa-eye"></i></a></td>
                    <td>{{ fetchusername($rowsalesreturn->creator) }}</td>
                    <td>{{ $rowsalesreturn->created_at }}</td>
                    <td><font color="red">{{ $rowsalesreturn->edited_at }}</font></td>
                    <td><b>{{ fetchbranchname($rowsalesreturn->branch) }}</b></td>
                    @if ($showmetal)<td>{{ $entry['metal'] }}</td>@endif
                    @if ($role == 1)
                    <td>
                    <a type="button" href="{{ url('/salesreturnaudit?salesreturn='.$rowsalesreturn->id) }}" class="btn btn-info" style="width:100%"><i style="color:#ffffff" class="fas fa-history"></i></a>
                    </td>
                    @endif
                    {{-- Legacy had this button commented out; it now prints the (Tax) Credit Note. --}}
                    <td>
                    <a type="button" href="{{ url('/admin/print/credit-note/'.$rowsalesreturn->id) }}" target="_blank" class="btn btn-success btnprintviewsalesreturn" style="width:100%" title="Print Credit Note"><i  style="color:#ffffff" class="fas fa-print"></i></a>
                    <a type="button" href="{{ url('/admin/print/credit-note/'.$rowsalesreturn->id.'?format=fta') }}" target="_blank" class="btn btn-outline-success btn-sm mt-1 btnprintftaviewsalesreturn" style="width:100%" title="{{ \App\Support\TaxInvoice::ftaPrintLabel('salesreturn') }}. {{ \App\Support\TaxInvoice::FTA_PRINT_TOOLTIP }}"><i class="fas fa-file-invoice"></i> FTA</a>
                    </td>
                    <td>
                    <a type="button" href="{{ url('/viewsalesreturn?id='.$rowsalesreturn->id) }}"    class="btn btn-primary btnviewviewsalesreturn" style="width:100%" ><i  style="color:#ffffff" class="fas fa-eye"></i></a>
                    </td>
                    <td>
                    @if (\App\Support\VoidedDocument::rowVoided($rowsalesreturn))<span class="btn btn-secondary disabled" style="width:100%" title="Voided: it cannot be edited">VOID</span>@elseif (\App\Support\PostedDocument::rowPosted($rowsalesreturn))<span class="btn btn-secondary disabled" style="width:100%" title="Posted for e-invoicing: final, it cannot be changed">POSTED</span>@else<a type="button" href="{{ url('/editsalesreturn?id='.$rowsalesreturn->id) }}"    class="btn btn-warning btneditviewsalesreturn" style="width:100%" {{ $disabled }}><i  style="color:#ffffff" class="fas fa-edit"></i></a>@endif
                    </td>
                    <td>
                    @include('partials.void-actions', ['row' => $rowsalesreturn, 'type' => 21, 'noun' => 'sales return', 'deleteClass' => 'btndeleteviewsalesreturn', 'disabled' => $disabled])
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
    // the Metal column (after Branch) when more than one metal type exists
    var exportcolumns = [0,1,2,3,4,5,6,7,8,9,10,11,12,13].concat({{ $showmetal ? 1 : 0 }} ? [14] : []);

    var table = $('#table').DataTable( {
        "scrollX": true,
        "order": [0,'desc'],
        dom: 'Bfrtip',
        buttons: [
    { extend: 'copy', className: 'btn btn-primary glyphicon glyphicon-duplicate', exportOptions: {columns: exportcolumns}, title : 'Sales Return Credit Notes' },
    { extend: 'csv', className: 'btn btn-primary glyphicon glyphicon-save-file', exportOptions: {columns: exportcolumns}, title : 'Sales Return Credit Notes'  },
    { extend: 'excel', className: 'btn btn-primary glyphicon glyphicon-list-alt', exportOptions: {columns: exportcolumns}, title : 'Sales Return Credit Notes' },
    { extend: 'pdf', className: 'btn btn-primary glyphicon glyphicon-file', exportOptions: {columns: exportcolumns}, title : 'Sales Return Credit Notes'  },
    { extend: 'print', className: 'btn btn-primary glyphicon glyphicon-print', exportOptions: {columns: exportcolumns}, title : 'Sales Return Credit Notes'  }
]
    });

    $('#table').on('click', '.btndeleteviewsalesreturn', function() {
        // FTA plan F16: voided with a reason (partials/closing-date)
        ejVoidDelete(21, $(this).attr('id'), 'sales return');
    });


});
</script>
@endpush
