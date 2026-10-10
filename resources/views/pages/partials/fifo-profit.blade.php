{{--
  FIFO gross profit of the non-barcoded items (App\Services\FifoProfitService) on the Classic
  Profit/Loss Sheet — same figures as filament.pages.reports.partials.fifo-profit.
  $fifo = FifoProfitService::summary().
--}}
@php($abb = fetchcurrencyabb(1))
@php($tone = fn (float $v) => abs($v) < 0.005 ? '' : ($v < 0 ? 'text-danger' : 'text-success'))
@php($money = fn (float $v) => number_format($v, $amount_accuracy).' <b>'.e($abb).'</b>')
@php($grams = fn (float $v) => number_format($v, $weight_accuracy).' <b>g</b>')
@php($pct = fn (?float $v) => $v === null ? '—' : number_format($v, 2).'%')

<br>
<br>

<font size="+2"><label>Non-barcoded items — FIFO gross profit</label>   <i class="fas fa-chevron-circle-right" style="color:red"></i></font>
<p class="text-muted">
  {{ date('d/m/Y', strtotime($fifo['from'])) }} – {{ date('d/m/Y', strtotime($fifo['to'])) }} · {{ $fifo['branch'] }}.
  Sales are excl. VAT; the cost of goods sold is the FIFO cost of the pure grams sold (oldest stock first).
  Metal exchanges and metal vouchers are settlements, not sales.
</p>

<div class="table-responsive">
  <table class="table table-bordered">
    <thead>
      <tr>
        <th class="text-right">Pure Weight Sold</th>
        <th class="text-right">Sales</th>
        <th class="text-right">Sales Returns</th>
        <th class="text-right">Net Sales</th>
        <th class="text-right">FIFO Cost of Goods Sold</th>
        <th class="text-right">Gross Profit</th>
        <th class="text-right">Margin</th>
      </tr>
    </thead>
    <tbody>
      <tr style="font-weight: bold">
        <td class="text-right">{!! $grams($fifo['sold']) !!}</td>
        <td class="text-right">{!! $money($fifo['sales']) !!}</td>
        <td class="text-right">{!! $money($fifo['returns']) !!}</td>
        <td class="text-right">{!! $money($fifo['net_sales']) !!}</td>
        <td class="text-right">{!! $money($fifo['cogs']) !!}</td>
        <td class="text-right {{ $tone($fifo['gross_profit']) }}">{!! $money($fifo['gross_profit']) !!}</td>
        <td class="text-right {{ $tone($fifo['gross_profit']) }}">{{ $pct($fifo['margin']) }}</td>
      </tr>
    </tbody>
  </table>
</div>

@if ($fifo['provisional'] > 0.0005)
  <p class="text-warning">
    {{ number_format($fifo['provisional'], $weight_accuracy) }} g of these sales are more than the stock recorded so far;
    their cost is provisional (last known cost per gram) until a purchase covers them.
  </p>
@endif

@if ($fifo['items'] !== [])
  <div class="table-responsive">
    <table class="table table-bordered">
      <thead>
        <tr>
          <th>Item Code</th>
          <th>Description</th>
          <th class="text-right">Pure Weight Sold</th>
          <th class="text-right">Net Sales</th>
          <th class="text-right">FIFO Cost</th>
          <th class="text-right">Gross Profit</th>
          <th class="text-right">Margin</th>
        </tr>
      </thead>
      <tbody>
        @foreach ($fifo['items'] as $item)
          <tr>
            <td><b>{{ $item['item_code'] }}</b></td>
            <td>{{ $item['description'] }}</td>
            <td class="text-right">{!! $grams($item['sold']) !!}@if ($item['provisional'] > 0.0005) <span class="text-warning" title="{{ number_format($item['provisional'], $weight_accuracy) }} g provisional">*</span>@endif</td>
            <td class="text-right">{!! $money($item['sales']) !!}</td>
            <td class="text-right">{!! $money($item['cogs']) !!}</td>
            <td class="text-right {{ $tone($item['gross_profit']) }}">{!! $money($item['gross_profit']) !!}</td>
            <td class="text-right {{ $tone($item['gross_profit']) }}">{{ $pct($item['margin']) }}</td>
          </tr>
        @endforeach
      </tbody>
    </table>
  </div>
@endif

<label>Non-barcoded stock at FIFO cost</label>
<span class="text-muted">— all branches; every item is one cost pool, so branch transfers do not change its cost.</span>
<div class="table-responsive">
  <table class="table table-bordered table-sm">
    <thead>
      <tr>
        <th></th>
        <th class="text-right">Pure Weight</th>
        <th class="text-right">Value</th>
      </tr>
    </thead>
    <tbody>
      @foreach ($fifo['stock'] as $line)
        <tr @if (in_array($line['sign'], ['', '='], true)) style="font-weight: bold" @endif>
          <td>{{ $line['sign'] }} {{ $line['label'] }}</td>
          <td class="text-right">{!! $grams($line['pweight']) !!}</td>
          <td class="text-right">{!! $money($line['value']) !!}</td>
        </tr>
      @endforeach
    </tbody>
  </table>
</div>
