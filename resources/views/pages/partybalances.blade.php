{{-- Port of partybalances.php --}}
@extends('layouts.app')

@use('App\Support\PartyBalanceDisplay', 'PB')
@use('App\Support\LegacyAccess')

@push('head')
  {{-- the look of this report (tokens, chips, summary strip), shared with the Filament page --}}
  <link rel="stylesheet" href="{{ asset('css/ej-party-balances.css') }}?v={{ @filemtime(public_path('css/ej-party-balances.css')) }}">
@endpush

@php
  // Look only (App\Support\PartyBalanceDisplay): the figures and the totals are the controller's, untouched.
  // Every amount cell keeps its legacy content ("-30.000 <b>g</b>") in a hidden .ej-pb-export span, which
  // is what Copy / CSV / Excel / PDF / Print export (orthogonal "export" data below).
  $metalName = $metalTabs->label() ?? 'metal';
  // the gram figures of a row by metal ("All metals": one per metal; else the tab's metal)
  $metalsOf = fn (array $metalsById, float $metal): array => $showmetal
      ? [($metalTabs->label() ?? 'Metal') => $metal]
      : array_combine(array_values($metalcolumns), array_map(fn ($id) => (float) ($metalsById[$id] ?? 0.0), array_keys($metalcolumns)));
  $summary = PB::summary(
      array_map(fn (array $r) => ['currency_base' => (float) $r['currency_base'], 'metals' => $metalsOf($r['metals'], (float) $r['metal'])], $rows),
      (float) $totalcurrencybalance, $metalsOf($totalmetals, (float) $totalmetalbalance), $amount_accuracy, $weight_accuracy);

  $gramCell = function (float $grams, string $speech) use ($weight_accuracy): string {
      return PB::amount($grams, $weight_accuracy, 'g', number_format($grams, $weight_accuracy).' <b>g</b>', $speech,
          PB::direction($grams, $weight_accuracy) !== PB::SETTLED);
  };
  $gramSpeech = fn (float $grams, string $party, string $metal): string => PB::speech(PB::direction($grams, $weight_accuracy), number_format(abs($grams), $weight_accuracy), 'g', $party, $metal);
  $moneyCell = function (float $money, ?string $abb, string $speech, bool $chip) use ($amount_accuracy): string {
      return PB::amount($money, $amount_accuracy, (string) $abb, number_format($money, $amount_accuracy).' <b>'.e($abb).'</b>', $speech, $chip);
  };

  // the existing screens a row links to, each only for a user who may open it
  $canReminder = LegacyAccess::can('reminder.create');
  $canMoney = LegacyAccess::allows('entertransactionc');
  $canMetal = LegacyAccess::allows('entertransactionm');
  $canStatement = LegacyAccess::allows('partystatement');

  // a party's statement keeps the report's dates and the open metal tab (a metal tab of the statement: grams only)
  $statementQuery = array_filter([
      'fromdate' => $getfromdate,
      'todate' => $gettodate,
      'metal' => $metalTabs->show() ? $metalTabs->current : null,
  ], fn ($v) => $v !== null && $v !== '');
  $statementOf = fn (int $party): string => url('/partystatement').'?'.http_build_query(['id' => $party] + $statementQuery);

  // on paper (partials.party-balances-print-head): as of the To date, today without one
  $asOf = date('d/M/Y', strtotime((string) todbdate($gettodate, date('Y-m-d'))));
@endphp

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
    <section class="content ej-pb">

      @include('partials.party-balances-print-head', ['title' => $metalTabs->title('Party Balances'), 'tab' => $metalTabs->label(), 'asOf' => $asOf, 'showZero' => $showzero != 0, 'printedBy' => $rowuser->username ?? null])

      <!-- Default box -->
      <div class="card ej-pb-card">
        <div class="card-header ej-pb-card-header">
          <h3 class="card-title">{{ $metalTabs->title('Party Balances') }}</h3>

          <button id="showhidezero" type="button" class="btn ej-pb-toggle" aria-pressed="{{ $showzero == 0 ? 'false' : 'true' }}" style="float:right">
            @if ($showzero == 0)
              Show Zero
            @else
              Hide Zero
            @endif
          </button>

        </div>
        <div class="card-body">

        <div class="daterangefilter ej-pb-filters">

        <div class="row">

        <div class="col-md-5">
          <div class="input-group">
              <div class="input-group-prepend">
                    <span class="input-group-text"><b>From</b></span>
                  </div>
                  <input type="text" class="form-control"  id="fromdate" value="{{ $getfromdate }}"  autocomplete="off" placeholder="dd/mm/yyyy" required>
                  <div class="input-group-prepend">
                    <span class="input-group-text"><i class="fas fa-calendar"></i></span>
                  </div>

          </div>
        </div>

        <div class="col-md-5">
          <div class="input-group">

                  <div class="input-group-prepend">
                    <span class="input-group-text"><i class="fas fa-calendar"></i></span>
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
            <button type="button" class="btn btn-default" style="width:100%" onclick="window.location = window.location.pathname;">Clear</button>
      </div>

      </div>
        </div>

        {{-- one tab per metal the branch trades, "All metals" (money + a gram column per metal) first (App\Support\MetalTabs) --}}
        @include('partials.metal-tabs', ['metalTabs' => $metalTabs])

        {{-- the open tab at a glance: net (the GRAND TOTAL below), to receive / to pay, each metal on its own --}}
        @include('partials.party-balances-summary', ['summary' => $summary, 'baseCurrency' => $basecurrencyabb, 'amountAccuracy' => $amount_accuracy, 'weightAccuracy' => $weight_accuracy, 'showZero' => $showzero != 0])

        <table class="table ej-pb-table" id="table" width="100%" >

            <thead>
                <tr>
                    <th>Type</th>
                    <th>Name</th>
                    @if ($showmetal)
                    <th>{{ $metalTabs->label() !== null ? $metalTabs->label().' Balance' : 'Metal Balance' }}</th>
                    @endif
                    @foreach ($metalcolumns as $metallabel)
                    <th>{{ $metallabel }} Balance (g)</th>
                    @endforeach
                    <th>Currency Balance</th>
                    <th>Last change</th>
                    <th><span class="ej-pb-sr">Actions</span></th>
                </tr>
            </thead>

            <tbody>
                @foreach ($rows as $r)
                    @php
                      $rowparty = $r['row'];
                      $party = (string) $rowparty->party_name;
                      $context = PB::context((float) $r['currency'], array_values($metalsOf($r['metals'], (float) $r['metal'])), $amount_accuracy, $weight_accuracy);
                      $moneyDirection = PB::direction((float) $r['currency'], $amount_accuracy);
                      $statementUrl = $statementOf((int) $rowparty->id);
                      // money: Enter Transaction with Receive (2) / Pay (1) and the party's branch preset; metal: Enter Transaction (metal)
                      $paymentUrl = fn (int $type): ?string => $context['source'] === 'metal'
                          ? ($canMetal ? url('/entertransactionm').'?'.http_build_query(['branch' => (int) $rowparty->branch]) : null)
                          : ($canMoney ? url('/entertransactionc').'?'.http_build_query(['branch' => (int) $rowparty->branch, 'type' => $type]) : null);
                    @endphp
                    <tr class="ej-pb-row ej-pb-row--{{ $context['direction'] }}">
                        <td><b>{{ $r['type'] }}</b></td>
                        <td class="ej-pb-name"><span class="ej-pb-export" hidden><b>{{ $r['branchname'] }}</b> : {{ $r['partyname'] }} ({{ $r['currencyabb'] }})</span><a class="ej-pb-party" href="{{ $statementUrl }}">{{ $party }}</a><span class="ej-pb-meta">{{ implode(' · ', array_filter([(string) $r['branchname'], (string) $rowparty->contact_number, (string) $r['currencyabb']], 'strlen')) }}</span></td>
                        @if ($showmetal)
                        <td>{!! $gramCell((float) $r['metal'], $gramSpeech((float) $r['metal'], $party, $metalName)) !!}</td>
                        @endif
                        @foreach ($metalcolumns as $id => $metallabel)
                        <td>{!! $gramCell((float) $r['metals'][$id], $gramSpeech((float) $r['metals'][$id], $party, $metallabel)) !!}</td>
                        @endforeach
                        <td>{!! $moneyCell((float) $r['currency'], $r['currencyabb'], PB::speech($moneyDirection, number_format(abs((float) $r['currency']), $amount_accuracy), (string) $r['currencyabb'], $party),
                            $moneyDirection !== PB::SETTLED || $context['direction'] === PB::SETTLED) !!}</td>
                        <td class="ej-pb-last" data-order="{{ PB::lastChangeKey($r['lastchange']) }}">{{ PB::lastChange($r['lastchange']) }}</td>
                        <td>
                          <div class="ej-pb-actions">
                            @if ($context['direction'] === PB::RECEIVE)
                              @if ($canReminder)
                                <button type="button" class="ej-pb-btn ej-pb-btn--primary" data-toggle="modal" data-target="#addremindermodal" data-backdrop="static" data-keyboard="false" aria-label="Send a reminder to {{ $party }}">Send Reminder</button>
                              @endif
                              @if ($url = $paymentUrl(2))
                                <a class="ej-pb-btn ej-pb-btn--secondary" href="{{ $url }}" aria-label="Record a payment from {{ $party }}">Record Payment</a>
                              @endif
                            @elseif ($context['direction'] === PB::PAY)
                              @if ($url = $paymentUrl(1))
                                <a class="ej-pb-btn ej-pb-btn--primary" href="{{ $url }}" aria-label="Record a payment to {{ $party }}">Record Payment</a>
                              @endif
                            @endif
                            {{-- every row: the party's statement (on a settled row it is the only action, where View Ledger was) --}}
                            @if ($canStatement)
                              <a class="ej-pb-btn ej-pb-btn--secondary" href="{{ $statementUrl }}" aria-label="Statement of {{ $party }}">Statement</a>
                            @endif
                            <a class="ej-pb-icon-link" href="{{ url('/partystatement1?id='.$rowparty->id) }}" title="Compact statement" aria-label="Compact statement of {{ $party }}"><i class="fas fa-file-alt" aria-hidden="true"></i></a>
                          </div>
                        </td>
                    </tr>
                @endforeach
            </tbody>

            {{-- the one overall total (no TOTAL per party type). The first row is the legacy total exactly as
                 before: every export and Print take their footer from it (footer: true); on screen it is
                 hidden and the second row shows the same figures with their direction. --}}
            <tfoot>
                <tr>
                    <th></th>
                    <th>GRAND TOTAL</th>
                    @if ($showmetal)
                    <th>{{ number_format($totalmetalbalance, $weight_accuracy) }} <b>g</b></th>
                    @endif
                    @foreach ($metalcolumns as $id => $metallabel)
                    <th>{{ number_format($totalmetals[$id], $weight_accuracy) }} <b>g</b></th>
                    @endforeach
                    <th>{{ number_format($totalcurrencybalance, $amount_accuracy) }} <b>{{ $basecurrencyabb }}</b></th>
                    <th></th>
                    <th class="ej-pb-actions-col"></th>
                </tr>
                <tr class="ej-pb-total-row">
                    <th></th>
                    <th><span class="ej-pb-total-label">Grand total</span></th>
                    @if ($showmetal)
                    @php($dir = PB::direction((float) $totalmetalbalance, $weight_accuracy))
                    <th>{!! PB::amount((float) $totalmetalbalance, $weight_accuracy, 'g', '', 'Net '.$metalName.' of all parties: '.PB::label($dir).' '.number_format(abs((float) $totalmetalbalance), $weight_accuracy).' g') !!}</th>
                    @endif
                    @foreach ($metalcolumns as $id => $metallabel)
                    @php($dir = PB::direction((float) $totalmetals[$id], $weight_accuracy))
                    <th>{!! PB::amount((float) $totalmetals[$id], $weight_accuracy, 'g', '', 'Net '.$metallabel.' of all parties: '.PB::label($dir).' '.number_format(abs((float) $totalmetals[$id]), $weight_accuracy).' g') !!}</th>
                    @endforeach
                    @php($dir = PB::direction((float) $totalcurrencybalance, $amount_accuracy))
                    <th>{!! PB::amount((float) $totalcurrencybalance, $amount_accuracy, (string) $basecurrencyabb, '', 'Net balance of all parties: '.PB::label($dir).' '.number_format(abs((float) $totalcurrencybalance), $amount_accuracy).' '.$basecurrencyabb) !!}</th>
                    <th></th>
                    <th class="ej-pb-actions-col"></th>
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

    // the title names the open metal tab; "All metals" has a gram column per metal (App\Support\MetalTabs).
    // every column but the actions (Last change included)
    var title = @json($metalTabs->title('Party Balances'));
    var columns = {!! json_encode(range(0, 3 + ($showmetal ? 1 : 0) + count($metalcolumns))) !!};
    // the amount columns (after Type and Name), Last change (sorts on its data-order, Y-m-d H:i:s) and the actions column (the last)
    var amounts = {!! json_encode(range(2, 1 + ($showmetal ? 1 : 0) + count($metalcolumns) + 1)) !!};
    var lastchange = {{ 3 + ($showmetal ? 1 : 0) + count($metalcolumns) }};
    var actions = {{ 4 + ($showmetal ? 1 : 0) + count($metalcolumns) }};
    // the dates and Show Zero keep the open tab
    var metal = @json($metalTabs->show() ? '&metal='.urlencode($metalTabs->current) : '');

    // Export (orthogonal "export") and sorting read the legacy cell kept in .ej-pb-export, so the files hold
    // exactly what they did before the chips; the amounts sort as numbers.
    var legacyCell = function (data, type) {
        if (type !== 'export' && type !== 'sort' && type !== 'type') {
            return data;
        }
        var kept = $('<div>').html(data).find('.ej-pb-export');
        var html = kept.length ? kept.html() : data;
        if (type === 'export') {
            return html;
        }
        var text = String(html).replace(/<[^>]*>/g, '');
        var number = parseFloat(text.replace(/,/g, ''));
        return /^\s*-?[\d,]+(\.\d+)?\s/.test(text) && !isNaN(number) ? number : text;
    };
    var exportOptions = {columns: columns, orthogonal: 'export'};

    var table = $('#table').DataTable( {
        // one table (header, rows and the GRAND TOTAL stay aligned) that scrolls sideways in its own box
        dom: "Bfr<'ej-pb-scroll't>ip",
        paging : false,
        "order": [0,'desc'],
        columnDefs: [
            { targets: 1, render: legacyCell },
            { targets: amounts, render: legacyCell, className: 'ej-pb-num-col' },
            { targets: lastchange, className: 'ej-pb-last-col' },
            { targets: actions, orderable: false, searchable: false, className: 'ej-pb-actions-col' }
        ],
        language: {
            emptyTable: @json($showzero == 0 ? 'Every party is settled — nobody owes you and you owe nobody. Show Zero lists them all.' : 'No customer or supplier parties yet.'),
            zeroRecords: 'No party matches your search.',
            searchPlaceholder: 'Name, number or branch'
        },

        rowGroup: {
        dataSrc:[0],
        // a quiet label per party type, with its number of parties
        startRender: function (rows, group) {
            var name = $('<div>').html(group).text();
            return $('<span class="ej-pb-group-label"/>').text(name + ' · ' + rows.count() + (rows.count() === 1 ? ' party' : ' parties'));
        }
    },
        buttons: [
    { extend: 'copy', className: 'btn btn-primary glyphicon glyphicon-duplicate', exportOptions: exportOptions, title : title, footer : true  },
    { extend: 'csv', className: 'btn btn-primary glyphicon glyphicon-save-file', exportOptions: exportOptions, title : title, footer : true   },
    { extend: 'excel', className: 'btn btn-primary glyphicon glyphicon-list-alt', exportOptions: exportOptions, title : title, footer : true  },
    { extend: 'pdf', className: 'btn btn-primary glyphicon glyphicon-file', exportOptions: exportOptions, title : title, footer : true   },
    // Print: the page itself as it stands (open tab, dates, Show Zero, search and sort) with the company
    // header of partials.party-balances-print-head and the @media print rules of ej-party-balances.css —
    // the same sheet Ctrl+P prints
    { text: 'Print', className: 'btn btn-primary glyphicon glyphicon-print ej-pb-print-btn', action: function () { window.print(); } }
]
    });

    table.column(0).visible(false)

    // ?print=1 opens the print dialog once the table is drawn (as the other Classic reports)
    @if (request()->boolean('print'))
    window.setTimeout(function () { window.print(); }, 600);
    @endif


    $('#fromdate,#todate').datepicker({
       todayBtn: "linked",
       autoclose: true,
       todayHighlight: true,
       format: 'dd/mm/yyyy',

   })

   $("#filterbydate").on("click", function () {

    window.location = window.location.pathname+"?fromdate="+$('#fromdate').val()+"&todate="+$('#todate').val()+metal;

   });

   $("#showhidezero").on("click", function () {


var showhidezero = {{ $showzero == 0 ? 0 : 1 }};

if(showhidezero == 0 || showhidezero == ""){
  showhidezero = 1;
}else{
  showhidezero = 0;

}

  window.location = window.location.pathname+"?showzero="+showhidezero+"&fromdate="+$('#fromdate').val()+"&todate="+$('#todate').val()+metal;

});





});
</script>
@endpush
