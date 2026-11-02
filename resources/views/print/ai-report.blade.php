{{-- AI Assistant report (port-era, AiReportController::print): the snapshot the agent built, A4 portrait,
     landscape when a section has more than 7 columns. Cells use dir="auto" so Arabic names read right to left. --}}
@extends('layouts.print')

@section('title', $report['title'])

@push('head')
<style>
  @page { size: A4 {{ $landscape ? 'landscape' : 'portrait' }}; margin: 12mm 10mm; }
  @media print {
    body { min-width: 0 !important; }
    .no-print { display: none !important; }
    thead { display: table-header-group; }
    tr { page-break-inside: avoid; }
  }
  body { background: #fff; color: #111; font-size: 12px; }
  .ai-report { max-width: {{ $landscape ? '277mm' : '190mm' }}; margin: 0 auto; padding: 12px 0; }
  .ai-report header { display: flex; justify-content: space-between; align-items: flex-end; border-bottom: 2px solid #8a6d1d; padding-bottom: 8px; margin-bottom: 12px; gap: 16px; }
  .ai-report header img { max-height: 48px; max-width: 220px; }
  .ai-report h1 { font-size: 18px; margin: 0; }
  .ai-report .meta { color: #555; font-size: 11px; text-align: right; }
  .ai-report h2 { font-size: 14px; margin: 16px 0 6px; }
  .ai-report table { width: 100%; border-collapse: collapse; }
  .ai-report th, .ai-report td { border: 1px solid #d6d3c8; padding: 3px 6px; vertical-align: top; }
  .ai-report th { background: #f3efe2; text-align: left; font-weight: 600; }
  .ai-report td.num { text-align: right; font-variant-numeric: tabular-nums; white-space: nowrap; }
  .ai-report tfoot td { font-weight: 700; background: #faf8f1; }
  .ai-report .notes { margin-top: 14px; white-space: pre-line; color: #333; }
  .ai-report .footer { margin-top: 18px; color: #777; font-size: 10px; }
  .toolbar { position: sticky; top: 0; background: #f7f7f5; padding: 8px; text-align: center; border-bottom: 1px solid #ddd; }
  .toolbar a, .toolbar button { margin: 0 4px; }
</style>
@endpush

@section('content')
@php
  $wide = cfg('widelogopicid');
  $logo = ! empty($wide) && is_file(public_path('assets/logo/'.$wide.'.png')) ? asset('assets/logo/'.$wide.'.png') : null;
  $isNumber = fn ($v) => is_int($v) || is_float($v) || (is_string($v) && is_numeric($v) && ! preg_match('/^0\d/', $v));
  $format = function ($v) use ($isNumber) {
      if (! $isNumber($v)) {
          return (string) $v;
      }
      $f = (float) $v;
      return floor($f) == $f && abs($f) < 1e12 ? number_format($f, 0) : number_format($f, min(3, max(2, strlen(substr(strrchr((string) $v, '.') ?: '', 1)))));
  };
@endphp
<div class="toolbar no-print">
  <button type="button" class="btn btn-sm btn-success" onclick="window.print()"><i class="fas fa-print"></i> Print / Save as PDF</button>
  <a class="btn btn-sm btn-outline-secondary" href="{{ url('/ai/reports/'.$report['uuid'].'/csv') }}"><i class="fas fa-file-csv"></i> CSV</a>
  <a class="btn btn-sm btn-outline-secondary" href="{{ url('/ai/reports/'.$report['uuid'].'/xlsx') }}"><i class="fas fa-file-excel"></i> Excel</a>
</div>
<div class="ai-report">
  <header>
    <div>
      @if ($logo)<img src="{{ $logo }}" alt="{{ $company_name }}"><br>@endif
      <h1 dir="auto">{{ $report['title'] }}</h1>
      @if (! empty($report['subtitle']))<div dir="auto">{{ $report['subtitle'] }}</div>@endif
    </div>
    <div class="meta">
      {{ $company_name }}<br>
      {{ \Illuminate\Support\Carbon::parse($report['created_at'])->format('d/m/Y H:i') }}
    </div>
  </header>

  @foreach ($report['sections'] as $section)
    @if ($section['heading'] !== '')<h2 dir="auto">{{ $section['heading'] }}</h2>@endif
    @php
      // totals row for the number columns (ids / codes left out)
      $sums = [];
      foreach ($section['columns'] as $i => $column) {
          if (preg_match('/(^id$|_id$|refnumber|^type$|^branch$|^year$|^month$|rate|percent|share|margin|^key$)/i', $column)) {
              continue;
          }
          $values = array_filter(array_column($section['rows'], $i), fn ($v) => $v !== null && $v !== '');
          if ($values !== [] && count(array_filter($values, $isNumber)) === count($values)) {
              $sums[$i] = array_sum(array_map('floatval', $values));
          }
      }
    @endphp
    <table>
      <thead><tr>@foreach ($section['columns'] as $column)<th>{{ \Illuminate\Support\Str::headline($column) }}</th>@endforeach</tr></thead>
      <tbody>
        @forelse ($section['rows'] as $row)
          <tr>@foreach ($section['columns'] as $i => $column)@php($v = $row[$i] ?? '')<td class="{{ $isNumber($v) ? 'num' : '' }}" dir="auto">{{ $format($v) }}</td>@endforeach</tr>
        @empty
          <tr><td colspan="{{ count($section['columns']) }}">No rows.</td></tr>
        @endforelse
      </tbody>
      @if ($sums !== [] && count($section['rows']) > 1)
        <tfoot><tr>@foreach ($section['columns'] as $i => $column)<td class="num">{{ $loop->first && ! isset($sums[$i]) ? 'Total' : (isset($sums[$i]) ? $format(round($sums[$i], 3)) : '') }}</td>@endforeach</tr></tfoot>
      @endif
    </table>
  @endforeach

  @if (! empty($report['notes']))<div class="notes" dir="auto">{{ $report['notes'] }}</div>@endif
  <div class="footer">Prepared by the AI Assistant{{ $report['created_by'] !== '' ? ' for '.$report['created_by'] : '' }} from the company data on {{ \Illuminate\Support\Carbon::parse($report['created_at'])->format('d/m/Y H:i') }}.</div>
</div>
@endsection
