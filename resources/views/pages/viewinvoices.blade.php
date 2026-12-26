{{-- Port of viewinvoices.php --}}
@extends('layouts.app')

@push('head')
<script>
    function modalshow(id){
        $('#attachmentmodal').modal('show');
        $('#attachmentitemid').val(id);
        $('#attachmenttype').val(7);
        pid = id;

        $.ajax({
            url: '{{ url('/ajax/ajaxgetattachmentpath') }}',
            type: 'post',
            data: {id: pid, type: 7},
            success: function(data){
                $('.filepaths').html(data);
            }
        });
    }
</script>
@endpush

@section('content')
  <!-- Content Wrapper. Contains page content -->
  <div class="content-wrapper">
    <!-- Content Header (Page header) -->
    <section class="content-header">
      <div class="container-fluid">
        <div class="row mb-2 align-items-center">
          <div class="col-sm-4">
            <h1>Metal Sales</h1>
          </div>
          <!-- Centered Sales By Item Button -->
          <div class="col-sm-4 text-center">
            <a type="button" class="btn btn-info btn-flat font-weight-bold shadow-sm bg-gradient-info" style="width: 80%;" href="{{ url('/salesreportbyitem') }}">Sales By Item</a>
          </div>
          <div class="col-sm-4"></div>
        </div>
      </div><!-- /.container-fluid -->
    </section>

    <!-- Main content -->
    <section class="content">

      <!-- Default box -->
      <div class="card">
        <div class="card-header">
          <h3 class="card-title">View Invoices</h3>
          <a type="button" class="btn btn-warning btn-flat" style="float:right" href="{{ url('/createinvoice'.$branchgetid) }}">Create Invoice</a>
        </div>
        <div class="card-body">

        @if ($showmetal)
          {{-- App\Support\DocumentMetal: the invoices of one metal, or the old Mixed ones --}}
          <form method="get" action="{{ url('/viewinvoices') }}" class="form-inline mb-3" id="invoicemetalfilter">
            <label for="invoicemetal" class="mr-2"><b>Metal</b></label>
            <select name="metal" id="invoicemetal" class="form-control" onchange="this.form.submit()">
              <option value="">All metals</option>
              @foreach ($metals as $metalid => $label)
                <option value="{{ $metalid }}" @selected($metal === $metalid)>{{ $label }}</option>
              @endforeach
              <option value="{{ \App\Http\Controllers\Pages\ViewinvoicesController::MIXED }}" @selected($metal === \App\Http\Controllers\Pages\ViewinvoicesController::MIXED)>{{ \App\Support\DocumentMetal::MIXED }}</option>
            </select>
          </form>
        @endif

        <table class="table table-bordered" id="table" width="100%">

            <thead>
                <tr>
                    <th>Date</th>
                    <th>Type</th>
                    <th>Invoice ID</th>
                    <th>Invoice Ref</th>
                    <th>Party Name</th>
                    <th>Items</th>
                    <th>Total Quantity</th>
                    <th>Total G.Weight</th>
                    <th>Total P.Weight</th>
                    <th>Total Making</th>
                    <th>Total Amount</th>
                    <th>Salesman</th>
                    <th>Creator</th>
                    <th>Branch</th>
                    @if ($showmetal)<th>Metal</th>@endif
                    <th>Created At</th>
                    <th>Edited At</th>
                    @if ($role == 1)
                    <th>Log</th>
                    @endif
                    <th>Attachment(s)</th>
                    <th>Print</th>
                    <th>View</th>
                    <th>Edit</th>
                    <th>Delete</th>
                </tr>
            </thead>

            <tbody>

            @foreach ($rows as $row)
                @php($rowinvoice = $row['invoice'])
                <tr>
                    <td data-sort="{{ strtotime($rowinvoice->date) }}"><font color="red"><b>{{ date('d/M/Y', strtotime($rowinvoice->date)) }}<b></font></td>
                    <td>{!! $row['type'] !!}</td>
                    <td><b>{{ $rowinvoice->id }}<b></td>
                    <td>{{ $rowinvoice->invoicerefnumber }}</td>
                    <td>{{ $row['partyname'] }}</td>
                    <td>{{ $row['items'] }}</td>
                    <td>{{ $rowinvoice->totalquantity }} <b>Pc(s)</b></td>
                    <td>{{ number_format((float) $rowinvoice->totalgweight, $weight_accuracy) }} <b>g</b></td>
                    <td>{{ number_format((float) $rowinvoice->totalpweight, $weight_accuracy) }} <b>g</b></td>
                    <td>{{ number_format((float) $rowinvoice->totalmaking, $amount_accuracy) }} <b>{{ $row['currencyabb'] }}</b></td>
                    <td>{{ number_format((float) $rowinvoice->total, $amount_accuracy) }} <b>{{ $row['currencyabb'] }}</b></td>
                    <td><b>{{ $row['salesmanname'] }}</b></td>
                    <td>{{ $row['creatorname'] }}</td>
                    <td><b>{{ $row['branchname'] }}</b></td>
                    @if ($showmetal)<td>{{ $row['metal'] }}</td>@endif
                    <td>{{ $rowinvoice->created_at }}</td>
                    <td>{{ $rowinvoice->edited_at }}</td>
                    @if ($role == 1)
                    <td>
                            <a type="button" href="{{ url('/invoiceaudit?invoice='.$rowinvoice->id) }}" class="btn btn-info" style="width:100%"><i style="color:#ffffff" class="fas fa-history"></i></a>
                          </td>
                    @endif
                    <td>
                        <button type="button" class="btn btn-{{ $row['attachmentbtncolor'] }}" onclick="modalshow({{ $rowinvoice->id }});"><i class="fas fa-paperclip"></i> {{ $row['attachmentcount'] }}</button>
                      </td>
                    <td>
                        <a type="button" href="{{ url('/invoice?id='.$rowinvoice->id) }}" class="btn btn-success btnprintviewinvoice" style="width:100%" {{ $row['disabledvat'] }}><i style="color:#ffffff" class="fas fa-print"></i></a>
                        {{-- Port-era: the same invoice in the full FTA tax-invoice format (?format=fta); a debit note has its own print --}}
                        @unless (\App\Support\DebitNote::isDebitNote($rowinvoice))
                        <a type="button" href="{{ url('/invoice?id='.$rowinvoice->id.'&format=fta') }}" target="_blank" class="btn btn-outline-success btn-sm mt-1 btnprintftaviewinvoice" style="width:100%" title="{{ \App\Support\TaxInvoice::ftaPrintLabel('invoice') }}. {{ \App\Support\TaxInvoice::FTA_PRINT_TOOLTIP }}" {{ $row['disabledvat'] }}><i class="fas fa-file-invoice"></i> FTA</a>
                        @endunless
                        @include('partials.rcm-print-link', ['kind' => 'invoice', 'row' => $rowinvoice])
                      </td>
                    <td>
                        <a type="button" href="{{ url('/viewinvoice?id='.$rowinvoice->id) }}" class="btn btn-primary btnviewviewinvoice" style="width:100%"><i style="color:#ffffff" class="fas fa-eye"></i></a>
                      </td>
                    <td>
                        @if (\App\Support\VoidedDocument::rowVoided($rowinvoice))<span class="btn btn-secondary disabled" style="width:100%" title="Voided: it cannot be edited">VOID</span>@elseif (\App\Support\PostedDocument::rowPosted($rowinvoice))<span class="btn btn-secondary disabled" style="width:100%" title="Posted for e-invoicing: final, it cannot be changed">POSTED</span>@else<a type="button" href="{{ url('/editinvoice?id='.$rowinvoice->id) }}" class="btn btn-warning btneditviewinvoice" style="width:100%" {{ $row['disabled'] }}><i style="color:#ffffff" class="fas fa-edit"></i></a>@endif
                      </td>
                    <td>
                        @include('partials.void-actions', ['row' => $rowinvoice, 'type' => 9, 'noun' => \App\Support\DebitNote::isDebitNote($rowinvoice) ? 'debit note' : 'invoice', 'deleteClass' => 'btndeleteviewinvoice', 'disabled' => $row['disabled']])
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
$(document).ready(function(){
    // the Metal column (after Branch) when more than one metal type exists
    var exportcolumns = [0,1,2,3,4,5,6,7,8,9,10,11,12,13,14,15].concat({{ $showmetal ? 1 : 0 }} ? [16] : []);

    var table = $('#table').DataTable({
        "scrollX": true,
        "order": [0, 'desc'],
        dom: 'Bfrtip',
        buttons: [
            { extend: 'copy', className: 'btn btn-primary glyphicon glyphicon-duplicate', exportOptions: {columns: exportcolumns}, title: 'Metal Sales' },
            { extend: 'csv', className: 'btn btn-primary glyphicon glyphicon-save-file', exportOptions: {columns: exportcolumns}, title: 'Metal Sales' },
            { extend: 'excel', className: 'btn btn-primary glyphicon glyphicon-list-alt', exportOptions: {columns: exportcolumns}, title: 'Metal Sales' },
            { extend: 'pdf', className: 'btn btn-primary glyphicon glyphicon-file', exportOptions: {columns: exportcolumns}, title: 'Metal Sales' },
            { extend: 'print', className: 'btn btn-primary glyphicon glyphicon-print', exportOptions: {columns: exportcolumns}, title: 'Metal Sales' }
        ]
    });

    $('#table').on('click', '.btndeleteviewinvoice', function() {
        // FTA plan F16: voided with a reason (partials/closing-date)
        ejVoidDelete(9, $(this).attr('id'), 'invoice');
    });
});
</script>
@endpush
