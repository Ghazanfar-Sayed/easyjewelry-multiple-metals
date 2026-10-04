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
  @stack('head')
  @if ($printDocument)
  {!! \App\Support\PrintLocale::styles() !!}
  @endif
</head>
<body class="@yield('body-class', 'hold-transition')">
@yield('content')
@include('partials.swal')
@stack('scripts')
</body>
</html>
