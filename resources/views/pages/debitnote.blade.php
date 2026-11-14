{{-- FTA plan F8: issue a tax debit note on an invoice (Pages\DebitnoteController; the panel's View Invoice "Debit note" does the same). --}}
@extends('layouts.app')

@section('content')
  <div class="content-wrapper">
    <section class="content-header">
      <div class="container-fluid"><h1>Debit note on invoice {{ $number }}</h1></div>
    </section>

    <section class="content">
      <div class="card">
        <div class="card-body">
          <p>A debit note charges the customer more on an invoice already issued (a price agreed later, a charge left off). It takes the
            invoice's customer, currency and branch, prints as <b>Tax Debit Note</b> and counts as a sale of its own date.
            @if (! $taxable) The invoice is tax-free, so the debit note carries no VAT. @endif</p>
          <p class="text-muted">Invoice {{ $number }} of {{ date('d/m/Y', strtotime($invoice->date)) }}: total {{ number_format((float) $invoice->total, (int) cfg('amount_accuracy')) }}.
            @foreach ($notes as $n) Debit note <a href="{{ url('/debitnoteprint?id='.$n->id) }}" target="_blank">{{ \App\Support\DebitNote::number($n) }}</a> ({{ number_format((float) $n->total, (int) cfg('amount_accuracy')) }}). @endforeach</p>

          <form method="post" action="{{ url('/debitnote?invoice='.$invoice->id) }}">
            @csrf
            <div class="form-row">
              <div class="form-group col-md-3"><label>Date</label><input type="text" name="date" class="form-control" value="{{ old('date', date('d/m/Y')) }}" placeholder="dd/mm/yyyy" required></div>
              <div class="form-group col-md-9"><label>Reason</label><input type="text" name="reason" class="form-control" maxlength="255" value="{{ old('reason') }}" required></div>
            </div>
            <table class="table table-sm" id="debitlines">
              <thead><tr><th>Charge</th><th style="width:18%">Amount (before VAT)</th><th style="width:10%">VAT</th></tr></thead>
              <tbody>
                @for ($i = 0; $i < 3; $i++)
                  <tr>
                    <td><input type="text" name="description[]" class="form-control" maxlength="255" value="{{ old('description.'.$i) }}" @if ($i === 0) required @endif></td>
                    <td><input type="number" step="0.01" min="0" name="amount[]" class="form-control" value="{{ old('amount.'.$i) }}" @if ($i === 0) required @endif></td>
                    <td>
                      <select name="taxable[]" class="form-control" @disabled(! $taxable)>
                        <option value="1">{{ (float) cfg('vat_rate') }} %</option>
                        <option value="0" @selected(! $taxable)>none</option>
                      </select>
                    </td>
                  </tr>
                @endfor
              </tbody>
            </table>
            <p class="text-muted">Leave a line empty to skip it.</p>
            <button type="submit" name="savedebitnote" value="1" class="btn btn-primary">Issue the debit note</button>
            <a href="{{ url('/viewinvoice?id='.$invoice->id) }}" class="btn btn-default">Back</a>
          </form>
        </div>
      </div>
    </section>
  </div>
@endsection
