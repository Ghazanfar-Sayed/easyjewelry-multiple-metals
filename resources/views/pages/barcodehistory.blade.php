{{-- Added after the port: every transaction of one barcoded piece (App\Services\BarcodeHistoryService) --}}
@extends('layouts.app')

@php
  $badges = ['in' => 'badge-success', 'out' => 'badge-danger', 'move' => 'badge-info', 'info' => 'badge-secondary', 'warn' => 'badge-warning'];
@endphp

@section('content')
<div class="content-wrapper">
  <section class="content-header">
    <div class="container-fluid">
      <div class="row mb-2">
        <div class="col-sm-8">
          <h1>Barcode History{{ $barcode !== '' ? ' — '.$barcode : '' }}</h1>
        </div>
        <div class="col-sm-4 text-right">
          <a class="btn btn-default" href="{{ url('/viewbarcodes') }}">Metal Barcodes</a>
        </div>
      </div>
    </div>
  </section>

  <section class="content">
    <div class="card">
      <div class="card-body">
        <form method="get" autocomplete="off">
          <div class="input-group" style="max-width:420px">
            <input type="text" class="form-control" name="barcode" value="{{ $barcode }}" placeholder="Scan or type a barcode" autofocus>
            <div class="input-group-append">
              <button type="submit" class="btn btn-primary"><i class="fas fa-search"></i> Show history</button>
            </div>
          </div>
        </form>
      </div>
    </div>

    @if ($barcode !== '' && ! $history)
      <div class="card">
        <div class="card-body">
          <p class="mb-0">No barcode <b>{{ $barcode }}</b> was found in your branch.</p>
        </div>
      </div>
    @endif

    @if ($history)
      @php($s = $history['summary'])
      <div class="card">
        <div class="card-header">
          <h3 class="card-title"><b>{{ $history['barcode'] }}</b> &nbsp;{{ $s['item_code'] }} &nbsp;{{ $s['description'] }}</h3>
          <span class="badge {{ $badges[$s['status_tone']] }}" style="float:right;font-size:95%">{{ $s['status'] }}</span>
        </div>
        <div class="card-body">
          <div class="row">
            <div class="col-md-3 col-6"><b>Branch</b><br>{{ $s['branch'] }}</div>
            <div class="col-md-3 col-6"><b>Location</b><br>{{ $s['location'] }}</div>
            <div class="col-md-3 col-6"><b>G.Weight</b><br>{{ $s['gweight'] }}</div>
            <div class="col-md-3 col-6"><b>G.Weight Tag</b><br>{{ $s['gweighttag'] }}</div>
          </div>
          <div class="row mt-3">
            <div class="col-md-3 col-6"><b>P.Weight</b><br>{{ $s['pweight'] }}</div>
            <div class="col-md-3 col-6"><b>Purity</b><br>{{ $s['purity'] }}</div>
            <div class="col-md-3 col-6"><b>Unit Making</b><br>{{ $s['unitmaking'] }}</div>
            <div class="col-md-3 col-6"><b>Shopify</b><br>{{ $s['shopify'] }}</div>
          </div>
          @if ($s['remarks'] !== '')
            <div class="row mt-3">
              <div class="col-12"><b>Remarks</b><br>{{ $s['remarks'] }}</div>
            </div>
          @endif
        </div>
      </div>

      <div class="card">
        <div class="card-header">
          <h3 class="card-title">Transactions, oldest first</h3>
        </div>
        <div class="card-body">
          <table class="table table-bordered" id="table" width="100%">
            <thead>
              <tr>
                <th>Date</th>
                <th>Transaction</th>
                <th>Document</th>
                <th>Party</th>
                <th>Branch</th>
                <th>Details</th>
                <th>User</th>
              </tr>
            </thead>
            <tbody>
              @foreach ($history['events'] as $event)
                @php($link = \App\Services\BarcodeHistoryService::classicUrl($event))
                <tr>
                  <td style="white-space:nowrap"><font color="red"><b>{{ $event['date_display'] }}</b></font></td>
                  <td style="white-space:nowrap"><span class="badge {{ $badges[$event['tone']] }}">{{ $event['label'] }}</span></td>
                  <td style="white-space:nowrap">
                    @if ($link)
                      <a href="{{ $link }}" target="_blank">{{ $event['document'] }}</a>
                    @else
                      {{ $event['document'] }}
                    @endif
                    {{ $event['reference'] }}
                  </td>
                  <td>{{ $event['party'] }}</td>
                  <td style="white-space:nowrap"><b>{{ $event['branch'] }}</b></td>
                  <td>{{ $event['details'] }}</td>
                  <td style="white-space:nowrap">{{ $event['user'] }}</td>
                </tr>
              @endforeach
            </tbody>
          </table>
        </div>
      </div>
    @endif
  </section>
</div>
@endsection

@if ($history)
@push('scripts')
<script>
$(document).ready(function () {
    var title = @json('Barcode History '.$history['barcode']);

    $('#table').DataTable({
        "scrollX": true,
        "paging": false,
        // the rows arrive in the order they happened
        "ordering": false,
        dom: 'Bfrtip',
        buttons: [
            { extend: 'copy', className: 'btn btn-primary glyphicon glyphicon-duplicate', title: title },
            { extend: 'csv', className: 'btn btn-primary glyphicon glyphicon-save-file', title: title },
            { extend: 'excel', className: 'btn btn-primary glyphicon glyphicon-list-alt', title: title },
            { extend: 'pdf', className: 'btn btn-primary glyphicon glyphicon-file', title: title },
            { extend: 'print', className: 'btn btn-primary glyphicon glyphicon-print', title: title }
        ]
    });
});
</script>
@endpush
@endif
