{{-- Added after the port: Party Balances split by the user who created each movement (App\Services\PartyBalancesBySalesman) --}}
@extends('layouts.app')

@php
  $todisplay = date('d/m/Y', strtotime($todate));
  $fmtmetal = fn ($v) => number_format((float) $v, $weight_accuracy);
  $fmtmoney = fn ($v) => number_format((float) $v, $amount_accuracy);
  // "All metals" (App\Support\MetalTabs): no single Metal Balance column but one gram column per metal,
  // and Party total names each metal's grams (never grams of different metals added together)
  $showmetal = $report['show_metal'];
  $metalcolumns = $report['metal_columns'] ?? [];
  $metallabel = $metalTabs->label() !== null ? $metalTabs->label().' Balance' : 'Metal Balance';
  $fmtparty = fn ($metal, $money, $abb, $metals = []) => ($showmetal ? $fmtmetal($metal).' <b>g</b> / ' : '')
      .implode('', array_map(fn ($id) => e($metalcolumns[$id]).' '.$fmtmetal($metals[$id] ?? 0).' <b>g</b> / ', array_keys($metalcolumns)))
      .$fmtmoney($money).' <b>'.e($abb).'</b>';
@endphp

@section('content')
  <div class="content-wrapper">
    <section class="content-header">
      <div class="container-fluid">
        <div class="row mb-2">
          <div class="col-sm-6">
            <h1>Report</h1>
          </div>
        </div>
      </div>
    </section>

    <section class="content">
      <div class="card">
        <div class="card-header">
          <h3 class="card-title">{{ $metalTabs->title('Party Balances by Salesman') }}</h3>
        </div>
        <div class="card-body">

          <p class="text-muted mb-3">
            Every party's balance (as in <a href="{{ url('/partybalances') }}">Party Balances</a>) split by the user who
            created each movement. A movement with no creator, and positions and cheques paid from or to a party (which record none),
            are under <b>Unknown / system</b>. Openings count under the user who recorded them.
          </p>

          {{-- one tab per metal the branch shown trades, "All metals" (money + a gram column per metal) first --}}
          @include('partials.metal-tabs', ['metalTabs' => $metalTabs])

          <form method="get" action="{{ url('/partybalancesbysalesman') }}" id="filterform">
            @if ($metalTabs->show())
              <input type="hidden" name="metal" value="{{ $metalTabs->current }}">
            @endif
            <div class="row">
              <div class="col-md-3">
                <div class="input-group mb-2">
                  <div class="input-group-prepend"><span class="input-group-text"><b>As of</b></span></div>
                  <input type="text" class="form-control" name="todate" id="todate" value="{{ $todisplay }}" autocomplete="off" placeholder="dd/mm/yyyy" required>
                </div>
              </div>
              <div class="col-md-3">
                <div class="input-group mb-2">
                  <div class="input-group-prepend"><span class="input-group-text"><b>Salesman</b></span></div>
                  <select class="form-control" name="salesman" id="salesman">
                    <option value="">All</option>
                    @foreach ($salesmen as $id => $name)
                      <option value="{{ $id }}" @selected((string) $id === $salesmanvalue)>{{ $name }}</option>
                    @endforeach
                  </select>
                </div>
              </div>
              <div class="col-md-2">
                <div class="input-group mb-2">
                  <div class="input-group-prepend"><span class="input-group-text"><b>Branch</b></span></div>
                  <select class="form-control" name="branch" id="branch">
                    @if ($allbranches)
                      <option value="">All</option>
                    @endif
                    @foreach ($branches as $id => $name)
                      <option value="{{ $id }}" @selected((int) $id === (int) $branch)>{{ $name }}</option>
                    @endforeach
                  </select>
                </div>
              </div>
              <div class="col-md-2">
                <input type="hidden" name="hidezero" value="0">
                <div class="custom-control custom-checkbox mt-2">
                  <input type="checkbox" class="custom-control-input" name="hidezero" id="hidezero" value="1" @checked($hidezero)>
                  <label class="custom-control-label" for="hidezero">Hide zero balances</label>
                </div>
              </div>
              <div class="col-md-1">
                <button type="submit" class="btn btn-warning" style="width:100%">Filter</button>
              </div>
              <div class="col-md-1">
                <a class="btn btn-danger" style="width:100%" href="{{ url('/partybalancesbysalesman') }}">Clear</a>
              </div>
            </div>
          </form>

          <br>

          <table class="table table-bordered" id="table" width="100%">
            <thead>
              <tr>
                <th>Salesman</th>
                <th>Type</th>
                <th>Party</th>
                @if ($showmetal)
                <th>{{ $metallabel }}</th>
                @endif
                @foreach ($metalcolumns as $label)
                <th>{{ $label }} Balance (g)</th>
                @endforeach
                <th>Currency Balance</th>
                <th>Party total</th>
              </tr>
            </thead>
            <tbody>
              @foreach ($report['groups'] as $group)
                @foreach ($group['rows'] as $r)
                  <tr>
                    <td><b>{{ $group['name'] }}</b></td>
                    <td><b>{{ $r['type'] }}</b></td>
                    <td>
                      <b>{{ $r['branchname'] }}</b> :
                      <a href="{{ url('/partystatement?id='.$r['party'].'&todate='.urlencode($todisplay)) }}">{{ $r['partyname'] }}</a>
                      ({{ $r['currencyabb'] }})
                    </td>
                    @if ($showmetal)
                    <td>{{ $fmtmetal($r['metal']) }} <b>g</b></td>
                    @endif
                    @foreach ($metalcolumns as $id => $label)
                    <td>{{ $fmtmetal($r['metals'][$id] ?? 0) }} <b>g</b></td>
                    @endforeach
                    <td>{{ $fmtmoney($r['currency']) }} <b>{{ $r['currencyabb'] }}</b></td>
                    <td class="text-muted">{!! $fmtparty($r['party_metal'], $r['party_currency'], $r['currencyabb'], $r['party_metals'] ?? []) !!}</td>
                  </tr>
                @endforeach
                <tr style="background-color:#cfe2ff">
                  <td><b>{{ $group['name'] }}</b></td>
                  <td></td>
                  <td><b>TOTAL {{ $group['name'] }}</b></td>
                  @if ($showmetal)
                  <td><b>{{ $fmtmetal($group['metal']) }} g</b></td>
                  @endif
                  @foreach ($metalcolumns as $id => $label)
                  <td><b>{{ $fmtmetal($group['metals'][$id] ?? 0) }} g</b></td>
                  @endforeach
                  <td><b>{{ $fmtmoney($group['currency']) }} {{ $basecurrencyabb }}</b></td>
                  <td></td>
                </tr>
              @endforeach
            </tbody>
            <tfoot>
              <tr>
                <th></th>
                <th></th>
                <th>GRAND TOTAL</th>
                @if ($showmetal)
                <th>{{ $fmtmetal($report['metal']) }} <b>g</b></th>
                @endif
                @foreach ($metalcolumns as $id => $label)
                <th>{{ $fmtmetal($report['metals'][$id] ?? 0) }} <b>g</b></th>
                @endforeach
                <th>{{ $fmtmoney($report['currency']) }} <b>{{ $basecurrencyabb }}</b></th>
                <th>{!! $fmtparty($report['party_metal'], $report['party_currency'], $basecurrencyabb, $report['party_metals'] ?? []) !!}</th>
              </tr>
            </tfoot>
          </table>

        </div>
      </div>
    </section>
  </div>
@endsection

@push('scripts')
<script>
$(document).ready(function () {
  var title = @json($metalTabs->title('Party Balances by Salesman').' — as of '.$todisplay);
  // every column ("All metals": a gram column per metal)
  var columns = {!! json_encode(range(0, 4 + ($showmetal ? 1 : 0) + count($metalcolumns))) !!};
  var table = $('#table').DataTable({
    "scrollX": true,
    dom: 'Bfrtip',
    paging: false,
    ordering: false,
    rowGroup: { dataSrc: [0] },
    buttons: [
      { extend: 'copy', className: 'btn btn-primary', exportOptions: {columns: columns}, title: title, footer: true },
      { extend: 'csv', className: 'btn btn-primary', exportOptions: {columns: columns}, title: title, footer: true },
      { extend: 'excel', className: 'btn btn-primary', exportOptions: {columns: columns}, title: title, footer: true },
      { extend: 'pdf', className: 'btn btn-primary', exportOptions: {columns: columns}, title: title, footer: true },
      { extend: 'print', className: 'btn btn-primary', exportOptions: {columns: columns}, title: title, footer: true }
    ]
  });
  table.column(0).visible(false);

  $('#todate').datepicker({ todayBtn: "linked", autoclose: true, todayHighlight: true, format: 'dd/mm/yyyy' });
  $('#salesman,#branch,#hidezero').on('change', function () { $('#filterform').submit(); });
});
</script>
@endpush
