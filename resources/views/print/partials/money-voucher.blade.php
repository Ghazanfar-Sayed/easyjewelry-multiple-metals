{{-- The voucher sheet of a cheque or a bank transfer, Classic and panel. Needs $voucher (App\Support\MoneyVoucher). --}}
@use('App\Support\PrintLocale')

<div class="page">

    <div class="row">

        <div class="column" style="width:60%">
            <img src="{{ asset('assets/logo/'.cfg('widelogopicid').'.png') }}" width="50%">
        </div>

        <div class="columntype">
            @if (PrintLocale::arabic())<div style="font-family:'XB Riyaz'">{{ $voucher['arabic'] }}</div>@endif
            <div>{{ pt($voucher['title']) }}</div>
        </div>

    </div>

    <hr>
    <br>

    <div class="row">
        @foreach (['left', 'right'] as $side)
        <div class="column" style="width:49%">
            @foreach ($voucher[$side] as $label => $value)
                | <b>{{ pt($label) }}</b> : {{ $value !== '' ? $value : '-' }}
                <br>
                <br>
            @endforeach
        </div>
        @endforeach
    </div>

    <table>
        <tr style="border-bottom:2px solid black">
            <td width="30%"><strong>{{ pt('Memo') }}</strong></td>
            <td>{{ $voucher['memo'] !== '' ? $voucher['memo'] : '-' }}</td>
        </tr>
    </table>

    <br>
    <br>

    <table>
        <tr style="border-bottom:2px solid black">
            @foreach ($voucher['head'] as $head)
                <td><strong>{{ $head !== '' ? pt($head) : '' }}</strong></td>
            @endforeach
        </tr>
        @foreach ($voucher['rows'] as $row)
            <tr style="border-bottom:1px solid black">
                @foreach ($row as $cell)
                    <td>{{ $cell }}</td>
                @endforeach
            </tr>
        @endforeach
        @if ($voucher['total'] !== [])
            <tr style="border-bottom:2px solid black">
                @foreach ($voucher['total'] as $cell)
                    <td><strong>{{ $loop->first ? pt($cell) : $cell }}</strong></td>
                @endforeach
            </tr>
        @endif
    </table>

    <br>

    <table>
        <tr style="border:0px">
            <td width="30%"><strong>{{ pt('Amount in Words') }}</strong></td>
            <td>{{ $voucher['words'] }}</td>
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

    <div class="row">

        <div class="column" style="width:50%">
            <b>{{ pt('Customer Signature: _________________________________') }}</b>
        </div>

        <div class="column" style="width:50%">
            <b>{{ pt('Authorized Signatory: _________________________________') }}</b>
        </div>

    </div>

    <br>
    <br>
    <br>

    <hr>

    <div class="row" style="text-align:center">
        @if (($voucher['rowbranch']->address ?? '') != '')
            {{ $voucher['rowbranch']->address }}<br><br>
        @endif
        @if (($voucher['rowbranch']->landline_number ?? '') != '')
            {{ $voucher['rowbranch']->landline_number }}
        @endif
        @if (($voucher['rowbranch']->mobile_number ?? '') != '')
            &nbsp; {{ $voucher['rowbranch']->mobile_number }}
        @endif
        @if (($voucher['rowbranch']->email ?? '') != '')
            &nbsp; {{ $voucher['rowbranch']->email }}
        @endif
        @if (PrintLocale::vat() && ($voucher['rowbranch']->trn ?? '') != '')
            &nbsp; {{ $voucher['rowbranch']->trn }}
        @endif
    </div>

</div>
