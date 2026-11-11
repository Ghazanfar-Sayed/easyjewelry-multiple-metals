{{--
    FTA plan F15: what an FTA Audit File holds and its self-check — shared by the panel
    (filament/pages/reports/fta-audit-file) and the classic page (pages/ftaauditfile).
    Needs: $data (FafExportService::build()), $problems (FafExportService::check()), $money (fn float → string).
--}}
@php
    $sum = fn (array $lines, string $field): float => array_sum(array_map(fn ($l) => round((float) $l[$field], 2), $lines));
    $tables = [
        ['Purchases (PurcData)', 'bills, purchase returns, expense cheques with VAT', count($data['purchases']), $sum($data['purchases'], 'PurchaseValueAED'), $sum($data['purchases'], 'VATValueAED')],
        ['Supplies (SuppData)', 'invoices and sales returns', count($data['supplies']), $sum($data['supplies'], 'SupplyValueAED'), $sum($data['supplies'], 'VATValueAED')],
        ['General ledger (GLData)', 'debits / credits', count($data['ledger']), $data['ledger_debit'], $data['ledger_credit']],
    ];
@endphp

<div style="margin-bottom: 1rem;">
  <div><strong>{{ $data['company']['TaxablePersonNameEn'] }}</strong>
    @if ($data['company']['TaxablePersonNameAr'] !== '') · <span dir="rtl">{{ $data['company']['TaxablePersonNameAr'] }}</span>@endif</div>
  <div>TRN {{ $data['company']['TRN'] !== '' ? $data['company']['TRN'] : '—' }}
    @if ($data['company']['TaxAgencyName'] !== '') · Tax agency {{ $data['company']['TaxAgencyName'] }} ({{ $data['company']['TAN'] }})@endif
    @if ($data['company']['TaxAgentName'] !== '') · Tax agent {{ $data['company']['TaxAgentName'] }} ({{ $data['company']['TAAN'] }})@endif</div>
  <div>{{ $data['company']['ProductVersion'] }} · {{ \App\Services\FafExportService::VERSION }}</div>
</div>

<table class="table table-sm table-bordered w-full text-sm" style="max-width: 46rem;">
  <thead>
    <tr><th class="text-left">Table</th><th class="text-right">Lines</th><th class="text-right">Value (AED)</th><th class="text-right">VAT (AED)</th></tr>
  </thead>
  <tbody>
    @foreach ($tables as [$label, $hint, $count, $value, $vat])
      <tr>
        <td>{{ $label }}<br><small style="opacity: .7;">{{ $hint }}</small></td>
        <td class="text-right">{{ $count }}</td>
        <td class="text-right">{{ $money($value) }}</td>
        <td class="text-right">{{ $money($vat) }}</td>
      </tr>
    @endforeach
  </tbody>
</table>

@if ($problems === [])
  <p style="color: #15803d;">Self-check passed: the footers equal their lines, the general ledger balances and every line has a tax code.</p>
@else
  <div style="color: #b91c1c;">
    <p><strong>The file cannot be created until these are fixed:</strong></p>
    <ul style="list-style: disc; padding-left: 1.5rem;">
      @foreach ($problems as $problem)<li>{{ $problem }}</li>@endforeach
    </ul>
  </div>
@endif
