{{-- Added after the port: salesreportfixinvoices / salesreportunfixinvoices / salesreportover55000 and
     purchasereportfixbills / purchasereportunfixbills — one row per document
     ($analysis->byDocument()); $mode 'fix', 'unfix' or 'over' (at least $threshold) --}}
@extends('layouts.app')

@php
    $document = ucfirst($analysis::DOCUMENT);
    $title = match ($mode) {
        'fix' => 'Fix '.$document.'s',
        'unfix' => 'Unfix '.$document.'s',
        default => $document.'s of '.fetchcurrencyabb(1).' '.number_format($threshold).' or more',
    };
    $text = $mode === 'over'
        ? ['nationality' => 'Nationality', 'pid' => 'ID / Passport No.', 'residence' => 'Residence', 'fix' => 'Fix / Unfix']
        : [];
    // a metal tab: only that metal's lines, so no VAT / Amount (header money, "All metals" only) but their Net
    $metal = $metalTabs->show() && ! $allMetals;
    $figures = match ($mode) {
        'fix' => $analysis->withStones($metal ? ['qty', 'gweight', 'pweight', 'gold', 'making', 'net'] : ['qty', 'gweight', 'pweight', 'gold', 'making', 'vat', 'value']),
        'unfix' => $analysis->withStones($metal ? ['qty', 'gweight', 'pweight', 'making'] : ['qty', 'gweight', 'pweight', 'making', 'vat', 'value']),
        default => ['value', 'cash', 'received'],
    };
    $figures = $allMetals ? array_values(array_diff($figures, \App\Services\TradeAnalysis::GRAM_FIGURES)) : $figures;
    $columns = 3 + count($text) + count($figures);
@endphp

@section('content')
  <!-- Content Wrapper. Contains page content -->
  <div class="content-wrapper bg-light">
    <!-- Content Header (Page header) -->
    <section class="content-header">
      <div class="container-fluid">
        <div class="row mb-2">
          <div class="col-sm-12">
            <h1 class="text-bold text-primary"><i class="fas fa-file-invoice-dollar mr-2"></i>{{ $metalTabs->title($analysis::NOUN.' Report — '.$title) }}</h1>
          </div>
        </div>
      </div>
    </section>

    <!-- Main content -->
    <section class="content">

      <!-- Default box -->
      <div class="card card-outline card-primary shadow-lg">
        <div class="card-header bg-gradient-primary text-white">
          <h3 class="card-title"><i class="fas fa-filter mr-1"></i> Filter {{ $analysis::NOUN }} Report</h3>
        </div>
        <div class="card-body bg-white">

        @include('pages.trade-analysis.filter-bar', $mode === 'over' ? ['numbers' => ['threshold' => ['At least', '55000']], 'headerOnly' => true] : [])

        <p class="text-muted small mt-3 mb-0">
          @if ($mode === 'fix')
            One row per Fix {{ $analysis::DOCUMENT }}: its metal is priced at the agreed rate. Amount = its total with VAT, in {{ fetchcurrencyabb(1) }}.
          @elseif ($mode === 'unfix')
            One row per Unfix {{ $analysis::DOCUMENT }}: only the making is charged and the weight stays open with the {{ strtolower($analysis::ROLE) }}. Amount = its making with VAT, in {{ fetchcurrencyabb(1) }}.
          @else
            The {{ $analysis::DOCUMENT }}s worth {{ fetchcurrencyabb(1) }} {{ number_format($threshold) }} or more (the cash-transaction reporting threshold for dealers in precious metals and stones),
            with the {{ strtolower($analysis::ROLE) }}'s nationality, ID and residence. Received = the payments tied to the {{ $analysis::DOCUMENT }}, Cash Received = the part paid in cash.
          @endif
        </p>

        <hr class="my-3">

        <table class="table table-bordered table-striped table-hover shadow-sm" id="table" width="100%">
            <thead class="bg-gradient-info text-white text-center">
                <tr>
                    <th>Date &amp; Time</th>
                    <th>{{ $document }}</th>
                    <th>{{ $analysis::ROLE }}</th>
                    @foreach ($text as $label)
                        <th>{{ $label }}</th>
                    @endforeach
                    @include('pages.trade-analysis.cells', ['head' => true, 'names' => $figures])
                    <th>View</th>
                </tr>
            </thead>

            <tbody>
                @foreach ($report['rows'] as $row)
                    <tr>
                        <td data-sort="{{ $row['date'] }}">{{ report_datetime($row['date'], $row['created_at'] ?? null) }}</td>
                        <td><b>{{ $row['document'] }}</b></td>
                        <td>@if ($row['party'] > 0){{ $row['label'] }}@else<i>{{ $row['label'] }}</i>@endif</td>
                        @foreach (array_keys($text) as $name)
                            <td>{{ $row[$name] }}</td>
                        @endforeach
                        @include('pages.trade-analysis.cells', ['row' => $row, 'names' => $figures])
                        <td align="center">
                          <a type="button" class="btn btn-info btn-sm shadow-sm" href="{{ url('/view'.$analysis::DOCUMENT.'?id='.$row['id']) }}" target="_blank" title="View"><i class="fas fa-eye"></i> View</a>
                        </td>
                    </tr>
                @endforeach
            </tbody>

            <tfoot class="bg-gradient-secondary text-white font-weight-bold">
                <tr>
                    <td colspan="{{ 3 + count($text) }}" class="text-right">Grand Total:</td>
                    @include('pages.trade-analysis.cells', ['row' => $report['totals'], 'names' => $figures])
                    <td></td>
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
  @include('pages.trade-analysis.script', ['title' => $metalTabs->title($analysis::NOUN.' Report — '.$title), 'columns' => range(0, $columns - 1)])
@endpush
