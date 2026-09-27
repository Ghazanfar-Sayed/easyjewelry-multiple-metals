{{-- Port of shopifyproductupload.php: on success the controller redirects to the Shopify admin page; this view only shows the legacy die()/error text --}}
@extends('layouts.app')

@section('content')
<pre style="white-space:pre-wrap">{!! implode('', $messages) !!}</pre>
@endsection
