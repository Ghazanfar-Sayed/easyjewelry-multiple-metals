{{-- UAE Corporate Tax computation, printed (Pages\CorporatetaxController::print; both UIs link here). --}}
@extends('layouts.print')

@section('title', 'Corporate Tax FY '.$year.' | '.$company_name)

@section('content')
  @php($accuracy = (int) cfg('amount_accuracy'))
  @php($money = fn (float $v): string => number_format($v, $accuracy))
  <div style="max-width:780px;margin:24px auto;padding:0 16px;font-size:14px">
    <div style="display:flex;justify-content:space-between;align-items:flex-end;margin-bottom:14px">
      <div>
        <div style="font-size:1.4em;font-weight:700">{{ $company_name }}</div>
        @if (trim((string) cfg('company_address')) !== '')
          <div style="opacity:.75">{{ cfg('company_address') }}</div>
        @endif
      </div>
      <button type="button" class="btn btn-sm btn-outline-secondary d-print-none" onclick="window.print()"><i class="fas fa-print"></i> Print</button>
    </div>

    @include('partials.corporate-tax', ['ct' => $ct, 'saved' => $saved, 'money' => $money, 'sbrInput' => null])

    @if ($ct['addbacks'] === [] && $ct['deductions'] === [])
      <p style="opacity:.7;margin-top:14px">No add-backs or deductions were entered.</p>
    @endif
    <p style="opacity:.7;margin-top:14px;font-size:.85em">Printed {{ date('d/m/Y H:i') }}. Amounts in the base currency. Prepared from the books; confirm with your tax agent before filing on EmaraTax.</p>
  </div>
@endsection
