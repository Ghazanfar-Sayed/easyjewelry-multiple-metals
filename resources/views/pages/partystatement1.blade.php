{{-- Port of partystatement1.php --}}
@extends('layouts.app')

@push('head')
<style>
#statementtable thead th {
  text-align: center;
  vertical-align: middle;
}
</style>
@endpush

@section('content')
  <!-- Content Wrapper. Contains page content -->
  <div class="content-wrapper">
    <!-- Content Header (Page header) -->
    <section class="content-header">
      <div class="container-fluid">
        <div class="row mb-2">
          <div class="col-sm-6">
            <h1>Report</h1>
          </div>
        </div>
      </div><!-- /.container-fluid -->
    </section>

    <!-- Main content -->
    <section class="content">

      <!-- Default box -->
      <div class="card">
        <div class="card-header">
          <h3 class="card-title">{{ $metalTabs->title('Party Statement') }}</h3>
          <h3 class="card-title" style="float:right"><b>{{ $branchname }}</b> : {{ $partyname }} ({{ $currencyabb }})</h3>

        </div>
        <div class="card-body">
        <div class="daterangefilter">

        <div class="row">

        <div class="col-md-5">
        <div class="input-group">
            <div class="input-group-prepend">
                    <span class="input-group-text"><b>From</b></span>
                </div>
                <input type="text" class="form-control"  id="fromdate" value="{{ $getfromdate }}"  autocomplete="off" placeholder="dd/mm/yyyy" required>
                <div class="input-group-prepend">
                    <span class="input-group-text"><i class="fas fa-calendar" style="color:black"></i></span>
                </div>

        </div>
        </div>

        <div class="col-md-5">
        <div class="input-group">

                <div class="input-group-prepend">
                    <span class="input-group-text"><i class="fas fa-calendar" style="color:black"></i></span>
                </div>
                <input type="text" class="form-control"  id="todate" value="{{ $gettodate }}"  autocomplete="off" placeholder="dd/mm/yyyy" required>
                <div class="input-group-append">
                    <span class="input-group-text"><b>To&nbsp;&nbsp;</b></span>
                </div>
        </div>
        </div>

        <div class="col-md-1">
            <button type="button" class="btn btn-warning" style="width:100%" id="filterbydate">Filter</button>
        </div>
        <div class="col-md-1">
            <button type="button" class="btn btn-danger" style="width:100%" onclick="window.location = window.location.pathname+'?id={{ $id }}';">Clear</button>
        </div>

        </div>
        </div>

        <input type="hidden" class="partycurrency" value=" {{ $currencyabb }}">

        <br>
        {{-- one tab per metal the party's branch trades, "All metals" first (App\Support\MetalTabs) --}}
        @include('partials.metal-tabs', ['metalTabs' => $metalTabs])

        @if ($tab !== null)
          @include('partials.partystatement-tab')
        @else
        <br>
        <!--<button type="button" class="btn btn-secondary togglegrossbutton" style="float:right">Hide Gross Details</button>-->

        <button type="button" id="exportpdf" class="btn btn-secondary"  style="float:right">PDF</button>
        <br>
        <br>

        <br>
        <table id="statementtable" class="table table-bordered" id="table" width="100%" >

            <thead>
                <tr>

                    <th rowspan="2">Date</th>
                    <th rowspan="2">Type</th>
                    <th rowspan="2">ID</th>
                    <th rowspan="2">Reference</th>
                    <th colspan="3">Pure Weight (g)</th>
                    <th colspan="3">Amount ({{ $currencyabb }})</th>
                    <th rowspan="2">Edit</th>

                </tr>
                <tr>

                    <th>Debit</th>
                    <th>Credit</th>
                    <th>Balance</th>
                    <th>Debit</th>
                    <th>Credit</th>
                    <th>Balance</th>

                </tr>
            </thead>

            <tbody>
                  <tr>
                                <td data-sort="0"><font color="green">-</font></td>
                                <td>Opening Balance</td>
                                <td>-</td>
                                <td>-</td>
                                <td class="metaldebit"><font color="green">{{ number_format($opening['metal_debit'], $weight_accuracy) }} <b>g</b></font></td>
                                <td class="metalcredit"><font color="red">{{ number_format($opening['metal_credit'], $weight_accuracy) }} <b>g</b></font></td>
                                <td class="metalbalance"><font >{{ number_format($opening['metal_balance'], $weight_accuracy) }} <b>g</b>{!! $opening['metal_balance'] < 0 ? '<b> CR </b>' : '<b> DR </b>' !!}</font></td>



                                <td class="currencydebit"><font color="green">{{ number_format($opening['currency_debit'], $amount_accuracy) }} <b>{{ $currencyabb }}</b></font></td>
                                <td class="currencycredit"><font color="red">{{ number_format($opening['currency_credit'], $amount_accuracy) }} <b>{{ $currencyabb }}</b></font></td>
                                <td class="currencybalance"><font>{{ number_format($opening['currency_balance'], $amount_accuracy) }} <b>{{ $currencyabb }}</b>{!! $opening['currency_balance'] < 0 ? '<b> CR </b>' : '<b> DR </b>' !!}</font></td>

                                <td></td>




                                </tr>

                @foreach ($rows as $r)
                  <tr>
                            <td data-sort="{{ $r['date'] ? strtotime($r['date']) : 0 }}"><font color="green""><b>{{ $r['date'] ? date("d/M/Y", strtotime($r['date'])) : '-' }}<b></font></td>
                            <td>{{ $r['type1'] ?? $r['type'] }}</td>
                            <td><b>{{ $r['id'] }}</b></td>
                            <td>{{ $r['reference'] }}</td>
                            <td class="metaldebit"><font color="green">{{ number_format($r['metal_debit'], $weight_accuracy) }} <b>g</b></font></td>
                            <td class="metalcredit"><font color="red">{{ number_format($r['metal_credit'], $weight_accuracy) }} <b>g</b></font></td>
                            <td class="metalbalance"></td>



                            <td class="currencydebit"><font color="green">{{ number_format($r['currency_debit'], $amount_accuracy) }} <b>{{ $currencyabb }}</b></font></td>
                            <td class="currencycredit"><font color="red">{{ number_format($r['currency_credit'], $amount_accuracy) }} <b>{{ $currencyabb }}</b></font></td>
                            <td class="currencybalance"></td>

                            <td>
                            {!! $r['edit'] !!}
                            </td>

                            </tr>
                @endforeach



            </tbody>

            <tfoot>


                    <tr>
                    <th colspan="4"></th>
                    <th></th>
                    <th></th>

                    <th class="finalpbalance" style="text-align:center">{{ number_format($balance[1], $weight_accuracy) }} <b>g</b>{!! $balance[1] < 0 ? '<b> CR </b>' : '<b> DR </b>' !!}</th>
                    <th></th>
                    <th></th>
                    <th class="finalbalance" style="text-align:center">{{ number_format($balance[2], $amount_accuracy) }} <b>{{ $currencyabb }}</b>{!! $balance[2] < 0 ? '<b> CR </b>' : '<b> DR </b>' !!}</th>
                    <th></th>

                    </tr>


            </tfoot>



        </table>
        @endif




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







    $('#fromdate,#todate').datepicker({
       todayBtn: "linked",
       autoclose: true,
       todayHighlight: true,
       format: 'dd/mm/yyyy',

   })

   $("#filterbydate").on("click", function () {

    window.location = window.location.pathname+"?id={{ $id }}"+"&fromdate="+$('#fromdate').val()+"&todate="+$('#todate').val(){!! $metalTabs->show() ? '+'.json_encode('&metal='.$metalTabs->current) : '' !!};

   });

    var weight_accuracy = {{ $weight_accuracy }};
  var amount_accuracy = {{ $amount_accuracy }};


  // a metal tab has its own table (partials.partystatement-tab); the legacy ledger is set up below
  var legacyledger = {{ $tab === null ? 'true' : 'false' }};

  var $table = $('#statementtable');
  var $tbody = $table.find('tbody');

  // Change this to the column index you want to sort by
  var sortColumnIndex = 0; // e.g., 0 = Date

  var $rows = $tbody.find('tr').get();

  $rows.sort(function (a, b) {
    var aText = $(a).children('td').eq(sortColumnIndex).text().trim();
    var bText = $(b).children('td').eq(sortColumnIndex).text().trim();

    // Try to parse as date
    var aDate = Date.parse(aText);
    var bDate = Date.parse(bText);

    if (!isNaN(aDate) && !isNaN(bDate)) {
      return aDate - bDate; // Ascending date
    }

    // Try numeric
    var aNum = parseFloat(aText.replace(/[^\d.-]/g, ''));
    var bNum = parseFloat(bText.replace(/[^\d.-]/g, ''));

    if (!isNaN(aNum) && !isNaN(bNum)) {
      return aNum - bNum;
    }

    // Fallback: string comparison
    return aText.localeCompare(bText);
  });

  // Reattach sorted rows
  $.each($rows, function (index, row) {
    $tbody.append(row);
  });



     if (legacyledger) $('tr').each(function() {

          var tr = $(this);
                if(tr.index() == 0){
                    return;
                }
          var prevtr = tr.prev();

          var prevbalancemetal = parseFloat(prevtr.find(".metalbalance").text().replace(/[^0-9.-]/g, ''));
          var metaldebit = parseFloat(tr.find(".metaldebit").text().replace(/[^0-9.-]/g, ''));
          var metalcredit = parseFloat(tr.find(".metalcredit").text().replace(/[^0-9.-]/g, ''));


          var gprevbalancemetal = parseFloat(prevtr.find(".gmetalbalance").text().replace(/[^0-9.-]/g, ''));
          var gmetaldebit = parseFloat(tr.find(".gmetaldebit").text().replace(/[^0-9.-]/g, ''));
          var gmetalcredit = parseFloat(tr.find(".gmetalcredit").text().replace(/[^0-9.-]/g, ''));

          var prevbalancecurrency = parseFloat(prevtr.find(".currencybalance").text().replace(/[^0-9.-]/g, ''));
          var currencydebit = parseFloat(tr.find(".currencydebit").text().replace(/[^0-9.-]/g, ''));
          var currencycredit = parseFloat(tr.find(".currencycredit").text().replace(/[^0-9.-]/g, ''));

          var metalbalance = (Number(prevbalancemetal) + (Number(metaldebit) - Number(metalcredit) ) ).toFixed(weight_accuracy) ;

          var gmetalbalance = (Number(gprevbalancemetal) + (Number(gmetaldebit) - Number(gmetalcredit) ) ).toFixed(weight_accuracy) ;

          var currencybalance = (Number(prevbalancecurrency) + (Number(currencydebit) - Number(currencycredit) ) ).toFixed(amount_accuracy)


          tr.find('.metalbalance').html("<font>"+Intl.NumberFormat('en-US').format(metalbalance)+" <b>g</b> "+(metalbalance <0 ? '<b> CR </b>' : '<b> DR </b>')+"</font>")

         tr.find('.gmetalbalance').html("<font>"+Intl.NumberFormat('en-US').format(gmetalbalance)+" <b>g</b>"+(gmetalbalance <0 ? '<b> CR </b>' : '<b> DR </b>')+"</font>")


          tr.find('.currencybalance').html("<font>"+Intl.NumberFormat('en-US').format(currencybalance)+" <b>"+$(".partycurrency").val()+"</b>"+(currencybalance <0 ? '<b> CR </b>' : '<b> DR </b>')+"</font>")




    });


    $('#exportpdf').on('click', function () {
    const customerName = {!! json_encode($partyname.' ('.$currencyabb.')') !!}; // Replace with dynamic name if needed
    const { jsPDF } = window.jspdf;
    const doc = new jsPDF('landscape');

    // Header text
    doc.setFontSize(11);


    // Custom 2-row table header (without Edit column)
    const head = [
       [
        {
          content: 'STATEMENT OF ACCOUNT',
          colSpan: 4,
          styles: { halign: 'left', lineWidth: { right: 0 }, fillColor:[255,255,255] }
        },
        {
          content: `${customerName}`,
          colSpan: 6,
          styles: { halign: 'right', lineWidth: { left: 0 }, fillColor:[255,255,255]  }
        }
      ],
      [
        { content: 'Date', rowSpan: 2 },
        { content: 'Type', rowSpan: 2 },
        { content: 'ID', rowSpan: 2 },
        { content: 'Reference', rowSpan: 2 },
        { content: 'Pure Weight (g)', colSpan: 3, styles: { halign: 'center' } },
        { content: 'Amount', colSpan: 3, styles: { halign: 'center' } }
      ],
      ['Debit', 'Credit', 'Balance', 'Debit', 'Credit', 'Balance']
    ];


    // Table body from your HTML table
    const body = [];
    $('#statementtable tbody tr').each(function () {
      const row = [];
      $(this).find('td').each(function (i) {
          if (i > 9) return; // only take first 10 columns (0-9)

        // Skip the Edit column (last one = index 10)
          row.push($(this).text().trim());

      });
      if (row.length > 0) {
        body.push(row);
      }
    });


    // Footer row with merged cells
    const foot = [

      [
        { content: '', colSpan: 4 },
        { content: $(".finalpbalance").text(), colSpan: 3, styles: { halign: 'center', fontStyle: 'bold' } },
        { content: $(".finalbalance").text(), colSpan: 3, styles: { halign: 'center', fontStyle: 'bold' } }


      ]
    ];

    // Generate the PDF table
    doc.autoTable({
      head: head,
      body: body,
      foot: foot,
      startY: 16,
      theme: 'grid',
      styles: {
        fontSize: 8,
        cellPadding: 2,
        valign: 'middle',
        lineColor: 0,
        lineWidth: 0.1
      },
      headStyles: {
        fontStyle: 'bold',
        fillColor: [230, 230, 230],
        textColor: 20,
        halign: 'center',
        valign: 'middle'
      },
      footStyles: {
        fillColor: [255, 255, 255],
        textColor: 20,
        fontStyle: 'bold',
        halign: 'right',
        lineWidth: 0.1,
        valign: 'middle'
      }
    });

    // Save the PDF
    doc.save(customerName+'.pdf');
  });







});
</script>
@endpush
