{{-- The logo / title band shared by the main sheet and the KYC page.

     The Arabic caption and the "Tax Invoice" wording stay behind PrintLocale::arabic() /
     PrintLocale::vat(), so a template flag can hide them but never force them into a document
     printed for a country that should not carry tax content.

     Expects: $doc, $tpl; optional $titleOverride (the KYC page passes its own heading). --}}
@use('App\Support\PrintLocale')

@php
    $showLogo = ! empty($tpl['sections']['logo']);
    $showArabicLogo = ! empty($tpl['sections']['arabic_logo']) && ! empty($arlogoexists);
    $showTitle = ! empty($tpl['sections']['document_title']);

    $widelogopic = asset('assets/logo/'.cfg('widelogopicid').'.png');
    $arlogopic = asset('assets/logo/'.cfg('widelogoarpicid').'.png');

    $title = $titleOverride ?? pt(PrintLocale::vat() ? 'Tax Invoice' : 'Invoice');
    $titleWidth = ($showLogo ? 32 : 0) + ($showArabicLogo ? 32 : 0);
@endphp

<div class="tpl-row">

    @if ($showLogo)
        <div class="tpl-col" style="width:32%">
            <img src="{{ $widelogopic }}" width="80%" alt="">
        </div>
    @endif

    @if ($showTitle)
        <div class="tpl-col tpl-title" style="width:{{ max(30, 100 - $titleWidth) }}%">
            @if (PrintLocale::arabic() && ! isset($titleOverride))
                <div style="font-family:'XB Riyaz'">فاتورة ضريبية</div>
            @endif
            <div>{{ $title }}</div>
            @if (! empty($tpl['sections']['company_name']))
                <div style="font-size:.7em;font-weight:normal">{{ $company_name }}</div>
            @endif
        </div>
    @endif

    @if ($showArabicLogo)
        <div class="tpl-col" style="width:32%">
            <img src="{{ $arlogopic }}" width="100%" alt="">
        </div>
    @endif

</div>

<div class="tpl-rule"></div>
