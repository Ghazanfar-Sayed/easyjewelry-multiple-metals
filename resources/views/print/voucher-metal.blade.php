{{-- /admin/print/voucher-metal/{id} — print view of the legacy voucherm.php
     (metal payment / receipt voucher; gross/pure weight and value in words via
     NumberFormatter). Icons dropped (no CDN); labels and figures unchanged. --}}
@extends('print.layout')

@php
    $widelogopic = asset('assets/logo/'.cfg('widelogopicid').'.png');
    $amountaccuracy = (int) cfg('amount_accuracy');
    $weightaccuracy = (int) cfg('weight_accuracy');
    $usdaedrate = (float) cfg('usd_aed_rate');
@endphp

@section('title', $prefix.$rowtransaction->id)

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

    @page { size: A4; margin: 0; }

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

    .column { float: left; }

    .columntype {
        float: left;
        width: 29%;
        text-align: center;
        font-size: 20px;
        font-weight: bold;
        margin-top: 30px;
    }

    .row { display: block; }
    .row:after {
        content: "";
        display: table;
        clear: both;
    }

    hr {
        box-sizing: border-box;
        height: 5px;
        border: 2px solid black;
        border-radius: 10px;
        background: linear-gradient(to left, gold, goldenrod);
    }

    table {
        border: 2px solid black;
        width: 100%;
        border-collapse: collapse;
        text-align: center;
        line-height: 20px;
    }
    td { border-left: 2px solid black; }
</style>
@endpush

@push('toolbar')
    <button type="button" id="stampbtn">STAMP</button>
@endpush

@section('content')
    <div class="book">

    <div class="page">

        <div class="row">

            <div class="column" style="width:60%">
                <img src="{{ $widelogopic }}" width="50%">
            </div>

            <div class="columntype">

                @if ((int) $rowtransaction->type == 2)

                    <div style="font-family:'XB Riyaz'">سند قبض</div>
                    <div>Receipt Voucher</div>

                @elseif ((int) $rowtransaction->type == 1)

                    <div style="font-family:'XB Riyaz'">سند صرف</div>
                    <div>Payment Voucher</div>

                @endif

            </div>

        </div>

        <hr>
        <br>

        <div class="row">

            <div class="column" style="width:49%;border: 2px solid black;border-radius:2%;height:13%;padding:1%">

                <span><b>Account</b></span>

                <hr style="width:95%">
                <div>
                    <span>{{ $rowparty->party_name ?? '' }}<br></span>
                    <span>{{ $rowparty->contact_number ?? '' }}<br></span>
                    <span>@if (($rowparty->email ?? '') != ''){{ $rowparty->email }}<br>@endif</span>
                    <span>@if (($rowparty->trn ?? '') != ''){{ $rowparty->trn }}<br>@endif</span>
                </div>

            </div>

            <div class="column" style="margin-left:12%;">

                | <b>Transaction #</b> : {{ $prefix }}{{ $rowtransaction->id }}
                <br>
                <br>
                <br>
                | <b>Transaction Type</b> : {{ $typetext }}
                <br>
                <br>
                <br>
                | <b>Transaction Date</b> : {{ date('d/M/Y', strtotime($rowtransaction->date)) }}
                <br>
                <br>
                <br>
                | <b>Creator</b> : {{ fetchusername($rowtransaction->creator) }}

            </div>

        </div>

        <br>
        <div style="text-align: center;">
            | <span style="font-size:small"><strong> Gold Rate @ &nbsp;&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;$ {{ number_format((float) $rowtransaction->metalozrate, $amountaccuracy) }}/Oz &nbsp;&nbsp;&nbsp;&nbsp;&nbsp;&nbsp; AED {{ number_format((float) $rowtransaction->metalgrate / $usdaedrate, $amountaccuracy) }}/g</strong></span>
        </div>
        <br>

        <table>

            <thead>
                <tr>
                    <th>Description</th>
                    <th>Gross Weight</th>
                    <th>Pure Weight</th>
                    <th>Value</th>
                </tr>
            </thead>

            <tbody>

            @foreach ($details as $row)
                <tr style="border: 1px solid black">
                    <td>{{ $row['description'] }} </td>
                    <td>{{ number_format((float) $row['detail']->gweight, $weightaccuracy) }} g</td>
                    <td>{{ number_format((float) $row['detail']->pweight, $weightaccuracy) }} g</td>
                    <td>{{ number_format((float) $row['detail']->pweight * (float) $rowtransaction->metalgrate, $amountaccuracy) }} AED</td>
                </tr>
            @endforeach

            </tbody>

        </table>

        <br>
        <br>
        <br>
        <br>
        <br>
        <br>

        <table>

            <tr style="border-bottom: 1px solid black">
                <td width="30%"><strong>Gross Amount</strong></td>
                <td>{{ number_format($tgweight, $weightaccuracy) }} g</td>
            </tr>

            <tr style="border-bottom: 1px solid black">
                <td width="30%"><strong>Gross Amount in Words</strong></td>
                <td>{{ $tgweightinwords }} g</td>
            </tr>

            <tr style="border-bottom: 1px solid black">
                <td width="30%"><strong>Pure Amount</strong></td>
                <td>{{ number_format($tpweight, $weightaccuracy) }} g</td>
            </tr>

            <tr style="border-bottom: 1px solid black">
                <td width="30%"><strong>Pure Amount in Words</strong></td>
                <td>{{ $tpweightinwords }} g</td>
            </tr>

            <tr style="border-bottom: 1px solid black">
                <td width="30%"><strong>Value</strong></td>
                <td>{{ number_format($tpweight * (float) $rowtransaction->metalgrate, $amountaccuracy) }} AED</td>
            </tr>

            <tr style="border:0px">
                <td width="30%"><strong>Value in Words</strong></td>
                <td>{{ $valueinwords }} AED</td>
            </tr>

        </table>

        <br>
        <br>
        <br>

        <div id="stamp" style="display:none;opacity:20;margin-top:-50px;margin-bottom:-50px;margin-left:150px"><img src="{{ asset('assets/'.$stamppath.'.png') }}" style="width: 35%;"></div>

        <div class="row">

            <div class="column" style="width:50%">
                <b>Customer Signature: _________________________________</b>
            </div>

            <div class="column" style="width:50%">
                <b>Authorised Signatory: _________________________________</b>
            </div>

        </div>

        <br>
        <br>
        <br>
        <br>
        <br>
        <br>

        <hr>

        <div class="row" style="text-align:center">
            @if (($rowbranch->address ?? '') != '')
                : {{ $rowbranch->address }}<br><br>
            @endif
            @if (($rowbranch->landline_number ?? '') != '')
                : {{ $rowbranch->landline_number }}
            @endif
            @if (($rowbranch->mobile_number ?? '') != '')
                : {{ $rowbranch->mobile_number }}
            @endif
            @if (($rowbranch->email ?? '') != '')
                : {{ $rowbranch->email }}
            @endif
            @if (($rowbranch->trn ?? '') != '')
                : {{ $rowbranch->trn }}
            @endif
        </div>

    </div>

    </div>
@endsection

@push('scripts')
<script>
    document.getElementById('stampbtn').addEventListener('click', function () {
        var stamp = document.getElementById('stamp');
        stamp.style.display = (stamp.style.display === 'none') ? '' : 'none';
    });
</script>
@endpush
