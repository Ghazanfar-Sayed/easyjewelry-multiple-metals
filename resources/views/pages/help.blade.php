{{-- FTA plan F23: the user manual (Pages\HelpController, App\Support\Manual). --}}
@extends('layouts.app')

@section('content')
  <div class="content-wrapper">
    <section class="content-header">
      <div class="container-fluid d-flex justify-content-between align-items-center">
        <h1>{{ $title }}</h1>
        <div>
          <a href="{{ url('/help/print') }}" class="btn btn-default" target="_blank"><i class="fas fa-print"></i> Print the whole manual</a>
          @if (\App\Support\Legacy::role() === 1)
            <a href="{{ url('/help/auditor') }}" class="btn btn-default" target="_blank"><i class="fas fa-user-tie"></i> Auditor guide</a>
          @endif
        </div>
      </div>
    </section>

    <section class="content">
      <div class="row">
        <div class="col-md-3">
          <div class="card">
            <div class="card-header"><h3 class="card-title">Chapters</h3></div>
            <div class="card-body p-0">
              <ul class="nav nav-pills flex-column">
                @foreach ($chapters as $slug => $chapterTitle)
                  <li class="nav-item"><a href="{{ url('/help/'.$slug) }}" class="nav-link {{ $current === $slug ? 'active' : '' }}">{{ $loop->iteration }}. {{ $chapterTitle }}</a></li>
                @endforeach
              </ul>
            </div>
          </div>
        </div>
        <div class="col-md-9">
          <div class="card">
            <div class="card-body manual-text">
              @if ($html === null)
                <p>Choose a chapter on the left, or open <a href="{{ url('/help/print') }}" target="_blank">the whole manual</a> to print it.
                  Every page has a <i class="far fa-question-circle"></i> link at the top that opens the chapter about that page.</p>
                <ol>
                  @foreach ($chapters as $slug => $chapterTitle)<li><a href="{{ url('/help/'.$slug) }}">{{ $chapterTitle }}</a></li>@endforeach
                </ol>
              @else
                {!! $html !!}
              @endif
            </div>
          </div>
        </div>
      </div>
    </section>
  </div>
  <style>
    .manual-text h1 { font-size: 1.8rem; margin-bottom: 1rem; }
    .manual-text h2 { font-size: 1.35rem; margin-top: 1.5rem; }
    .manual-text h3 { font-size: 1.1rem; margin-top: 1.2rem; }
    .manual-text table { width: 100%; margin: .75rem 0 1rem; border-collapse: collapse; }
    .manual-text th, .manual-text td { border: 1px solid #dee2e6; padding: .35rem .5rem; vertical-align: top; }
    .manual-text th { background: rgba(0,0,0,.04); }
    .manual-text code { color: inherit; background: rgba(0,0,0,.06); padding: 0 .25rem; border-radius: 3px; }
  </style>
@endsection
