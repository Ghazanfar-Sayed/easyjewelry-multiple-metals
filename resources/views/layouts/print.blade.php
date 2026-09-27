{{-- Layout for stand-alone print views (invoice.php, bill.php, voucherc.php ...) that never used includes/header.php --}}
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="utf-8">
  <meta http-equiv="X-UA-Compatible" content="IE=edge">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title>@yield('title', 'Portal | '.$company_name)</title>
  @include('partials.cdns')
  @stack('head')
</head>
<body class="@yield('body-class', 'hold-transition')">
@yield('content')
@include('partials.swal')
@stack('scripts')
</body>
</html>
