{{--
    FTA plan F6 (App\Support\TaxInvoice): the tax particulars of a sales invoice — supplier and recipient
    with their TRNs, the date of supply, each line's unit price, taxable amount, tax code, VAT rate and
    VAT, the totals in AED for another currency, and the reverse-charge statement.

    Printed by every built-in invoice sheet and the template sheet whenever the print country is a VAT
    country: it is mandatory content, so no template option can hide it (memory: templates are options,
    the structure stays in Blade). $tax: App\Support\TaxInvoice.
--}}
@if (\App\Support\PrintLocale::vat())
@php($taxAccuracy = (int) cfg('amount_accuracy'))
@php($taxMoney = fn ($v) => number_format((float) $v, $taxAccuracy))
<div class="tax-particulars">
    <style>
        .tax-particulars { margin-top: 10px; font: 10.5pt Tahoma, Arial, sans-serif; line-height: 1.35; }
        .tax-particulars table { width: 100%; border-collapse: collapse; margin: 0 0 6px 0; }
        .tax-particulars tr { line-height: 1.35 !important; border: 1px solid #555 !important; }
        .tax-particulars td, .tax-particulars th { border: 1px solid #555 !important; padding: 3px 5px; vertical-align: top; line-height: 1.35 !important; }
        .tax-particulars th { background: #eee; font-weight: bold; text-align: center; }
        .tax-particulars .num { text-align: end; white-space: nowrap; }
        .tax-particulars .parties td { width: 50%; }
        .tax-particulars .label { color: #444; font-weight: bold; }
        .tax-particulars .rc { border: 1px solid #555; padding: 5px 7px; margin-top: 4px; font-weight: bold; }
        .tax-particulars .rc-ar { direction: rtl; text-align: right; font-weight: normal; margin-top: 3px; }
    </style>

    <table class="parties">
        <tr>
            <td>
                <span class="label">{{ pt('Supplier') }}</span><br>
                {{ $tax->supplier['name'] }}@if ($tax->supplier['name_ar'] !== '')<br><span dir="rtl">{{ $tax->supplier['name_ar'] }}</span>@endif
                @if ($tax->supplier['address'] !== '')<br>{{ $tax->supplier['address'] }}@endif
                <br><span class="label">{{ pt('TRN') }}:</span> {{ $tax->supplier['trn'] !== '' ? $tax->supplier['trn'] : '—' }}
            </td>
            <td>
                <span class="label">{{ pt('Recipient') }}</span><br>
                {{ $tax->customer['name'] }}
                @if ($tax->customer['address'] !== '')<br>{{ $tax->customer['address'] }}@endif
                @if ($tax->customer['trn'] !== '')<br><span class="label">{{ pt($tax->customer['trn_label']) }}:</span> {{ $tax->customer['trn'] }}@endif
                @if ($tax->supplyDate)<br><span class="label">{{ pt('Date of Supply') }}:</span> {{ pdate($tax->supplyDate, 'd/M/Y') }}@endif
            </td>
        </tr>
    </table>

    @if ($tax->selfBilled)
        {{-- FTA plan F9: issued by the recipient on behalf of the supplier --}}
        <div class="rc" style="font-weight:normal;margin:0 0 6px 0">
            {{ pt('Self-billed invoice issued by the recipient on behalf of the supplier under self-billing agreement :ref.', ['ref' => $tax->agreementRef]) }}
        </div>
    @endif

    <table>
        <tr>
            <th>#</th>
            <th>{{ pt('Description') }}</th>
            <th>{{ pt('Qty') }}</th>
            <th>{{ pt('Unit Price') }}</th>
            <th>{{ pt('Taxable Amount') }}</th>
            <th>{{ pt('Tax Code') }}</th>
            <th>{{ pt('VAT %') }}</th>
            <th>{{ pt('VAT') }}</th>
            <th>{{ pt('Amount incl. VAT') }}</th>
        </tr>
        @foreach ($tax->lines as $i => $line)
            <tr>
                <td class="num">{{ $i + 1 }}</td>
                <td>{{ $line['description'] }}</td>
                <td class="num">{{ rtrim(rtrim(number_format($line['quantity'], 3, '.', ''), '0'), '.') }}</td>
                <td class="num">{{ $taxMoney($line['unit']) }}</td>
                <td class="num">{{ $taxMoney($line['taxable']) }}</td>
                <td style="text-align:center">{{ $line['code'] }}</td>
                <td class="num">{{ rtrim(rtrim(number_format($line['rate'], 2, '.', ''), '0'), '.') }}%</td>
                <td class="num">{{ $taxMoney($line['vat']) }}</td>
                <td class="num">{{ $taxMoney($line['total']) }}</td>
            </tr>
        @endforeach
        <tr>
            <td colspan="4" class="num"><b>{{ pt('Total') }} ({{ $tax->currency }})</b></td>
            <td class="num"><b>{{ $taxMoney($tax->taxable) }}</b></td>
            <td colspan="2"></td>
            <td class="num"><b>{{ $taxMoney($tax->vat) }}</b></td>
            <td class="num"><b>{{ $taxMoney($tax->taxable + $tax->vat) }}</b></td>
        </tr>
        @if (abs($tax->roundoff) >= 0.005)
            <tr>
                <td colspan="8" class="num">{{ pt('Rounding') }}</td>
                <td class="num">{{ $taxMoney($tax->roundoff) }}</td>
            </tr>
        @endif
        @if ($tax->foreignCurrency)
            <tr>
                <td colspan="4" class="num">
                    <b>{{ pt('In :currency', ['currency' => $tax->baseCurrency]) }}</b>
                    ({{ pt('exchange rate') }} 1 {{ $tax->currency }} = {{ rtrim(rtrim(number_format($tax->exchangeRate, 6, '.', ''), '0'), '.') }} {{ $tax->baseCurrency }})
                </td>
                <td class="num"><b>{{ $taxMoney($tax->aed($tax->taxable)) }}</b></td>
                <td colspan="2"></td>
                <td class="num"><b>{{ $taxMoney($tax->aed($tax->vat)) }}</b></td>
                <td class="num"><b>{{ $taxMoney($tax->aed($tax->total)) }}</b></td>
            </tr>
        @endif
    </table>

    @if ($tax->reverseCharge)
        <div class="rc">
            {{ \App\Support\TaxInvoice::RC_STATEMENT }}
            @if (\App\Support\PrintLocale::arabic())<div class="rc-ar">{{ \App\Support\TaxInvoice::RC_STATEMENT_AR }}</div>@endif
        </div>
    @endif
</div>
@endif
