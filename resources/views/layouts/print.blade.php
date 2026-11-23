{{-- Layout for stand-alone print views (invoice.php, bill.php, voucherc.php ...) that never used includes/header.php.
     The printed documents declare @section('print-document') and then follow the print language of
     Settings > General (App\Support\PrintLocale): lang/dir on <html> plus the Persian font. --}}
@php($printDocument = View::hasSection('print-document'))
<!DOCTYPE html>
@if ($printDocument)
<html lang="{{ \App\Support\PrintLocale::language() }}" dir="{{ \App\Support\PrintLocale::dir() }}" class="print-{{ \App\Support\PrintLocale::dir() }}">
@else
<html lang="en">
@endif
<head>
  <meta charset="utf-8">
  <meta http-equiv="X-UA-Compatible" content="IE=edge">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title>@yield('title', 'Portal | '.$company_name)</title>
  @include('partials.cdns')
  @if ($printDocument)
  {{-- adminlte.min.css (partials.cdns) bundles Bootstrap 4's print rules — body{min-width:992px!important}
       and @page{size:a3} — which the legacy print pages never loaded. They made Chrome lay the A4 documents
       out 992px wide and shrink them to ~80%, pushed to the left (and let page 2 slide up onto page 1).
       Undone here, before the page's own styles, so a page may still set its @page size. --}}
  <style>
    @page { size: auto; }
    @media print { body { min-width: 0 !important; } }
  </style>
  @endif
  @stack('head')
  @if ($printDocument)
  {!! \App\Support\PrintLocale::styles() !!}
  @endif
</head>
<body class="@yield('body-class', 'hold-transition')">
{{-- FTA plan R1.6: a voided document prints VOID however it is printed ($voidStamp shared by the print controller) --}}
@if ($printDocument)
@include('print.partials.void-stamp', ['voidStamp' => $voidStamp ?? null])
@endif
@yield('content')
@include('partials.swal')
@stack('scripts')
</body>
</html>
