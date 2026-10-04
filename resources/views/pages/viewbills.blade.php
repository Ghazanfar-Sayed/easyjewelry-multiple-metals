{{-- Port of viewbills.php --}}
@extends('layouts.app')

@push('head')
<script>
    function modalshow(id){
        $('#attachmentmodal').modal('show');
        $('#attachmentitemid').val(id);
        $('#attachmenttype').val(3);
        pid = id;

        $.ajax({
            url:'{{ url('/ajax/ajaxgetattachmentpath') }}',
            type:'post',
            data:{id:pid,type:3},
            success:function(data){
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
        <div class="row mb-2">
          <div class="col-sm-6">
            <h1>Metal Purchases</h1>
          </div>
        </div>
      </div>
    </section>

    <!-- Main content -->
    <section class="content">

      <!-- Default box -->
      <div class="card">
        <div class="card-header">
          <h3 class="card-title">View Bills</h3>
          <a type="button" class="btn btn-warning btn-flat" style="float:right" href="{{ url('/enterbill'.$branchgetid) }}">Enter Bill</a>
          <a type="button" class="btn btn-warning btn-flat" style="float:right;margin-right:2px" href="{{ url('/enterbillwholesale'.$branchgetid) }}">Enter Bill Wholesale</a>
        </div>
        <div class="card-body">

        <table class="table table-bordered" id="table" width="100%" >

            <thead>
                <tr>
                    <th>Date</th>
                    <th>Type</th>
                    <th>Bill ID</th>
                    <th>Bill Ref</th>
                    <th>Party Name</th>
                    <th>Total Quantity</th>
                    <th>Total G.Weight</th>
                    <th>Total P.Weight</th>
                    <th>Total Making</th>
                    <th>Total Amount</th>
                    <th>Barcoding Status</th>
                    <th>Purchaser</th>
                    <th>Creator</th>
                    <th>Branch</th>
                    <th>Created</th>
                    <th>Edited</th>
                    <th>Attachment(s)</th>
                    <th>Print</th>
                    <th>View</th>
                    <th>Edit</th>
                    <th>View Wholesale</th>
                    <th>Edit Wholesale</th>
                    <th>Delete</th>
                </tr>
            </thead>

            <tbody>

            @foreach ($rows as $r)
                @php($rowbill = $r['bill'])
                <tr data-month="{{ $r['month_name'] }}" data-branch="{{ $r['branch_name'] }}">
                            <td data-sort="{{ strtotime($r['raw_date']) }}"><font color="red"><b>{{ date('d/M/Y', strtotime($r['raw_date'])) }}</b></font></td>
                            <td>{!! $r['billtype'] !!}</td>
                            <td><b>{{ $rowbill->id }}</b></td>
                            <td>{{ $rowbill->billrefnumber }}</td>
                            <td>{{ fetchpartyname($rowbill->party) }}</td>
                            <td data-qty="{{ $rowbill->totalquantity }}">{{ $rowbill->totalquantity }} <b>Pc(s)</b></td>
                            <td data-gw="{{ $rowbill->totalgweight }}">{{ number_format((float) $rowbill->totalgweight, (int) $weight_accuracy) }} <b>g</b></td>
                            <td data-pw="{{ $rowbill->totalpweight }}">{{ number_format((float) $rowbill->totalpweight, (int) $weight_accuracy) }} <b>g</b></td>
                            <td data-making="{{ $rowbill->totalmaking }}">{{ number_format((float) $rowbill->totalmaking, (int) $amount_accuracy) }} <b>{{ $r['currencyabb'] }}</b></td>
                            <td data-total="{{ $rowbill->total }}">{{ number_format((float) $rowbill->total, (int) $amount_accuracy) }} <b>{{ $r['currencyabb'] }}</b></td>
                            <td>{!! $r['barcodingstatus'] !!} <a type="button" href="{{ url('/barcodeitemsshow?type='.$type.'&id='.$rowbill->id) }}" class="btn btn-primary btn-sm" style="float:right"><i style="color:#ffffff" class="fas fa-eye"></i></a></td>
                            <td><b>{{ fetchusername($rowbill->purchaser) }}</b></td>
                            <td>{{ fetchusername($rowbill->creator) }}</td>
                            <td><b>{{ $r['branch_name'] }}</b></td>

                            {{-- Created Date --}}
                            <td>{{ $r['created'] }}</td>

                            {{-- Edited Date --}}
                            <td>{{ $r['edited'] }}</td>

                            {{-- Attachments & Actions --}}
                            <td>
                            <button type="button" class="btn btn-{{ $r['attachmentbtncolor'] }}" onclick="modalshow({{ $rowbill->id }});"><i class="fas fa-paperclip"></i> {{ $r['attachmentcount'] }}</button>
                            </td>

                            <td>
                            <a type="button" href="{{ url('/bill?id='.$rowbill->id) }}" class="btn btn-success btnprintviewbill" style="width:100%"><i style="color:#ffffff" class="fas fa-print"></i></a>
                            @if ($role == 1)
                            {{-- audit log inside the Print cell: the month subtotal rows hard-code 23 columns --}}
                            <a type="button" href="{{ url('/billaudit?bill='.$rowbill->id) }}" class="btn btn-info mt-1" style="width:100%" title="Audit Log"><i style="color:#ffffff" class="fas fa-history"></i></a>
                            @endif
                            </td>

                            <td>
                            <a type="button" href="{{ url('/viewbill?id='.$rowbill->id) }}" class="btn btn-primary btnviewviewbill" style="width:100%"><i style="color:#ffffff" class="fas fa-eye"></i></a>
                            </td>

                            <td>
                            <a type="button" href="{{ url('/editbill?id='.$rowbill->id) }}" class="btn btn-warning btneditviewbill" style="width:100%" disabled><i style="color:#ffffff" class="fas fa-edit"></i></a>
                            </td>
                            <td>
                            <a type="button" href="{{ url('/viewbillwholesale?id='.$rowbill->id) }}" class="btn btn-primary btnviewviewbill" style="width:100%"><i style="color:#ffffff" class="fas fa-eye"></i></a>
                            </td>
                            <td>
                            <a type="button" href="{{ url('/editbillwholesale?id='.$rowbill->id) }}" class="btn btn-warning btneditviewbill" style="width:100%"><i style="color:#ffffff" class="fas fa-edit"></i></a>
                            </td>
                            <td>
                            <button type="button" id="{{ $rowbill->id }}" class="btn btn-danger btndeleteviewbill" style="width:100%" {{ $r['disabled'] }}><i style="color:#ffffff" class="far fa-window-close"></i></button>
                            </td>

                </tr>
            @endforeach

            </tbody>

            <tfoot>
                <tr class="bg-dark text-white font-weight-bold">
                    <td colspan="5" class="text-right">GRAND TOTAL:</td>
                    <td id="gt_qty">0 Pc(s)</td>
                    <td id="gt_gw">0.00 g</td>
                    <td id="gt_pw">0.00 g</td>
                    <td id="gt_making">0.00</td>
                    <td id="gt_total">0.00</td>
                    <td colspan="13"></td>
                </tr>
            </tfoot>

        </table>

        </div>
        <!-- /.card-body -->
      </div>
      <!-- /.card -->

      <!-- Summary Reports Row -->
      <div class="row">
        <!-- Monthly Summary Card -->
        <div class="col-md-6">
          <div class="card card-primary card-outline">
            <div class="card-header">
              <h3 class="card-title"><i class="fas fa-calendar-alt mr-1"></i> Monthly Report Summary</h3>
            </div>
            <div class="card-body p-0">
              <table class="table table-sm table-bordered table-striped m-0" id="monthlySummaryTable">
                <thead class="bg-primary text-white">
                  <tr>
                    <th>Month</th>
                    <th>Bills</th>
                    <th>Total Qty</th>
                    <th>Total G.Weight</th>
                    <th>Total P.Weight</th>
                    <th>Total Making</th>
                    <th>Total Amount</th>
                  </tr>
                </thead>
                <tbody>
                  <!-- Injected by JavaScript -->
                </tbody>
                <tfoot>
                  <tr class="bg-dark text-white font-weight-bold" id="monthlySummaryFoot">
                    <td>TOTAL</td>
                    <td id="ms_bills">0</td>
                    <td id="ms_qty">0 Pc(s)</td>
                    <td id="ms_gw">0.00 g</td>
                    <td id="ms_pw">0.00 g</td>
                    <td id="ms_making">0.00</td>
                    <td id="ms_total">0.00</td>
                  </tr>
                </tfoot>
              </table>
            </div>
          </div>
        </div>

        <!-- Branch Summary Card -->
        <div class="col-md-6">
          <div class="card card-info card-outline">
            <div class="card-header">
              <h3 class="card-title"><i class="fas fa-building mr-1"></i> Summary by Branch</h3>
            </div>
            <div class="card-body p-0">
              <table class="table table-sm table-bordered table-striped m-0" id="branchSummaryTable">
                <thead class="bg-info text-white">
                  <tr>
                    <th>Branch</th>
                    <th>Bills</th>
                    <th>Total Qty</th>
                    <th>Total G.Weight</th>
                    <th>Total P.Weight</th>
                    <th>Total Making</th>
                    <th>Total Amount</th>
                  </tr>
                </thead>
                <tbody>
                  <!-- Injected by JavaScript -->
                </tbody>
                <tfoot>
                  <tr class="bg-dark text-white font-weight-bold" id="branchSummaryFoot">
                    <td>TOTAL</td>
                    <td id="bs_bills">0</td>
                    <td id="bs_qty">0 Pc(s)</td>
                    <td id="bs_gw">0.00 g</td>
                    <td id="bs_pw">0.00 g</td>
                    <td id="bs_making">0.00</td>
                    <td id="bs_total">0.00</td>
                  </tr>
                </tfoot>
              </table>
            </div>
          </div>
        </div>
      </div>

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
        "ordering": false,
        "paging": false,
        dom: 'Bfrtip',
        buttons: [
            { extend: 'copy', className: 'btn btn-primary glyphicon glyphicon-duplicate', exportOptions: {columns: [0,1,2,3,4,5,6,7,8,9,10,11,12,13,14,15]}, title : 'Metal Purchases' },
            { extend: 'csv', className: 'btn btn-primary glyphicon glyphicon-save-file', exportOptions: {columns: [0,1,2,3,4,5,6,7,8,9,10,11,12,13,14,15]}, title : 'Metal Purchases'  },
            { extend: 'excel', className: 'btn btn-primary glyphicon glyphicon-list-alt', exportOptions: {columns: [0,1,2,3,4,5,6,7,8,9,10,11,12,13,14,15]}, title : 'Metal Purchases' },
            { extend: 'pdf', className: 'btn btn-primary glyphicon glyphicon-file', exportOptions: {columns: [0,1,2,3,4,5,6,7,8,9,10,11,12,13,14,15]}, title : 'Metal Purchases'  },
            { extend: 'print', className: 'btn btn-primary glyphicon glyphicon-print', exportOptions: {columns: [0,1,2,3,4,5,6,7,8,9,10,11,12,13,14,15]}, title : 'Metal Purchases'  }
        ],
        "drawCallback": function (settings) {
            var api = this.api();
            var rows = api.rows({ page: 'current' }).nodes();
            var lastMonth = null;

            var grandQty = 0, grandGW = 0, grandPW = 0, grandMaking = 0, grandTotal = 0;
            var monthQty = 0, monthGW = 0, monthPW = 0, monthMaking = 0, monthTotal = 0;

            // Summary objects
            var monthlySummary = {};
            var branchSummary = {};

            // Remove previous inserted partition headers/subtotals
            $('#table tbody tr.month-header-row, #table tbody tr.month-subtotal-row').remove();

            api.rows({ page: 'current' }).nodes().each(function (node, i) {
                var row = $(node);
                var month = row.attr('data-month') || 'Unsorted';
                var branch = row.attr('data-branch') || 'General';

                var qty = parseFloat(row.find('td:eq(5)').attr('data-qty')) || 0;
                var gw = parseFloat(row.find('td:eq(6)').attr('data-gw')) || 0;
                var pw = parseFloat(row.find('td:eq(7)').attr('data-pw')) || 0;
                var making = parseFloat(row.find('td:eq(8)').attr('data-making')) || 0;
                var total = parseFloat(row.find('td:eq(9)').attr('data-total')) || 0;

                // Accumulate Grand Totals
                grandQty += qty;
                grandGW += gw;
                grandPW += pw;
                grandMaking += making;
                grandTotal += total;

                // Monthly Summary Object Setup
                if (!monthlySummary[month]) {
                    monthlySummary[month] = { bills: 0, qty: 0, gw: 0, pw: 0, making: 0, total: 0 };
                }
                monthlySummary[month].bills += 1;
                monthlySummary[month].qty += qty;
                monthlySummary[month].gw += gw;
                monthlySummary[month].pw += pw;
                monthlySummary[month].making += making;
                monthlySummary[month].total += total;

                // Branch Summary Object Setup
                if (!branchSummary[branch]) {
                    branchSummary[branch] = { bills: 0, qty: 0, gw: 0, pw: 0, making: 0, total: 0 };
                }
                branchSummary[branch].bills += 1;
                branchSummary[branch].qty += qty;
                branchSummary[branch].gw += gw;
                branchSummary[branch].pw += pw;
                branchSummary[branch].making += making;
                branchSummary[branch].total += total;

                // Insert In-Table Monthly Partition Header & Subtotal Rows
                if (lastMonth !== month) {
                    if (lastMonth !== null) {
                        $('<tr class="month-subtotal-row bg-warning text-dark font-weight-bold" style="border-top:2px solid #666; border-bottom:3px solid #333;">' +
                            '<td colspan="5" class="text-right">Total for ' + lastMonth + ':</td>' +
                            '<td>' + monthQty + ' Pc(s)</td>' +
                            '<td>' + monthGW.toFixed(3) + ' g</td>' +
                            '<td>' + monthPW.toFixed(3) + ' g</td>' +
                            '<td>' + monthMaking.toFixed(2) + '</td>' +
                            '<td>' + monthTotal.toFixed(2) + '</td>' +
                            '<td colspan="13"></td>' +
                        '</tr>').insertBefore(row);
                    }

                    $('<tr class="month-header-row bg-secondary text-white font-weight-bold">' +
                        '<td colspan="23" style="font-size:15px;"><i class="fas fa-calendar-alt mr-2"></i>' + month + ' Purchases</td>' +
                    '</tr>').insertBefore(row);

                    lastMonth = month;
                    monthQty = 0; monthGW = 0; monthPW = 0; monthMaking = 0; monthTotal = 0;
                }

                monthQty += qty;
                monthGW += gw;
                monthPW += pw;
                monthMaking += making;
                monthTotal += total;

                if (i === rows.length - 1) {
                    $('<tr class="month-subtotal-row bg-warning text-dark font-weight-bold" style="border-top:2px solid #666; border-bottom:3px solid #333;">' +
                        '<td colspan="5" class="text-right">Total for ' + month + ':</td>' +
                        '<td>' + monthQty + ' Pc(s)</td>' +
                        '<td>' + monthGW.toFixed(3) + ' g</td>' +
                        '<td>' + monthPW.toFixed(3) + ' g</td>' +
                        '<td>' + monthMaking.toFixed(2) + '</td>' +
                        '<td>' + monthTotal.toFixed(2) + '</td>' +
                        '<td colspan="13"></td>' +
                    '</tr>').insertAfter(row);
                }
            });

            // Update Main Table Footer
            $('#gt_qty').html(grandQty + ' <b>Pc(s)</b>');
            $('#gt_gw').html(grandGW.toFixed(3) + ' <b>g</b>');
            $('#gt_pw').html(grandPW.toFixed(3) + ' <b>g</b>');
            $('#gt_making').text(grandMaking.toFixed(2));
            $('#gt_total').text(grandTotal.toFixed(2));

            // Render Monthly Summary Table
            var mHtml = '';
            var totalMBills = 0;
            $.each(monthlySummary, function(m, data) {
                totalMBills += data.bills;
                mHtml += '<tr>' +
                    '<td><b>' + m + '</b></td>' +
                    '<td>' + data.bills + '</td>' +
                    '<td>' + data.qty + ' Pc(s)</td>' +
                    '<td>' + data.gw.toFixed(3) + ' g</td>' +
                    '<td>' + data.pw.toFixed(3) + ' g</td>' +
                    '<td>' + data.making.toFixed(2) + '</td>' +
                    '<td>' + data.total.toFixed(2) + '</td>' +
                '</tr>';
            });
            $('#monthlySummaryTable tbody').html(mHtml);
            $('#ms_bills').text(totalMBills);
            $('#ms_qty').text(grandQty + ' Pc(s)');
            $('#ms_gw').text(grandGW.toFixed(3) + ' g');
            $('#ms_pw').text(grandPW.toFixed(3) + ' g');
            $('#ms_making').text(grandMaking.toFixed(2));
            $('#ms_total').text(grandTotal.toFixed(2));

            // Render Branch Summary Table
            var bHtml = '';
            var totalBBills = 0;
            $.each(branchSummary, function(b, data) {
                totalBBills += data.bills;
                bHtml += '<tr>' +
                    '<td><b>' + b + '</b></td>' +
                    '<td>' + data.bills + '</td>' +
                    '<td>' + data.qty + ' Pc(s)</td>' +
                    '<td>' + data.gw.toFixed(3) + ' g</td>' +
                    '<td>' + data.pw.toFixed(3) + ' g</td>' +
                    '<td>' + data.making.toFixed(2) + '</td>' +
                    '<td>' + data.total.toFixed(2) + '</td>' +
                '</tr>';
            });
            $('#branchSummaryTable tbody').html(bHtml);
            $('#bs_bills').text(totalBBills);
            $('#bs_qty').text(grandQty + ' Pc(s)');
            $('#bs_gw').text(grandGW.toFixed(3) + ' g');
            $('#bs_pw').text(grandPW.toFixed(3) + ' g');
            $('#bs_making').text(grandMaking.toFixed(2));
            $('#bs_total').text(grandTotal.toFixed(2));
        }
    });

    $('#table').on('click','.btndeleteviewbill', function() {

        var ptype = 16;
        var ptdh = $(this);
        var pid = $(this).attr("id");

        swal({
            title: "Are you sure?",
            text: "Once deleted, you will not be able to recover the bill !",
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
