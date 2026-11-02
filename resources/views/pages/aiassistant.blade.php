{{-- AI Assistant (port-era page, no legacy aiassistant.php) — AiassistantController --}}
@extends('layouts.app')

@section('content')
  <div class="content-wrapper">
    <section class="content-header">
      <div class="container-fluid">
        <div class="row mb-2">
          <div class="col-sm-6">
            <h1>AI Assistant</h1>
          </div>
        </div>
      </div>
    </section>

    <section class="content">
      <div class="container-fluid">
        @include('ai.partials.chat', ['usageUrl' => url('/aiusage')])
      </div>
    </section>
  </div>
@endsection
