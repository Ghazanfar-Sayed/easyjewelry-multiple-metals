{{-- The journal voucher sheet of the Classic /journalprint (pages/journalprint) and the panel's
     /admin/print/journal/{id} (print/journal) — one partial so the two prints can never drift apart
     (same idea as print.partials.hedge-voucher). Needs the array of Pages\JournalprintController::data():
     $entry (JournalEntryService::load()), $money, $rate, $difference, $baseCurrency, $rowbranch, $amountinwords. --}}
@use('App\Support\PrintLocale')

@php
    $foreign = (int) $entry['currency'] !== 1;
    $widelogopic = asset('assets/logo/'.cfg('widelogopicid').'.png');
@endphp

<div class="page">

    <div class="row">

        <div class="column" style="width:60%">
            <img src="{{ $widelogopic }}" width="50%">
        </div>

        <div class="columntype">
            @if (PrintLocale::arabic())<div style="font-family:'XB Riyaz'">سند قيد</div>@endif
            <div>{{ pt('Journal Voucher') }}</div>
        </div>

    </div>

    <hr>
    <br>

    <div class="row">

        <div class="column" style="width:49%">

            | <b>{{ pt('Journal #') }}</b> : JV-{{ $entry['entry_no'] }}
            <br>
            <br>
            | <b>{{ pt('Date') }}</b> : {{ pdate($entry['date'], 'd/M/Y') }}
            <br>
            <br>
            | <b>{{ pt('Currency') }}</b> : {{ $entry['currency_abb'] }}
            @if ($foreign)
                <br>
                <br>
                | <b>{{ pt('Exchange Rate') }}</b> : {{ $rate }}
            @endif

        </div>

        <div class="column">

            | <b>{{ pt('Branch') }}</b> : {{ $entry['branch_name'] }}
            <br>
            <br>
            | <b>{{ pt('Creator') }}</b> : {{ $entry['creator_name'] !== '' ? $entry['creator_name'] : '-' }}
            @if ($entry['editor_name'] !== '')
                <br>
                <br>
                | <b>{{ pt('Editor') }}</b> : {{ $entry['editor_name'] }}
            @endif

        </div>

    </div>

    <br>

    <table>
        <tr style="border-bottom:2px solid black">
            <td width="30%"><strong>{{ pt('Memo') }}</strong></td>
            <td>{{ $entry['memo'] !== '' ? $entry['memo'] : '-' }}</td>
        </tr>
    </table>

    <br>
    <br>

    <table>
        <tr style="border-bottom:2px solid black">
            <td width="60%"><strong>{{ pt('Account / Party') }}</strong></td>
            <td><strong>{{ pt('Debit') }}</strong></td>
            <td><strong>{{ pt('Credit') }}</strong></td>
        </tr>
        @foreach ($entry['lines'] as $line)
            <tr style="border-bottom:1px solid black">
                <td style="text-align:start">{{ $line['label'] }}</td>
                <td>{{ $line['debit'] > 0 ? $money($line['debit']).' '.$entry['currency_abb'] : '' }}</td>
                <td>{{ $line['credit'] > 0 ? $money($line['credit']).' '.$entry['currency_abb'] : '' }}</td>
            </tr>
        @endforeach
        <tr style="border-bottom:2px solid black">
            <td><strong>{{ pt('Total') }}</strong> <span class="badge">{{ $difference == 0 ? pt('Balanced') : pt('Difference').' '.$money($difference) }}</span></td>
            <td><strong>{{ $money($entry['total_debit']) }} {{ $entry['currency_abb'] }}</strong></td>
            <td><strong>{{ $money($entry['total_credit']) }} {{ $entry['currency_abb'] }}</strong></td>
        </tr>
    </table>

    <br>

    <table>
        @if ($foreign)
            <tr style="border-bottom:2px solid black">
                <td width="30%"><strong>{{ pt('Home-currency total') }}</strong></td>
                <td>{{ $money($entry['base_total']) }} {{ $baseCurrency }} ({{ $money($entry['total_debit']) }} {{ $entry['currency_abb'] }} × {{ $rate }})</td>
            </tr>
        @endif
        <tr style="border:0px">
            <td width="30%"><strong>{{ pt('Amount in Words') }}</strong></td>
            <td>{{ $amountinwords }} {{ $entry['currency_abb'] }}</td>
        </tr>
    </table>

    <br>
    <br>
    <br>
    <br>
    <br>
    <br>
    <br>
    <br>

    <div class="row">

        <div class="column" style="width:50%">
            <b>{{ pt('Prepared By: _________________________________') }}</b>
        </div>

        <div class="column" style="width:50%">
            <b>{{ pt('Approved By: _________________________________') }}</b>
        </div>

    </div>

    <br>
    <br>
    <br>

    <hr>

    <div class="row" style="text-align:center">
        @if (($rowbranch->address ?? '') != '')
            {{ $rowbranch->address }}<br><br>
        @endif
        @if (($rowbranch->landline_number ?? '') != '')
            {{ $rowbranch->landline_number }}
        @endif
        @if (($rowbranch->mobile_number ?? '') != '')
            &nbsp; {{ $rowbranch->mobile_number }}
        @endif
        @if (($rowbranch->email ?? '') != '')
            &nbsp; {{ $rowbranch->email }}
        @endif
        @if (PrintLocale::vat() && ($rowbranch->trn ?? '') != '')
            &nbsp; {{ $rowbranch->trn }}
        @endif
    </div>

</div>
