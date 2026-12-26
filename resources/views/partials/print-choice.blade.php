{{-- PORT-ERA ADDITION: the two prints of a document on a Classic view page — the everyday print in the
     existing layout and the same sheet in the full FTA tax-invoice format (?format=fta,
     App\Support\TaxInvoice::ftaLayout()). Whoever prints chooses each time; there is no setting.

     $printUrl   the everyday print (/invoice?id=…, /bill?id=…&layout=wholesale, /admin/print/credit-note/…)
     $kind       invoice / salesreturn / purchasereturn / bill (TaxInvoice::ftaPrintLabel())
     $label      the everyday button's label (default "Print")
     $showNormal false when the page already has its own everyday print button
     $showFta    false hides the FTA print (a bill without a self-billing agreement prints the same either way)
     $disabled   a reason both are disabled (a tax-free invoice), or null
     $rcm        the tbl_invoice / tbl_bill row: adds the RCM (reverse charge) print, ?format=rcm (App\Support\RcmPrint) --}}
@php
    $label ??= 'Print';
    $showNormal ??= true;
    $showFta ??= true;
    $disabled ??= null;
@endphp
@if ($showNormal)
<a class="btn btn-success{{ $disabled ? ' disabled' : '' }}" href="{{ $printUrl }}" target="_blank" @if ($disabled) aria-disabled="true" title="{{ $disabled }}" @endif><i class="fas fa-print"></i> {{ $label }}</a>
@endif
@if ($showFta)
<a class="btn btn-outline-success ej-print-fta{{ $disabled ? ' disabled' : '' }}" href="{{ \App\Support\TaxInvoice::ftaUrl($printUrl) }}" target="_blank"
   title="{{ $disabled ?: \App\Support\TaxInvoice::FTA_PRINT_TOOLTIP }}" @if ($disabled) aria-disabled="true" @endif><i class="fas fa-file-invoice"></i> {{ \App\Support\TaxInvoice::ftaPrintLabel($kind) }}</a>
@endif
@if (isset($rcm) && \App\Support\RcmPrint::offered($kind, $rcm))
@php($rcmProblem = \App\Support\RcmPrint::problem($kind, $rcm))
<a class="btn btn-outline-success ej-print-rcm{{ $rcmProblem ? ' disabled' : '' }}" href="{{ \App\Support\RcmPrint::url($printUrl) }}" target="_blank"
   title="{{ $rcmProblem ?: \App\Support\RcmPrint::TOOLTIP }}" @if ($rcmProblem) aria-disabled="true" style="pointer-events:auto" onclick="return false" @endif><i class="fas fa-file-alt"></i> {{ \App\Support\RcmPrint::LABEL }}</a>
@endif
