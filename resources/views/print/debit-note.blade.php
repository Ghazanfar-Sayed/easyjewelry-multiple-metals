{{-- FTA plan F8: a tax debit note (App\Support\DebitNote), printed from both UIs (Pages\DebitnoteController::print).
     Needs: $note (tbl_invoice row), $tax (App\Support\TaxInvoice), $correction (DebitNote::correction()). --}}
@php($accuracy = (int) cfg('amount_accuracy'))
@php($money = fn ($v) => number_format((float) $v, $accuracy))
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title>{{ $tax->title() }} {{ \App\Support\DebitNote::number($note) }}</title>
  <style>
    body { font: 11pt Tahoma, Arial, sans-serif; color: #000; background: #fff; margin: 0 auto; max-width: 780px; padding: 18px; }
    .head { display: flex; justify-content: space-between; align-items: flex-start; border-bottom: 2px solid #333; padding-bottom: 8px; }
    .head .ar { direction: rtl; text-align: right; }
    h1 { font-size: 18pt; margin: 14px 0 2px; text-align: center; }
    .title-ar { text-align: center; font-size: 14pt; direction: rtl; margin-bottom: 10px; }
    .facts { width: 100%; border-collapse: collapse; margin-bottom: 8px; }
    .facts td { padding: 3px 5px; border: 1px solid #555; }
    .facts .label { font-weight: bold; width: 28%; background: #f2f2f2; }
    .correction { width: 100%; border-collapse: collapse; margin-top: 10px; }
    .correction th, .correction td { border: 1px solid #555; padding: 3px 5px; }
    .correction th { background: #eee; }
    .correction .num { text-align: right; white-space: nowrap; }
    .sign { display: flex; justify-content: space-between; margin-top: 50px; }
    .sign div { border-top: 1px solid #333; width: 40%; text-align: center; padding-top: 4px; }
    .noprint { margin-bottom: 10px; }
    @media print { .noprint { display: none; } body { padding: 0; } }
  </style>
</head>
<body>
@include('print.partials.void-stamp', ['voidStamp' => \App\Support\VoidedDocument::info('invoice', $note->id)])
  <div class="noprint"><button onclick="window.print()">Print</button></div>

  <div class="head">
    <div><strong>{{ cfg('company_name') }}</strong><br>{{ $tax->supplier['address'] ?? '' }}@if ($tax->supplier['trn'] ?? '')<br>TRN {{ $tax->supplier['trn'] }}@endif</div>
    @if (cfg('company_name_ar'))<div class="ar"><strong>{{ cfg('company_name_ar') }}</strong></div>@endif
  </div>

  <h1>{{ $tax->title() }}</h1>
  <div class="title-ar">{{ $tax->titleAr() }}</div>

  <table class="facts">
    <tr><td class="label">Debit note number</td><td><strong>{{ \App\Support\DebitNote::number($note) }}</strong></td>
        <td class="label">Date</td><td>{{ date('d/m/Y', strtotime($note->date)) }}</td></tr>
    <tr><td class="label">On tax invoice</td><td>{{ $correction['invoice'] }}</td>
        <td class="label">Invoice date</td><td>{{ $original ? date('d/m/Y', strtotime($original->date)) : '' }}</td></tr>
    <tr><td class="label">Reason</td><td colspan="3">{{ $note->debit_note_reason }}</td></tr>
  </table>

  @include('print.partials.tax-particulars')

  <table class="correction">
    <tr><th></th><th>Taxable amount</th><th>VAT</th><th>Total</th></tr>
    @foreach (['original' => 'Original invoice '.$correction['invoice'], 'note' => 'This debit note (difference)', 'corrected' => 'Corrected value'] as $key => $label)
      <tr><td>{{ $label }}</td>
        @foreach ($correction[$key] as $value)<td class="num">{{ $money($value) }} {{ $tax->currency }}</td>@endforeach
      </tr>
    @endforeach
  </table>

  <div class="sign"><div>Prepared by</div><div>Received by</div></div>
</body>
</html>
