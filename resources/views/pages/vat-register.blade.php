{{-- Added after the port: one VAT register ($register, a VatRegisterService::REGISTERS key) — vatreportsales,
     vatreportzerorated, vatreportpurchases, vatreportexpenses, vatreportpaid --}}
@extends('layouts.app')

@php
    $registers = \App\Services\VatRegisterService::REGISTERS;
    $meta = $registers[$register];
    $figures = $meta['figures'];
    $money = fn (float $value): string => number_format($value, $amount_accuracy).' <b>'.e(fetchcurrencyabb(1)).'</b>';
    $hasReturns = in_array(-1, array_column($report['rows'], 'sign'), true);
    $footer = $hasReturns ? ['documents' => 'Documents', 'returns' => 'Returns', 'net' => 'Net'] : ['net' => 'Total'];
    $columns = 2 + count($meta['text']) + count($figures);
@endphp

@section('content')
  <!-- Content Wrapper. Contains page content -->
  <div class="content-wrapper bg-light">
    <!-- Content Header (Page header) -->
    <section class="content-header">
      <div class="container-fluid">
        <div class="row mb-2">
          <div class="col-sm-12">
            <h1 class="text-bold text-primary"><i class="fas fa-file-invoice mr-2"></i>VAT Registers</h1>
          </div>
        </div>
      </div>
    </section>

    <!-- Main content -->
    <section class="content">

      <!-- Default box -->
      <div class="card card-outline card-primary shadow-lg">
        <div class="card-header bg-gradient-primary text-white">
          <h3 class="card-title"><i class="fas fa-filter mr-1"></i> {{ $meta['title'] }}</h3>
        </div>
        <div class="card-body bg-white">

        <div class="btn-group d-flex flex-wrap mb-3" role="group">
          @foreach ($registers as $key => $other)
            <a class="btn {{ $key === $register ? 'btn-primary' : 'btn-outline-primary' }}" href="{{ url('/vatreport'.$key).'?'.http_build_query(array_filter(['fromdate' => request('fromdate'), 'todate' => request('todate'), 'branch' => request('branch')], 'filled')) }}">{{ $other['title'] }}</a>
          @endforeach
        </div>

        <div class="text-center mb-3">
          @foreach ($quarters as $i => [$label, $from, $to])
            <button type="button" class="btn {{ ['btn-info', 'btn-success', 'btn-primary', 'btn-danger'][$i] }} m-1 px-4 shadow-sm" onclick="setPresetDates('{{ $from }}', '{{ $to }}')">{{ $label }}</button>
          @endforeach
        </div>

        <div class="daterangefilter">
          <div class="row">
            <div class="col-md-4">
              <div class="input-group">
                  <div class="input-group-prepend">
                    <span class="input-group-text bg-primary text-white"><b>From</b></span>
                  </div>
                  <input type="text" class="form-control" id="fromdate" value="{{ request('fromdate') ?? '' }}" autocomplete="off" placeholder="dd/mm/yyyy">
              </div>
            </div>

            <div class="col-md-4">
              <div class="input-group">
                  <input type="text" class="form-control" id="todate" value="{{ request('todate') ?? '' }}" autocomplete="off" placeholder="dd/mm/yyyy">
                  <div class="input-group-append">
                    <span class="input-group-text bg-primary text-white"><b>To</b></span>
                  </div>
              </div>
            </div>

            @if ($branch == 0)
            <div class="col-md-2">
              <select class="form-control" id="branch" autocomplete="off">
                  <option value="0">All branches</option>
                  @foreach (\App\Filament\Support\LegacyOptions::branches() as $id => $name)
                      <option value="{{ $id }}" @selected((string) $id === (string) request('branch'))>{{ $name }}</option>
                  @endforeach
              </select>
            </div>
            @endif

            <div class="col-md-1">
                <button type="button" class="btn bg-gradient-warning btn-block text-white font-weight-bold" id="filterbydate"><i class="fas fa-search"></i> Filter</button>
            </div>
            <div class="col-md-1">
                <button type="button" class="btn bg-gradient-danger btn-block font-weight-bold" onclick="window.location = window.location.pathname;"><i class="fas fa-redo"></i> Clear</button>
            </div>
          </div>
        </div>

        <p class="text-muted small mt-3 mb-0">
          {{ $meta['note'] }} Amounts are VAT free unless headed VAT / Total, in {{ fetchcurrencyabb(1) }}.
        </p>

        <hr class="my-3">

        <table class="table table-bordered table-striped table-hover shadow-sm" id="table" width="100%">
            <thead class="bg-gradient-info text-white text-center">
                <tr>
                    <th>Date</th>
                    <th>Document</th>
                    @foreach ($meta['text'] as $label)
                        <th>{{ $label }}</th>
                    @endforeach
                    @foreach ($figures as $label)
                        <th>{{ $label }}</th>
                    @endforeach
                    <th>View</th>
                </tr>
            </thead>

            <tbody>
                @foreach ($report['rows'] as $row)
                    @php
                        $link = \App\Http\Controllers\Pages\VatRegisterController::documentUrl($row['kind'], $row['id']);
                    @endphp
                    <tr>
                        <td data-sort="{{ $row['date'] }}">{{ date('d/m/Y', strtotime($row['date'])) }}</td>
                        <td>@if ($row['sign'] < 0)<i>{{ $row['document'] }}</i>@else<b>{{ $row['document'] }}</b>@endif</td>
                        @foreach (array_keys($meta['text']) as $name)
                            <td>{{ $row[$name] ?? '' }}</td>
                        @endforeach
                        @foreach (array_keys($figures) as $name)
                            <td data-sort="{{ $row[$name] }}" @class(['text-danger' => $row[$name] < 0])>{!! $money($row[$name]) !!}</td>
                        @endforeach
                        <td align="center">
                          @if ($link)
                          <a type="button" class="btn btn-info btn-sm shadow-sm" href="{{ $link }}" target="_blank" title="View"><i class="fas fa-eye"></i> View</a>
                          @endif
                        </td>
                    </tr>
                @endforeach
            </tbody>

            <tfoot class="bg-gradient-secondary text-white font-weight-bold">
                @foreach ($footer as $total => $label)
                <tr>
                    <td colspan="{{ 2 + count($meta['text']) }}" class="text-right">{{ $label }}:</td>
                    @foreach (array_keys($figures) as $name)
                        <td>{!! $money($report['totals'][$total][$name]) !!}</td>
                    @endforeach
                    <td></td>
                </tr>
                @endforeach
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
function setPresetDates(from, to) {
    $('#fromdate').val(from);
    $('#todate').val(to);
}

$(document).ready(function(){

    $('#table').DataTable({
        "scrollX": true,
        dom: 'Bfrtip',
        paging: false,
        "order": [],
        buttons: ['copy', 'csv', 'excel', 'pdf', 'print'].map(function (extend) {
            return { extend: extend, className: 'btn btn-secondary', exportOptions: {columns: @json(range(0, $columns - 1))}, title: @json('VAT Registers — '.$meta['title']), footer: true };
        })
    });

    $('#fromdate,#todate').datepicker({
       todayBtn: "linked",
       autoclose: true,
       todayHighlight: true,
       format: 'dd/mm/yyyy',
    });

   $("#filterbydate").on("click", function () {
    var query = {fromdate: $('#fromdate').val(), todate: $('#todate').val()};
    if ($('#branch').length) {
        query.branch = $('#branch').val();
    }
    window.location = window.location.pathname + "?" + $.param(query);
   });

});
</script>
@endpush
