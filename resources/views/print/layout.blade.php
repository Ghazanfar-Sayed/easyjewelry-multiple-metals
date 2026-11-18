{{-- Shared shell of the stand-alone print pages served under /admin/print/*.

     Self-contained on purpose: no CDN library is loaded (the pages must print on
     an offline machine), so everything is plain CSS in this file plus the
     document specific <style> block each view pushes on the 'head' stack.

     Variables available in every view (App\Providers\AppServiceProvider shares
     App\Support\Legacy::vars(), the same values cfg() returns): $company_name,
     $trn, $website, $widelogopicid, $widelogoarpicid, $amount_accuracy,
     $weight_accuracy, $vat_rate, $usd_aed_rate.

     Language / direction come from Settings > General (App\Support\PrintLocale): every
     printed label goes through pt(), dates through pdate(), and the views use logical
     CSS (float: inline-start, margin-inline-start, text-align: end …) so the same markup
     mirrors itself when the page is right to left. --}}
<!DOCTYPE html>
<html lang="{{ \App\Support\PrintLocale::language() }}" dir="{{ \App\Support\PrintLocale::dir() }}" class="print-{{ \App\Support\PrintLocale::dir() }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>@yield('title', $company_name ?? 'Print')</title>
    <link rel="shortcut icon" href="{{ asset('favicon.ico') }}" type="image/x-icon">
    <style>
        html { -webkit-print-color-adjust: exact; print-color-adjust: exact; }

        @page { size: A4; margin: 0; }

        /* Non printing toolbar (Print / Back and the legacy extras) */
        .print-toolbar {
            position: sticky;
            top: 0;
            z-index: 2000;
            display: flex;
            gap: 8px;
            align-items: center;
            padding: 8px 12px;
            background: #1f2937;
            font: 13px/1.4 Arial, Helvetica, sans-serif;
            color: #f9fafb;
        }
        .print-toolbar .spacer { flex: 1 1 auto; }
        .print-toolbar button,
        .print-toolbar a {
            display: inline-block;
            padding: 6px 14px;
            border: 1px solid #4b5563;
            border-radius: 4px;
            background: #f3f4f6;
            color: #111827;
            font: inherit;
            font-weight: bold;
            text-decoration: none;
            cursor: pointer;
        }
        .print-toolbar button:hover,
        .print-toolbar a:hover { background: #e5e7eb; }
        .print-toolbar .title { font-weight: bold; letter-spacing: .04em; }

        @media print {
            .print-toolbar, .no-print, .no-print * { display: none !important; }
        }
    </style>
    @stack('head')
    {!! \App\Support\PrintLocale::styles() !!}
</head>
<body>
<div class="print-toolbar no-print">
    <button type="button" onclick="window.print()">Print</button>
    @stack('toolbar')
    <span class="spacer"></span>
    <span class="title">@yield('toolbar-title', '')</span>
    <a href="{{ $backUrl ?? url('/admin') }}">Back</a>
</div>

@include('print.partials.void-stamp', ['voidStamp' => $voidStamp ?? null])
@yield('content')

@stack('scripts')
</body>
</html>
