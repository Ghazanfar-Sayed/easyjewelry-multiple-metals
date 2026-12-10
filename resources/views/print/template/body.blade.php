{{-- The document body of a user-designed invoice sheet (Settings > Invoice Templates).

     ONE body, included by both wrappers - resources/views/print/template/sheet.blade.php for the
     panel and resources/views/pages/invoice-template-sheet.blade.php for the classic UI - so the
     two UIs cannot drift the way the four built-in sheets can (they have no shared body).

     Every part is printed only when the template's section flag AND the print locale allow it: a
     flag can hide something, never force it. So the UAE-only content (the TRNs, the reverse-charge
     declaration, the Arabic captions) keeps its PrintLocale::vat() / arabic() guard, and the VAT
     lines keep PrintLocale::showVat(). In the FTA tax-invoice print (?format=fta,
     App\Support\TaxInvoice::ftaLayout()) the tax particulars (FTA plan F6,
     print/partials/tax-particulars) print whatever the template's flags say.

     Expects (both documents): $doc, $tpl, $preview, $rowinvoice, $rowparty, $rowbranch, $shortcut.
     Retail adds $rows and $totalgweight; wholesale adds $invoicedetails, $duedatecalc and $fmt. --}}
@use('App\Support\InvoiceTemplate')
@use('App\Support\PrintLocale')

@php
    $wholesale = $doc === 'wholesale';
    $section = fn (string $key) => ! empty($tpl['sections'][$key]);
    $field = fn (string $key) => ! empty($tpl['party_fields'][$key]);

    $aacc = (int) cfg('amount_accuracy');
    $wacc = (int) cfg('weight_accuracy');

    // Pre-resolved by the preview's sample data; looked up here for a real invoice.
    $currencyabb = $currencyabb ?? fetchcurrencyabb($rowinvoice->currency ?? null);
    $salesmanname = $salesmanname ?? fetchsalesmanname($rowinvoice->salesman ?? null);

    $lines = $wholesale ? ($invoicedetails ?? []) : ($rows ?? []);
    $lines = is_array($lines) ? $lines : iterator_to_array($lines);

    $ctxBase = [
        'iteration' => 0,
        'wacc' => $wacc,
        'aacc' => $aacc,
        'currencyabb' => $currencyabb,
        'invoice' => $rowinvoice,
        'totalgweight' => $totalgweight ?? ($rowinvoice->totalgweight ?? 0),
    ];

    // The gold-rate line's AED per pure gram, from the document's own stored rates
    // (App\Support\PrintGoldRate), the same figure as the built-in wholesale sheet. It used to be
    // metalgrate / usd_aed_rate, which is US$ per gram, under "AED".
    $gramrate = \App\Support\PrintGoldRate::gram($rowinvoice ?? null);

    // FTA plan F6: the tax particulars (partials/tax-particulars), from the sheet's own lines so the
    // preview's sample invoice needs no database rows
    $tax = \App\Support\TaxInvoice::for('invoice', $rowinvoice, $rowparty ?? null, $rowbranch ?? null,
        collect($wholesale ? $lines : array_column($lines, 'details'))->filter()->values());
    $fta = \App\Support\TaxInvoice::ftaLayout(); // ?format=fta: the FTA tax-invoice print; without it the existing layout
@endphp

<div class="tpl-page">

    @include('print.template.partials.header')

    @if ($section('header_note') && ($tpl['header_note'] ?? '') !== '')
        <div class="tpl-note tpl-freetext">{!! InvoiceTemplate::freeText($tpl['header_note']) !!}</div>
    @endif

    @if ($section('party_block') || $section('meta_block'))
        <div class="tpl-row" style="margin-top:8px">

            @if ($section('party_block'))
                <div class="tpl-col tpl-billto">
                    <span><b>{{ pt('Bill To') }}</b></span>
                    <div class="tpl-rule" style="height:1px;border:0;background:var(--tpl-border);width:95%"></div>
                    <div>
                        @if ($field('party_name'))<span>{{ $rowparty->party_name ?? '' }}<br></span>@endif
                        @if ($field('party_contact'))<span>{{ $rowparty->contact_number ?? '' }}<br></span>@endif
                        @if ($field('party_email') && ($rowparty->email ?? '') != '')<span>{{ $rowparty->email }}<br></span>@endif
                        @if ($field('party_address') && ($rowparty->address ?? '') != '')<span>{{ $rowparty->address }}<br></span>@endif
                        @if ($field('party_trn') && PrintLocale::vat() && ($rowparty->trn ?? '') != '')<span>@if ($fta)<b>{{ pt($tax->customer['trn_label']) }}:</b> @endif{{ $rowparty->trn }}<br></span>@endif
                    </div>
                </div>
            @endif

            @if ($section('meta_block'))
                <div class="tpl-col tpl-meta">
                    @if ($wholesale)
                        | <b>{{ pt('Type') }}</b> : {{ pt($typeuf ?? '') }}<br>
                    @endif
                    | <b>{{ pt('Invoice #') }}</b> : {{ $shortcut.'-'.$rowinvoice->id }}<br>
                    | <b>{{ pt('Invoice Date') }}</b> : {{ pdate($rowinvoice->date, 'd/M/Y') }}<br>
                    @if ($wholesale && isset($duedatecalc))
                        | <b>{{ pt('Due Date') }}</b> : {{ $duedatecalc }}<br>
                    @endif
                    @if ($section('company_trn') && PrintLocale::vat())
                        | <b>{{ pt('TRN') }}</b> : {{ cfg('trn') }}<br>
                    @endif
                    @if (! $wholesale)
                        | <b>{{ pt('Salesman') }}</b> : {{ $salesmanname }}
                    @endif
                </div>
            @endif

        </div>
    @endif

    {{-- the gold rate in ounce (and per gram) on every invoice, retail too --}}
    @if ($section('gold_rate_line'))
        <div style="text-align:center;margin:8px 0">
            @if (\App\Support\InvoiceMetalRate::applies($rowinvoice->metal_type_id ?? null))
                {{-- an invoice of one metal other than Gold has no ounce rate: its own metal rate (App\Support\InvoiceMetalRate) --}}
                <b>{{ \App\Support\Metal::label($rowinvoice->metal_type_id) }} {{ pt('Rate @') }} {{ \App\Support\InvoiceMetalRate::currency() }} {{ number_format((float) \App\Support\InvoiceMetalRate::of($rowinvoice), $aacc) }}/{{ pt('pure g') }}</b>
            @else
            <b>$ {{ number_format((float) ($rowinvoice->metalozrate ?? 0), $aacc) }}/{{ pt('Oz') }}</b>
            &nbsp;&nbsp;
            <b>{{ pt('AED') }} {{ number_format($gramrate, $aacc) }}/{{ pt('g') }}</b>
            @endif
        </div>
    @endif

    <div style="margin-top:8px">
        @include('print.template.items')
        @include('print.template.summary')

        @if ($wholesale && $section('amount_in_words'))
            @include('print.template.words')
        @endif
    </div>

    {{-- FTA tax-invoice print (?format=fta): the tax particulars and, when a line is reverse charge,
         the Cabinet Decision 127/2024 statement. No template flag hides them; the old "declaration"
         section (the repealed Cabinet Decision 25/2018 text) is replaced by this. --}}
    @if ($fta)
        @include('print.partials.tax-particulars')
    @elseif ($wholesale && $section('declaration') && PrintLocale::vat())
        {{-- The existing layout: the UAE reverse-charge declaration, word for word as the built-in
             wholesale sheet prints it (Cabinet Decision No. 25 of 2018), so it reuses the existing
             lang/fa translations instead of introducing a second wording. --}}
        <div class="tpl-freetext" style="font-size:.7em;line-height:1.4;margin-top:6px">
            {{ pt('This invoice contains the following declarations as defined in Clause 1 of Article(2) of Cabinet Decesion No.(25) of 2018 dated 22nd May, 2018 issued under Federal Decree Law. This is a provisional declaration as the template of declaration still to be provided by the FTA.') }}
            <br>{{ pt('2) The Recipient is registered on the date fo supply.') }}
            {{ pt('3) The Recipient shall calculate Tax on the value of the Goods supplied to him.') }}
            {{ pt('4) The Recipient of the Goods shall calculate the Tax on the value of the Goods supplied to him and shall be responsible for all applicable Tax obligations related to the supply and for calculating the Due Tax in respect of such supplies. And this invoice does not contain any VAT liability as the above conditions are satisfied and hereby accepted and acknowledged by the Recepient Registrant in the State') }}
        </div>
    @endif

    @if ($section('stamp') || $section('paid_stamp'))
        <div class="tpl-stamp-area">
            @if ($section('stamp'))
                <span class="tpl-stamp" id="tplstamp"><img src="{{ stampurl($stamppath ?? 'logo') }}" alt="STAMP"></span>
            @endif
            @if ($section('paid_stamp'))
                <span class="tpl-stamp" id="tplpaid"><img src="{{ asset('assets/paid1.png') }}" alt="PAID"></span>
            @endif
        </div>
    @endif

    @if (! $wholesale && $section('memo'))
        <table class="tpl-table tpl-memo">
            <tr>
                <td class="tpl-label" style="width:20%">{{ pt('Memo') }}</td>
                <td>
                    {{-- In preview the box is read-only and carries NO .memoinvoice class, and the
                         wrapper leaves partials/memo-autosave out, so previewing a template can
                         never POST to /ajax/ajaxupdateinvoicememo and log an edit on invoice 0. --}}
                    @if ($preview)
                        <input value="{{ $rowinvoice->memo ?? '' }}" readonly>
                    @else
                        <input id="{{ $rowinvoice->id }}" class="memoinvoice" value="{{ $rowinvoice->memo ?? '' }}">
                    @endif
                </td>
            </tr>
        </table>
    @endif

    @if (! $wholesale && $section('customer_message'))
        <div class="tpl-row tpl-message">
            <div class="tpl-col" style="width:60%">{{ pt('Thank you for shopping at :company. We appreciate your trust in us and hope to see you again.', ['company' => $company_name]) }}</div>
            @if (PrintLocale::arabic())
                <div class="tpl-col" style="width:40%;text-align:end">شكرًا لتسوقكم معنا. نقدر ثقتكم بنا ونتطلع لرؤيتكم مرة أخرى</div>
            @endif
        </div>
    @endif

    @if ($section('signatures'))
        @include('print.template.partials.signatures')
    @endif

    @if ($section('terms') && ($tpl['terms'] ?? '') !== '')
        <div class="tpl-terms tpl-freetext">
            <strong>{{ pt('Terms & Conditions') }}</strong><br>
            {!! InvoiceTemplate::freeText($tpl['terms']) !!}
        </div>
    @endif

    @if (($tpl['footer_text'] ?? '') !== '')
        <div class="tpl-note tpl-freetext" style="text-align:center">{!! InvoiceTemplate::freeText($tpl['footer_text']) !!}</div>
    @endif

    @if ($section('footer'))
        @include('print.template.partials.footer')
    @endif

</div>

@if (! $wholesale && $section('kyc'))
    @include('print.template.kyc')
@endif
