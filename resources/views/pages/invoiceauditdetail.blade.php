{{-- Port of invoiceauditdetail.php --}}
@extends('layouts.app')

@php
    use App\Services\InvoiceAuditService;
@endphp

@section('content')
<div class="content-wrapper">
  <section class="content-header">
    <div class="container-fluid">
      <div class="row mb-2">
        <div class="col-sm-8">
          <h1>{{ $event->action }} invoice #{{ (int) $event->invoice_id }}</h1>
        </div>
        <div class="col-sm-4 text-right">
          <a class="btn btn-default" href="{{ url('/invoiceaudit') }}?invoice={{ (int) $event->invoice_id }}">Invoice history</a>
          <a class="btn btn-default" href="{{ url('/invoiceaudit') }}">All invoices</a>
        </div>
      </div>
    </div>
  </section>

  <section class="content">
    <div class="card">
      <div class="card-header">
        <h3 class="card-title">
          {{ $username }}
          on {{ date('d/M/Y H:i', strtotime($event->event_at)) }}
        </h3>
      </div>
      <div class="card-body">
        @if ($event->action === 'Edited')
          <h4>What changed</h4>
          <table class="table table-bordered">
            <thead>
              <tr>
                <th>Field</th>
                <th>Before</th>
                <th>After</th>
              </tr>
            </thead>
            <tbody>
              @if (count($changes) === 0)
                <tr><td colspan="3">{{ $event->summary }}</td></tr>
              @endif
              @foreach ($changes as $change)
                <tr>
                  <td>{{ $change['field'] ?? '' }}</td>
                  <td>{{ $change['before'] ?? '' }}</td>
                  <td>{{ $change['after'] ?? '' }}</td>
                </tr>
              @endforeach
            </tbody>
          </table>
        @else
          <p><b>{{ $event->summary }}</b></p>
        @endif

        @if ($twoColumn)
          <div class="row">
        @endif
        @foreach ($panels as $panel)
            @if ($twoColumn)
            <div class="col-md-6">
            @endif
              <h4>{{ $panel['title'] }}</h4>
              {{-- Legacy invoiceAuditRenderState($state) --}}
              @php($state = $panel['state'])
              @if (! is_array($state))
    <p>No snapshot was stored for this event.</p>
              @else
    <table class="table table-sm table-bordered">
      <tbody>
        <tr><th style="width:30%">Invoice</th><td>{{ (int) ($state['id'] ?? 0) }}</td></tr>
        <tr><th>Date</th><td>{{ InvoiceAuditService::displayValue($state['date'] ?? '', 'date') }}</td></tr>
        <tr><th>Reference</th><td>{{ $state['ref'] ?? '' }}</td></tr>
        <tr><th>Customer</th><td>{{ $state['party_name'] ?? '' }}</td></tr>
        <tr><th>Type</th><td>{{ ($state['type'] ?? '').' / '.($state['hedge'] ?? '').' / '.($state['tax'] ?? '') }}</td></tr>
        <tr><th>Currency</th><td>{{ $state['currency'] ?? '' }} @ {{ InvoiceAuditService::displayValue($state['exchange_rate'] ?? 0, 'rate') }}</td></tr>
        <tr><th>Gold oz / gram</th><td>{{ InvoiceAuditService::displayValue($state['metal_oz_rate'] ?? 0, 'rate') }} / {{ InvoiceAuditService::displayValue($state['metal_g_rate'] ?? 0, 'rate') }}</td></tr>
        <tr><th>Quantity</th><td>{{ InvoiceAuditService::displayValue($state['quantity'] ?? 0, 'qty') }}</td></tr>
        <tr><th>Gross / pure weight</th><td>{{ InvoiceAuditService::displayValue($state['gweight'] ?? 0, 'weight') }} g / {{ InvoiceAuditService::displayValue($state['pweight'] ?? 0, 'weight') }} g</td></tr>
        <tr><th>Making</th><td>{{ InvoiceAuditService::displayValue($state['making'] ?? 0, 'amount') }}</td></tr>
        <tr><th>Subtotal / VAT / round off</th><td>{{ InvoiceAuditService::displayValue($state['subtotal'] ?? 0, 'amount') }} / {{ InvoiceAuditService::displayValue($state['vat'] ?? 0, 'amount') }} / {{ InvoiceAuditService::displayValue($state['roundoff'] ?? 0, 'amount') }}</td></tr>
        <tr><th>Total</th><td><b>{{ InvoiceAuditService::displayValue($state['total'] ?? 0, 'amount').' '.($state['currency'] ?? '') }}</b></td></tr>
        <tr><th>Credit</th><td>{{ InvoiceAuditService::displayValue($state['credit'] ?? 0, 'amount') }}</td></tr>
        <tr><th>Salesman</th><td>{{ $state['salesman'] ?? '' }}</td></tr>
        <tr><th>Branch</th><td>{{ $state['branch_name'] ?? '' }}</td></tr>
        <tr><th>Memo</th><td>{{ $state['memo'] ?? '' }}</td></tr>
      </tbody>
    </table>

    <h5>Lines</h5>
    <table class="table table-sm table-bordered">
      <thead>
        <tr>
          <th>Item</th>
          <th>Qty</th>
          <th>G.Weight</th>
          <th>P.Weight</th>
          <th>Making</th>
          <th>Total</th>
        </tr>
      </thead>
      <tbody>
        @if (empty($state['lines']))
          <tr><td colspan="6">No lines</td></tr>
        @endif
        @foreach ((array) ($state['lines'] ?? []) as $line)
          <tr>
            <td>{{ InvoiceAuditService::lineTitle($line) }}</td>
            <td>{{ InvoiceAuditService::displayValue($line['quantity'] ?? 0, 'qty') }}</td>
            <td>{{ InvoiceAuditService::displayValue($line['gweight'] ?? 0, 'weight') }}</td>
            <td>{{ InvoiceAuditService::displayValue($line['pweight'] ?? 0, 'weight') }}</td>
            <td>{{ InvoiceAuditService::displayValue($line['total_making'] ?? 0, 'amount') }}</td>
            <td>{{ InvoiceAuditService::displayValue($line['total'] ?? 0, 'amount') }}</td>
          </tr>
        @endforeach
      </tbody>
    </table>

    <h5>Payments</h5>
    <table class="table table-sm table-bordered">
      <thead>
        <tr>
          <th>Payment</th>
          <th>Amount</th>
        </tr>
      </thead>
      <tbody>
        @if (empty($state['payments']))
          <tr><td colspan="2">No payments on the invoice</td></tr>
        @endif
        @foreach ((array) ($state['payments'] ?? []) as $payment)
          <tr>
            <td>{{ ($payment['kind'] ?? '').': '.($payment['method_name'] ?? '').' / '.($payment['account_name'] ?? '') }}</td>
            <td>{{ InvoiceAuditService::displayValue($payment['amount'] ?? 0, 'amount') }}</td>
          </tr>
        @endforeach
      </tbody>
    </table>
              @endif
            @if ($twoColumn)
            </div>
            @endif
        @endforeach
        @if ($twoColumn)
          </div>
        @endif
      </div>
    </div>
  </section>
</div>
@endsection
