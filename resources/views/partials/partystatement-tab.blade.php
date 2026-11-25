{{--
  The open metal tab of the Classic party statements (partystatement, partystatement1 —
  PartystatementController, App\Services\PartyStatementMetals), in place of the legacy ledger:
   - "All metals": the currency ledger — the rows that move money, no gram column;
   - a metal: that metal's ledger in grams only — its opening, the rows that move it with its pure
     weight (no gross: it is not split by metal), the running gram balance and that metal's closing;
     no currency column (money lives on "All metals" only).
  The balances are worked out on the server, so the rows are not re-sorted on the page.

  @include('partials.partystatement-tab')   with $metalTabs, $tab, $tabtitle, $currencyabb, accuracies
--}}
@php
  $metalTab = ! $metalTabs->isAll();
  $metalName = (string) $metalTabs->label();
  $drcr = fn ($v) => (float) $v < 0 ? ' <b>CR</b>' : ' <b>DR</b>';
@endphp
<table id="statementtabtable" class="table table-bordered" width="100%">
  <thead>
    <tr>
      <th>Date</th>
      <th>Type</th>
      <th>ID</th>
      <th>Reference</th>
      @if ($metalTab)
        <th>{{ $metalName }} Debit (pure)</th>
        <th>{{ $metalName }} Credit (pure)</th>
        <th>{{ $metalName }} Balance (pure)</th>
      @else
        <th>Currency Debit</th>
        <th>Currency Credit</th>
        <th>Currency Balance</th>
      @endif
      <th>Edit</th>
    </tr>
  </thead>
  <tbody>
    @foreach ($tab['rows'] as $r)
      <tr @if ($r['date'] === null && $r['type'] === 'Opening Balance') style="font-weight:bold" @endif>
        <td><font color="green"><b>{{ $r['date'] ? date('d/M/Y', strtotime($r['date'])) : '-' }}</b></font></td>
        <td>{{ $r['type1'] ?? $r['type'] }}</td>
        <td><b>{{ $r['id'] ?? $r['doc_id'] ?? '-' }}</b></td>
        <td>{{ $r['reference'] ?? '' }}</td>
        @if ($metalTab)
          <td><font color="green">{{ number_format((float) $r['metal_debit'], $weight_accuracy) }} <b>g</b></font></td>
          <td><font color="red">{{ number_format((float) $r['metal_credit'], $weight_accuracy) }} <b>g</b></font></td>
          <td>{{ number_format((float) $r['metal_balance'], $weight_accuracy) }} <b>g</b>{!! $drcr($r['metal_balance']) !!}</td>
        @else
          <td><font color="green">{{ number_format((float) $r['currency_debit'], $amount_accuracy) }} <b>{{ $currencyabb }}</b></font></td>
          <td><font color="red">{{ number_format((float) $r['currency_credit'], $amount_accuracy) }} <b>{{ $currencyabb }}</b></font></td>
          <td>{{ number_format((float) $r['currency_balance'], $amount_accuracy) }} <b>{{ $currencyabb }}</b>{!! $drcr($r['currency_balance']) !!}</td>
        @endif
        <td>{!! $r['edit'] ?? '' !!}</td>
      </tr>
    @endforeach
  </tbody>
  <tfoot>
    <tr>
      <th colspan="4">{{ $metalTab ? $metalName.' Closing Balance' : 'Closing Balance' }}</th>
      @if ($metalTab)
        <th></th>
        <th></th>
        <th style="text-align:center">{{ number_format((float) $tab['closing_metal'], $weight_accuracy) }} <b>g</b>{!! $drcr($tab['closing_metal']) !!}</th>
      @else
        <th></th>
        <th></th>
        <th style="text-align:center">{{ number_format((float) $tab['closing_currency'], $amount_accuracy) }} <b>{{ $currencyabb }}</b>{!! $drcr($tab['closing_currency']) !!}</th>
      @endif
      <th></th>
    </tr>
  </tfoot>
</table>

@push('scripts')
<script>
$(document).ready(function () {
    // the running balances come from the server: keep the rows in their order
    var tabtitle = @json($tabtitle);
    var columns = ':not(:last-child)';
    $('#statementtabtable').DataTable({
        "scrollX": true,
        dom: 'Bfrtip',
        paging: false,
        ordering: false,
        buttons: [
            { extend: 'copy', className: 'btn btn-primary glyphicon glyphicon-duplicate', exportOptions: {columns: columns}, title: tabtitle, footer: true },
            { extend: 'csv', className: 'btn btn-primary glyphicon glyphicon-save-file', exportOptions: {columns: columns}, title: tabtitle, footer: true },
            { extend: 'excel', className: 'btn btn-primary glyphicon glyphicon-list-alt', exportOptions: {columns: columns}, title: tabtitle, footer: true },
            { extend: 'pdf', className: 'btn btn-primary glyphicon glyphicon-file', exportOptions: {columns: columns}, title: tabtitle, footer: true, orientation: 'landscape' },
            { extend: 'print', className: 'btn btn-primary glyphicon glyphicon-print', exportOptions: {columns: columns}, title: tabtitle, footer: true, orientation: 'landscape' }
        ]
    });
});
</script>
@endpush
