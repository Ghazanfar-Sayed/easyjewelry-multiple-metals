{{-- Port of viewpurchasereturns.php --}}
@extends('layouts.app')

@section('content')
  <!-- Content Wrapper. Contains page content -->
  <div class="content-wrapper">
    <!-- Content Header (Page header) -->
    <section class="content-header">
      <div class="container-fluid">
        <div class="row mb-2">
          <div class="col-sm-6">
            <h1>Purchase Return Debit Notes</h1>
          </div>
        </div>
      </div><!-- /.container-fluid -->
    </section>

    <!-- Main content -->
    <section class="content">

      <!-- Default box -->
      <div class="card">
        <div class="card-header">
          <h3 class="card-title">View Purchase Return Debit Notes</h3>
          <a type="button" class="btn btn-warning btn-flat" style="float:right" href="{{ url('/enterpurchasereturn'.$branchgetid) }}">Enter Purchase Return Debit Note</a>
        </div>
        <div class="card-body">

        @if ($showmetal)
          {{-- App\Support\ReturnMetal: the returns of one metal, or the old Mixed ones --}}
          <form method="get" action="{{ url('/viewpurchasereturns') }}" class="form-inline mb-3" id="purchasereturnmetalfilter">
            <label for="purchasereturnmetal" class="mr-2"><b>Metal</b></label>
            <select name="metal" id="purchasereturnmetal" class="form-control" onchange="this.form.submit()">
              <option value="">All metals</option>
              @foreach ($metals as $metalid => $label)
                <option value="{{ $metalid }}" @selected($metal === $metalid)>{{ $label }}</option>
              @endforeach
              <option value="{{ \App\Http\Controllers\Pages\ViewpurchasereturnsController::MIXED }}" @selected($metal === \App\Http\Controllers\Pages\ViewpurchasereturnsController::MIXED)>{{ \App\Support\DocumentMetal::MIXED }}</option>
            </select>
          </form>
        @endif

        <table class="table table-bordered" id="table" width="100%" >

            <thead>
                <tr>
                    <th>Date</th>
                    <th>Type</th>
                    <th>Purchase Return ID</th>
                    <th>Purchase Return Ref</th>
                    <th>Party Name</th>
                    <th>Total Quantity</th>
                    <th>Total G.Weight</th>
                    <th>Total P.Weight</th>
                    <th>Total Amount</th>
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

            @foreach ($purchasereturns as $rowpurchasereturn)
                @php
                    // Legacy disabled Print for tax-free returns; every return now prints a Debit Note.
                    $disabledvat = "";

                    $disabled = "";
                    if ((int) $rowuser->role == 1) {
                        $disabled = "";
                    } elseif ((int) $rowuser->role == 2) {
                        $disabled = "disabled";
                    }

                    $type = "<font color='red'>Unfix</font>";
                    if ($rowpurchasereturn->purchasereturntype == 2) {
                        $type = "<font color='green'>Fix</font>";
                    }
                @endphp
                <tr>
                    <td data-sort="{{ strtotime((string) $rowpurchasereturn->date) }}"><font color="red"><b>{{ date("d/M/Y", strtotime((string) $rowpurchasereturn->date)) }}<b></font></td>
                    <td>{!! $type !!}</td>
                    <td><b>{{ $rowpurchasereturn->id }}<b></td>
                    <td>{{ $rowpurchasereturn->purchasereturnrefnumber }}</td>
                    <td>{{ fetchpartyname($rowpurchasereturn->party) }}</td>
                    <td>{{ $rowpurchasereturn->totalquantity }} <b>Pc(s)</b></td>
                    <td>{{ number_format((float) $rowpurchasereturn->totalgweight, (int) $weight_accuracy) }} <b>g</b></td>
                    <td>{{ number_format((float) $rowpurchasereturn->totalpweight, (int) $weight_accuracy) }} <b>g</b></td>
                    <td>{{ number_format((float) $rowpurchasereturn->total, (int) $amount_accuracy) }} <b>{{ fetchcurrencyabb($rowpurchasereturn->currency) }}</b></td>
                    <td>{{ fetchusername($rowpurchasereturn->creator) }}</td>
                    <td>{{ ! empty($rowpurchasereturn->created_at) ? date("d/M/Y H:i", strtotime($rowpurchasereturn->created_at)) : '' }}</td>
                    <td><font color="red">{{ ! empty($rowpurchasereturn->edited_at) ? date("d/M/Y H:i", strtotime($rowpurchasereturn->edited_at)) : '' }}</font></td>
                    <td><b>{{ fetchbranchname($rowpurchasereturn->branch) }}</b></td>
                    @if ($showmetal)<td>{{ \App\Support\DocumentMetal::label($rowpurchasereturn->metal_type_id ?? null) }}</td>@endif
                    @if ($role == 1)
                    <td>
                    <a type="button" href="{{ url('/purchasereturnaudit?purchasereturn='.$rowpurchasereturn->id) }}" class="btn btn-info" style="width:100%"><i style="color:#ffffff" class="fas fa-history"></i></a>
                    </td>
                    @endif
                    <td>
                    <a type="button" href="{{ url('/admin/print/debit-note/'.$rowpurchasereturn->id) }}" target="_blank" class="btn btn-success btnprintviewpurchasereturn" style="width:100%" title="Print Debit Note" {{ $disabledvat }}><i  style="color:#ffffff" class="fas fa-print"></i></a>
                    <a type="button" href="{{ url('/admin/print/debit-note/'.$rowpurchasereturn->id.'?format=fta') }}" target="_blank" class="btn btn-outline-success btn-sm mt-1 btnprintftaviewpurchasereturn" style="width:100%" title="{{ \App\Support\TaxInvoice::ftaPrintLabel('purchasereturn') }}. {{ \App\Support\TaxInvoice::FTA_PRINT_TOOLTIP }}" {{ $disabledvat }}><i class="fas fa-file-invoice"></i> FTA</a>
                    </td>
                    <td>
                    <a type="button" href="{{ url('/viewpurchasereturn?id='.$rowpurchasereturn->id) }}"  class="btn btn-primary btnviewviewpurchasereturn" style="width:100%"><i  style="color:#ffffff" class="fas fa-eye"></i></a>
                    </td>
                    <td>
                    @if (\App\Support\VoidedDocument::rowVoided($rowpurchasereturn))<span class="btn btn-secondary disabled" style="width:100%" title="Voided: it cannot be edited">VOID</span>@elseif (\App\Support\PostedDocument::rowPosted($rowpurchasereturn))<span class="btn btn-secondary disabled" style="width:100%" title="Posted for e-invoicing: final, it cannot be changed">POSTED</span>@else<a type="button" href="{{ url('/editpurchasereturn?id='.$rowpurchasereturn->id) }}"  class="btn btn-warning btneditviewpurchasereturn" style="width:100%" {{ $disabled }}><i  style="color:#ffffff" class="fas fa-edit"></i></a>@endif
                    </td>
                    <td>
                    @include('partials.void-actions', ['row' => $rowpurchasereturn, 'type' => 22, 'noun' => 'purchase return', 'deleteClass' => 'btndeleteviewpurchasereturn', 'disabled' => $disabled])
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
    var exportcolumns = [0,1,2,3,4,5,6,7,8,9,10,11,12].concat({{ $showmetal ? 1 : 0 }} ? [13] : []);

    var table = $('#table').DataTable( {
        "scrollX": true,
        "order": [0, 'asc'],
        dom: 'Bfrtip',
        buttons: [
    { extend: 'copy', className: 'btn btn-primary glyphicon glyphicon-duplicate', exportOptions: {columns: exportcolumns}, title : 'Purchase Return Debit Notes'  },
    { extend: 'csv', className: 'btn btn-primary glyphicon glyphicon-save-file', exportOptions: {columns: exportcolumns}, title : 'Purchase Return Debit Notes'  },
    { extend: 'excel', className: 'btn btn-primary glyphicon glyphicon-list-alt', exportOptions: {columns: exportcolumns}, title : 'Purchase Return Debit Notes' },
    { extend: 'pdf', className: 'btn btn-primary glyphicon glyphicon-file', exportOptions: {columns: exportcolumns}, title : 'Purchase Return Debit Notes'  },
    { extend: 'print', className: 'btn btn-primary glyphicon glyphicon-print', exportOptions: {columns: exportcolumns}, title : 'Purchase Return Debit Notes'  }
]
    });

    $('#table').on('click', '.btndeleteviewpurchasereturn', function() {
        // FTA plan F16: voided with a reason (partials/closing-date)
        ejVoidDelete(22, $(this).attr('id'), 'purchase return');
    });


});
</script>
@endpush
