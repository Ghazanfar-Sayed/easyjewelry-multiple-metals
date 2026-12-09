{{-- /purchasefixingprint?id= — A4 print of a Purchase Fixing voucher (new, no legacy file;
     the print/hedge-voucher conventions: print.layout, no CDN, pt()/pdate() labels).
     Negative amounts print in parentheses, like the reference screenshot's Rounding "(0.32)". --}}
@extends('print.layout')

@section('title'){{ $number }}@endsection

@push('head')
<style>
    body {
        width: 100%;
        height: 100%;
        margin: 0;
        padding: 0;
        background-color: #DBD8D6;
        font: 12pt "Tahoma";
    }
    * {
        box-sizing: border-box;
        -moz-box-sizing: border-box;
    }
    .page {
        width: 210mm;
        min-height: 297mm;
        padding: 10mm;
        margin: 10mm auto;
        border: 1px #D3D3D3 solid;
        border-radius: 5px;
        background: white;
        box-shadow: 0 0 5px rgba(0, 0, 0, 0.1);
    }
    .pf-table {
        width: 100%;
        border-collapse: collapse;
        margin-top: 4mm;
    }
    .pf-table th, .pf-table td {
        border: 1px solid #333;
        padding: 1.5mm 2mm;
        font-size: 10pt;
        text-align: end;
    }
    .pf-table th {
        background: #eee;
    }
    @media print {
        html, body {
            width: 210mm;
            height: 297mm;
        }
        .page {
            margin: 0;
            border: initial;
            border-radius: initial;
            width: initial;
            page-break-after: always;
        }
    }
</style>
@endpush

@section('content')
@php
    $pfAbb = fn ($id) => (string) (DB::table('tbl_currency')->where('id', (int) $id)->value('currency_abbreviation') ?? '');
    $pfMoney = fn ($v) => ($v < 0 ? '(' : '').number_format(abs((float) $v), (int) $amount_accuracy).($v < 0 ? ')' : '');
    $pfRate = fn ($v) => number_format((float) $v, 8);
    $pfWeight = fn ($v) => number_format((float) $v, (int) $weight_accuracy);
@endphp
    <div class="book">
        <div class="page">
            <table style="width:100%">
                <tr>
                    <td style="width:50%;vertical-align:top">
                        <h3 style="margin:0">{{ $company_name }}</h3>
                        <div>{{ pt('TRN') }}: {{ $trn }}</div>
                        <div>{{ $rowbranch->name ?? '' }}</div>
                    </td>
                    <td style="width:50%;vertical-align:top;text-align:end">
                        <h3 style="margin:0">{{ pt('Fixing & Premium') }}</h3>
                        <div><b>{{ $number }}</b></div>
                        <div>{{ pt('Fixing Type') }}: {{ pt(\App\Models\PurchaseFixing::typeLabel($rowfixing->fixing_type)) }}</div>
                    </td>
                </tr>
            </table>

            <table class="pf-table">
                <tr>
                    <th>{{ pt((int) ($rowfixing->position ?? 1) === \App\Models\PurchaseFixing::POSITION_SELL ? 'Customer' : 'Supplier') }}</th>
                    <td>{{ $rowparty->party_name ?? '' }}</td>
                    <th>{{ pt('Document Date') }}</th>
                    <td>{{ pdate($rowfixing->date) }}</td>
                </tr>
                <tr>
                    <th>{{ pt('Position') }}</th>
                    <td>{{ pt(\App\Models\PurchaseFixing::positionLabel($rowfixing->position ?? 1)) }}</td>
                    <th>{{ pt('Reference No') }}</th>
                    <td>{{ $rowfixing->reference_number ?? '' }}</td>
                </tr>
                <tr>
                    <th>{{ pt('Reference Date') }}</th>
                    <td>{{ $rowfixing->reference_date ? pdate($rowfixing->reference_date) : '' }}</td>
                    <th></th>
                    <td></td>
                </tr>
                <tr>
                    <th>{{ pt('Terms of Payment') }}</th>
                    <td>{{ $rowfixing->terms_of_payment ?? '' }}</td>
                    <th>{{ pt('Due Date') }}</th>
                    <td>{{ $rowfixing->due_date ? pdate($rowfixing->due_date) : '' }}</td>
                </tr>
                <tr>
                    <th>{{ pt('Currency') }}</th>
                    <td>{{ $pfAbb($rowfixing->currency) }} @ {{ number_format((float) $rowfixing->exchangerate, (int) cfg('exchange_rate_accuracy')) }}</td>
                    <th>{{ pt('Metal') }}</th>
                    <td>{{ \App\Support\DocumentMetal::label($rowfixing->metal_type_id) }}</td>
                </tr>
            </table>

            <table class="pf-table">
                <tr>
                    <th>{{ pt('Metal Rate') }}</th>
                    <td>{{ $pfRate($rowfixing->metal_rate) }} {{ $pfAbb($rowfixing->rate_currency) }}@{{ $pfRate($rowfixing->metal_rate_exch) }}/{{ $rowfixing->rate_uom }}</td>
                    <th>{{ pt('Metal Rate (AED/g)') }}</th>
                    <td>{{ $pfRate($rowfixing->metal_rate_aed) }}</td>
                </tr>
                <tr>
                    <th>{{ pt('Premium Rate') }}</th>
                    <td>{{ $pfRate($rowfixing->premium_rate) }} {{ $pfAbb($rowfixing->premium_currency) }}@{{ $pfRate($rowfixing->premium_exch) }}/{{ $rowfixing->premium_uom }}</td>
                    <th>{{ pt('Premium Rate (AED/g)') }}</th>
                    <td>{{ $pfRate($rowfixing->premium_rate_aed) }}</td>
                </tr>
            </table>

            <table class="pf-table">
                <tr>
                    <th>{{ pt('Gross Weight (GMS)') }}</th>
                    <th>{{ pt('Actual Pure Wt. (GMS)') }}</th>
                    <th>{{ pt('Metal Value (AED)') }}</th>
                    <th>{{ pt('Premium Value (AED)') }}</th>
                    <th>{{ pt('Total Amount (AED)') }}</th>
                </tr>
                <tr>
                    <td>{{ $pfWeight($rowfixing->gross_weight) }}</td>
                    <td>{{ $pfWeight($rowfixing->pure_weight) }}</td>
                    <td>{{ $pfMoney($rowfixing->metal_value) }}</td>
                    <td>{{ $pfMoney($rowfixing->premium_value) }}</td>
                    <td><b>{{ $pfMoney($rowfixing->gross_amount) }}</b></td>
                </tr>
            </table>

            <table class="pf-table">
                <tr>
                    <th>{{ pt('Gross Amount (AED)') }}</th>
                    <td>{{ $pfMoney($rowfixing->gross_amount) }}</td>
                    <th>{{ pt('Rounding (AED)') }}</th>
                    <td>{{ $pfMoney($rowfixing->rounding) }}</td>
                </tr>
                <tr>
                    <th>{{ pt('Discount (AED)') }}</th>
                    <td>{{ $pfMoney($rowfixing->discount) }}</td>
                    <th>{{ pt('Add. Charges (AED)') }}</th>
                    <td>{{ $pfMoney($rowfixing->additional_charges) }}</td>
                </tr>
                <tr>
                    <th>{{ pt('Net Amount (AED)') }}</th>
                    <td><b>{{ $pfMoney($rowfixing->net_amount) }}</b></td>
                    <th>{{ pt('Total Amount (AED)') }}</th>
                    <td><b>{{ $pfMoney($rowfixing->total) }}</b></td>
                </tr>
                <tr>
                    <th>{{ pt('Cash Payment (AED)') }}</th>
                    <td>{{ $pfMoney($rowfixing->cash_payment) }}</td>
                    <th>{{ pt('Other Payment (AED)') }}</th>
                    <td>{{ $pfMoney($rowfixing->other_payment) }}</td>
                </tr>
                <tr>
                    <th>{{ pt('Outstanding (AED)') }}</th>
                    <td colspan="3"><b>{{ $pfMoney($rowfixing->outstanding) }}</b></td>
                </tr>
            </table>

            @if ($rowfixing->memo)
                <p><b>{{ pt('Notes') }}:</b> {{ $rowfixing->memo }}</p>
            @endif
        </div>
    </div>
@endsection
