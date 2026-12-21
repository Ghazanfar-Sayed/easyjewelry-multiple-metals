{{--
  The home page (Pages\HomeController; the panel's Home page shows the same): the Vendor, Customer, Bank,
  Metal, Inventory and Company Centers of App\Support\QuickActions::centers(), QuickBooks Desktop style. The widgets are on Insights.
--}}
@extends('layouts.app')

@section('content')
  <div class="content-wrapper">
    <section class="content-header">
      <div class="container-fluid">
        @include('home.tabs', ['active' => 'home', 'homeUrl' => url('/home'), 'insightsUrl' => $hasInsights ? url('/insights') : null, 'postDatedUrl' => $hasPostDated ? url('/postdatedtransactions') : null])
        <h1 class="m-0">Home</h1>
      </div>
    </section>

    <section class="content">
      <div class="container-fluid">
        @include('home.centers', ['centers' => $centers, 'ui' => 'classic'])
      </div>
    </section>
  </div>
@endsection
