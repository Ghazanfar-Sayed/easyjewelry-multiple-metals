{{-- PORT-ERA ADDITION: on a print sheet, the link to the other print of the same sheet and layout —
     the full FTA tax-invoice format (?format=fta, App\Support\TaxInvoice::ftaLayout()) or back to the
     usual print. The sheet's other links (Retail / Wholesale / Built-in Sheet) keep the choice
     (TaxInvoice::keepFormat()).

     $ftaKind  invoice / salesreturn / purchasereturn / bill (TaxInvoice::ftaPrintLabel())
     $classic  true in a Classic sheet's controls bar (a legacy-style button), else a toolbar link --}}
@php
    $ftaOn = \App\Support\TaxInvoice::ftaLayout();
    $switchUrl = $ftaOn
        ? request()->fullUrlWithoutQuery([\App\Support\TaxInvoice::FORMAT_PARAM])
        : request()->fullUrlWithQuery([\App\Support\TaxInvoice::FORMAT_PARAM => \App\Support\TaxInvoice::FORMAT_FTA]);
    $switchLabel = $ftaOn ? 'Usual print' : \App\Support\TaxInvoice::ftaPrintLabel($ftaKind ?? 'invoice');
    $switchTitle = $ftaOn ? 'The everyday print in your existing layout' : \App\Support\TaxInvoice::FTA_PRINT_TOOLTIP;
@endphp
@if (! empty($classic))
<a class="ej-format-switch no-print" href="{{ $switchUrl }}" title="{{ $switchTitle }}"
   style="display:inline-block;height:35px;line-height:35px;padding:0 8px;float:inline-end;margin-inline-end:20px;border:1px solid #767676;border-radius:2px;background:#efefef;color:#000;font:bold 13px Arial, Helvetica, sans-serif;text-decoration:none">{{ $switchLabel }}</a>
@else
<a class="ej-format-switch" href="{{ $switchUrl }}" title="{{ $switchTitle }}">{{ $switchLabel }}</a>
@endif
