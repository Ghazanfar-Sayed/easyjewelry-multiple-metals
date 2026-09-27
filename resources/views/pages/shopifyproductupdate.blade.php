{{-- Port of shopifyproductupdate.php: the legacy script only echoed progress lines after includes/header.php --}}
@extends('layouts.app')

@section('content')
{!! implode('', $messages) !!}
{!! $script !!}
@endsection
