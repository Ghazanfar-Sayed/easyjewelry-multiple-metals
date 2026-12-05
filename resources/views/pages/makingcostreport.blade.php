{{-- Making Cost report (new, no legacy file): Pages\MakingcostreportController + App\Services\MakingCostReport --}}
@extends('layouts.app')

@php
  $stock = $tab === 'stock';
  $figures = $stock ? ['bc_pcs', 'nb_pcs', 'gweight', 'pweight', 'making', 'avg'] : ['pcs', 'gweight', 'pweight', 'purchased', 'returned', 'making', 'avg'];
  $heads = [
      'bc_pcs' => 'Barcoded pcs', 'nb_pcs' => 'Non-barcode pcs', 'pcs' => 'Pcs', 'gweight' => 'Gross g', 'pweight' => 'Pure g',
      'making' => $stock ? 'Making value' : 'Net making', 'purchased' => 'Making (purchased)', 'returned' => 'Making (returned)', 'avg' => 'Avg making/g',
  ];
  $byLabels = \App\Services\MakingCostReport::TOTAL_BY[$tab];
  $title = $metalTabs->title('Making Cost — '.\App\Services\MakingCostReport::TABS[$tab]);
  $cell = function (string $name, $value) use ($weight_accuracy, $amount_accuracy, $base) {
      return match ($name) {
          'bc_pcs', 'nb_pcs', 'pcs' => number_format((float) $value, 0).' PC(s)',
          'gweight', 'pweight' => number_format((float) $value, $weight_accuracy).' g',
          'avg' => $value === null ? '—' : number_format((float) $value, $amount_accuracy).' '.$base.'/g',
          default => number_format((float) $value, $amount_accuracy).' '.$base,
      };
  };
  // the report tabs keep the branch, the dates and the open metal
  $keep = array_filter(['branch' => request('branch'), 'fromdate' => request('fromdate'), 'todate' => request('todate'), 'metal' => request('metal')], fn ($v) => filled($v));
@endphp

@section('content')
  <div class="content-wrapper">
    <section class="content-header">
      <div class="container-fluid">
        <div class="row mb-2">
          <div class="col-sm-12">
            <h1>Making Cost</h1>
          </div>
        </div>
      </div>
    </section>

    <section class="content">
      <div class="card card-primary card-outline card-outline-tabs">
        <div class="card-header p-0 border-bottom-0">
          <ul class="nav nav-tabs">
            @foreach (\App\Services\MakingCostReport::TABS as $key => $label)
              <li class="nav-item">
                <a class="nav-link @if ($tab === $key) active @endif" href="{{ url('/makingcostreport').'?'.http_build_query(['tab' => $key] + $keep) }}">{{ $label }}</a>
              </li>
            @endforeach
          </ul>
        </div>
        <div class="card-body">

          <div class="row">
            @unless ($stock)
            <div class="col-md-2">
              <div class="input-group">
                <div class="input-group-prepend"><span class="input-group-text"><b>From</b></span></div>
                <input type="text" class="form-control" id="fromdate" data-filter="fromdate" value="{{ date('d/m/Y', strtotime($fromdate)) }}" autocomplete="off" placeholder="dd/mm/yyyy">
              </div>
            </div>
            <div class="col-md-2">
              <div class="input-group">
                <input type="text" class="form-control" id="todate" data-filter="todate" value="{{ date('d/m/Y', strtotime($todate)) }}" autocomplete="off" placeholder="dd/mm/yyyy">
                <div class="input-group-append"><span class="input-group-text"><b>To</b></span></div>
              </div>
            </div>
            @endunless

            @if ($allBranches)
            <div class="col-md-3">
              <select class="form-control" id="branch" data-filter="branch" autocomplete="off">
                <option value="">All branches</option>
                @foreach ($branches as $id => $name)
                  <option value="{{ $id }}" @selected((int) $id === (int) $branchId)>{{ $name }}</option>
                @endforeach
              </select>
            </div>
            @endif

            <div class="col-md-2">
              <select class="form-control" id="by" data-filter="by" autocomplete="off" title="Total by">
                @foreach ($byLabels as $key => $label)
                  <option value="{{ $key }}" @selected($key === $by)>Total by {{ $label }}</option>
                @endforeach
              </select>
            </div>

            <div class="col-md-1">
              <button type="button" class="btn btn-primary btn-block" id="filterreport"><i class="fas fa-search"></i> Filter</button>
            </div>
            <div class="col-md-1">
              <a class="btn btn-default btn-block" href="{{ url('/makingcostreport').'?tab='.$tab }}"><i class="fas fa-redo"></i> Clear</a>
            </div>
          </div>

          <input type="hidden" data-filter="tab" value="{{ $tab }}">
          @if ($metalTabs->show())
          <input type="hidden" data-filter="metal" value="{{ $metalTabs->current }}">
          <div class="mt-3">
            @include('partials.metal-tabs', ['metalTabs' => $metalTabs])
          </div>
          @endif

          <p class="text-muted small mt-3">
            @if ($stock)
              Making cost of the stock on hand now, {{ $branchId === null ? 'all branches' : fetchbranchname($branchId) }}.
              Barcoded: available pieces, gross weight × making rate (purity of the piece); non-barcoded: the stock balances, gross weight × making rate (purity of the item).
            @else
              Making paid on purchase bills less purchase returns, {{ $branchId === null ? 'all branches' : fetchbranchname($branchId) }}, VAT free in {{ $base }} at each document's exchange rate; voided documents left out.
              Pcs and grams are net of returns; Avg making/g = net making ÷ net gross grams.
            @endif
            Grams of different metals are never added together: the grand total is the making only.
          </p>

          <table class="table table-bordered table-sm" id="table" width="100%">
            <thead>
              <tr>
                <th>{{ $byLabels[$by] }}</th>
                @foreach ($figures as $name)
                  <th class="text-right">{{ $heads[$name] }}</th>
                @endforeach
              </tr>
            </thead>
            <tbody>
              @foreach ($report['sections'] as $section)
                <tr class="table-active">
                  <td><b>{{ $section['label'] }}</b></td>
                  @foreach ($figures as $name)<td></td>@endforeach
                </tr>
                @foreach ($section['rows'] as $row)
                  <tr>
                    <td class="pl-4">
                      @if ($linkSupplier && (int) $row['key'] > 0)
                        <a href="{{ url('/purchasereportbypartydetail').'?'.http_build_query(['id' => (int) $row['key'], 'fromdate' => date('d/m/Y', strtotime($fromdate)), 'todate' => date('d/m/Y', strtotime($todate))]) }}">{{ $row['label'] }}</a>
                      @else
                        {{ $row['label'] }}
                      @endif
                    </td>
                    @foreach ($figures as $name)
                      <td class="text-right">{{ $cell($name, $row[$name]) }}</td>
                    @endforeach
                  </tr>
                @endforeach
                <tr>
                  <td><b>Total {{ $section['label'] }}</b></td>
                  @foreach ($figures as $name)
                    <td class="text-right"><b>{{ $cell($name, $section['total'][$name]) }}</b></td>
                  @endforeach
                </tr>
              @endforeach
            </tbody>
            @if ($report['sections'] !== [])
            <tfoot>
              <tr>
                <th>Total making (all metals)</th>
                @foreach ($figures as $name)
                  <th class="text-right">{{ $name === 'making' ? $cell('making', $report['making']) : '' }}</th>
                @endforeach
              </tr>
            </tfoot>
            @endif
          </table>

        </div>
      </div>
    </section>
  </div>
@endsection

@push('scripts')
<script>
$(document).ready(function () {
    var title = @json($title);

    $('#table').DataTable({
        "scrollX": true,
        dom: 'Bfrtip',
        paging: false,
        ordering: false,
        searching: false,
        info: false,
        language: { emptyTable: @json($stock ? 'No stock with making on hand.' : 'No purchases in this period.') },
        buttons: ['copy', 'csv', 'excel', 'pdf', 'print'].map(function (extend) {
            return { extend: extend, className: 'btn btn-primary', title: title, footer: true };
        })
    });

    $('#fromdate,#todate').datepicker({
        todayBtn: "linked",
        autoclose: true,
        todayHighlight: true,
        format: 'dd/mm/yyyy',
    });

    $('#filterreport').on('click', function () {
        var query = {};
        $('[data-filter]').each(function () {
            if ($(this).val() !== '') {
                query[$(this).data('filter')] = $(this).val();
            }
        });
        window.location = window.location.pathname + '?' + $.param(query);
    });
});
</script>
@endpush
