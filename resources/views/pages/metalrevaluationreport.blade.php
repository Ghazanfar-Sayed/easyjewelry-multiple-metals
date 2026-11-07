{{-- Port-era feature, no legacy file — Metal Revaluation detail report (step 8) --}}
@extends('layouts.print')
@section('print-document', '1')

@section('title', 'REVAL-'.$row->id)
@section('body-class', '')

@push('head')
<style>
    /* Twelve columns do not fit an A4 portrait page: the Reason column ran off the paper. */
    @page {
        size: A4 landscape;
        margin: 10mm;
    }
    body {
        width: 100%;
        margin: 0;
        padding: 0;
        font: 10pt "Tahoma";
    }
    * {
        box-sizing: border-box;
    }
    .sheet {
        padding: 10mm;
    }
    h2 {
        margin: 0 0 2mm 0;
        font-size: 14pt;
    }
    .meta {
        width: 100%;
        margin-bottom: 4mm;
        border-collapse: collapse;
    }
    .meta td {
        padding: 1mm 2mm;
        vertical-align: top;
        font-size: 9pt;
    }
    .meta .label {
        color: #555;
        width: 34mm;
    }
    table.lines {
        width: 100%;
        border-collapse: collapse;
        font-size: 8.5pt;
    }
    table.lines th,
    table.lines td {
        border: 1px solid #999;
        padding: 1mm 1.5mm;
        text-align: end;
    }
    table.lines th {
        background-color: #eee;
        text-align: center;
    }
    table.lines td.text {
        text-align: start;
    }
    table.lines tfoot td {
        font-weight: bold;
        background-color: #f4f4f4;
    }
    .neg { color: #b00; }
    .pos { color: #06c; }
    .status {
        float: inline-end;
        border: 1px solid #333;
        padding: 1mm 3mm;
        font-size: 9pt;
    }
    @media print {
        .noprint { display: none; }
        .sheet { padding: 0; }
        table.lines tr { break-inside: avoid; }
        /* the totals once, under the last row, instead of on every page */
        table.lines tfoot { display: table-row-group; }
    }
</style>
@endpush

@section('content')

<div class="sheet">

  <div class="noprint" style="margin-bottom:4mm">
    <button type="button" onclick="window.print()"><i class="fas fa-print"></i> {{ pt('Print') }}</button>
  </div>

  <div class="status">{{ $posted ? pt('Posted') : pt('Draft — not yet applied to stock') }}</div>

  <h2>{{ pt('Metal Revaluation Report') }}</h2>
  <div style="font-size:9pt;margin-bottom:3mm">{{ $company_name ?? '' }}</div>

  <table class="meta">
    <tr>
      <td class="label">{{ pt('Revaluation #') }}</td>
      <td><b>{{ $row->id }}</b></td>
      <td class="label">{{ pt('Reference') }}</td>
      <td>{{ $row->reference }}</td>
      <td class="label">{{ pt('Date') }}</td>
      <td>{{ pdate($row->date, 'd/M/Y') }}</td>
    </tr>
    <tr>
      <td class="label">{{ pt('Branch') }}</td>
      <td>{{ $branch_name }}</td>
      <td class="label">{{ pt('Entered by') }}</td>
      <td>{{ $creator }}</td>
      <td class="label">{{ pt('Posted by') }}</td>
      <td>
        {{ $poster }}
        @if (! empty($row->posted_at))
          — {{ pdate($row->posted_at, 'd/M/Y h:i A') }}
        @endif
      </td>
    </tr>
    <tr>
      <td class="label">{{ pt('Old Pure Weight') }}</td>
      <td>{{ number_format((float) $row->old_pweight, $weight_accuracy) }}</td>
      <td class="label">{{ pt('New Pure Weight') }}</td>
      <td><b>{{ number_format((float) $row->new_pweight, $weight_accuracy) }}</b></td>
      <td class="label">{{ pt('Pure Weight Diff.') }}</td>
      @php($pwd = round((float) $row->new_pweight - (float) $row->old_pweight, $weight_accuracy))
      <td class="{{ $pwd < 0 ? 'neg' : ($pwd > 0 ? 'pos' : '') }}">
        {{ ($pwd > 0 ? '+' : '').number_format($pwd, $weight_accuracy) }}
      </td>
    </tr>
    <tr>
      <td class="label">{{ pt('Description') }}</td>
      <td colspan="5">{{ $row->description }}</td>
    </tr>
  </table>

  <table class="lines">
    <thead>
      <tr>
        <th>{{ pt('Kind') }}</th>
        <th>{{ pt('Barcode') }}</th>
        <th>{{ pt('Description') }}</th>
        <th>{{ pt('Purity') }}</th>
        <th>{{ pt('Qty') }}</th>
        <th>{{ pt('G.Weight') }}</th>
        <th>{{ pt('New G.Weight') }}</th>
        <th>{{ pt('Weight Diff.') }}</th>
        <th>{{ pt('Making Amount') }}</th>
        <th>{{ pt('New Amount') }}</th>
        <th>{{ pt('Amount Diff.') }}</th>
        <th>{{ pt('Reason') }}</th>
      </tr>
    </thead>
    <tbody>
      @foreach ($lines as $line)
        @php($wd = (float) $line->weight_difference)
        @php($ad = (float) $line->amount_difference)
        <tr>
          <td class="text">{{ (int) $line->barcodeable === 1 ? pt('Barcode') : pt('Non-barcode') }}</td>
          <td class="text">{{ $line->barcode }}</td>
          <td class="text">{{ $line->description }}</td>
          <td>{{ $line->purity }}</td>
          <td>{{ (int) $line->quantity }}</td>
          <td>{{ number_format((float) $line->old_gweight, $weight_accuracy) }}</td>
          <td><b>{{ number_format((float) $line->new_gweight, $weight_accuracy) }}</b></td>
          <td class="{{ $wd < 0 ? 'neg' : ($wd > 0 ? 'pos' : '') }}">
            {{ ($wd > 0 ? '+' : '').number_format($wd, $weight_accuracy) }}
          </td>
          <td>{{ number_format((float) $line->old_making, $amount_accuracy) }}</td>
          <td><b>{{ number_format((float) $line->new_making, $amount_accuracy) }}</b></td>
          <td class="{{ $ad < 0 ? 'neg' : ($ad > 0 ? 'pos' : '') }}">
            {{ ($ad > 0 ? '+' : '').number_format($ad, $amount_accuracy) }}
          </td>
          <td class="text">{{ $line->reason }}</td>
        </tr>
      @endforeach
    </tbody>
    <tfoot>
      @php($wdt = (float) $row->weight_difference)
      @php($adt = (float) $row->amount_difference)
      <tr>
        <td class="text" colspan="5">
          {{ pt('Rows changed') }}: {{ (int) $row->line_count }}
        </td>
        <td>{{ number_format((float) $row->old_gweight, $weight_accuracy) }}</td>
        <td>{{ number_format((float) $row->new_gweight, $weight_accuracy) }}</td>
        <td class="{{ $wdt < 0 ? 'neg' : ($wdt > 0 ? 'pos' : '') }}">
          {{ ($wdt > 0 ? '+' : '').number_format($wdt, $weight_accuracy) }}
        </td>
        <td>{{ number_format((float) $row->old_making, $amount_accuracy) }}</td>
        <td>{{ number_format((float) $row->new_making, $amount_accuracy) }}</td>
        <td class="{{ $adt < 0 ? 'neg' : ($adt > 0 ? 'pos' : '') }}">
          {{ ($adt > 0 ? '+' : '').number_format($adt, $amount_accuracy) }}
        </td>
        <td></td>
      </tr>
    </tfoot>
  </table>

  <div style="margin-top:4mm;font-size:8pt;color:#555">
    {{ pt('Pure weight is gross weight x purity and is recomputed on posting.') }}
    {{ pt('A non-barcode line is an aggregate of the stock of that item in the branch, and the quantity is the number of pieces on hand.') }}
  </div>

</div>

@endsection
