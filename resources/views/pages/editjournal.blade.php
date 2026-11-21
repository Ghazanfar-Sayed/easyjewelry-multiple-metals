{{-- Port of editjournal.php — PORT-ERA ADDITION: multi-line General Journal (partials/general-journal-form); keep on re-port --}}
@extends('layouts.app')

@push('head')
@include('partials.general-journal-styles')
@endpush

@section('content')
<form type="action" method="post" action="{{ request()->fullUrl() }}">
  <x-edit-guard doc="journal" :id="$entry['entry_no']" />
@csrf

  <div class="content-wrapper gj-page">
    <section class="content-header">
      <div class="container-fluid">
        <div class="row mb-2">
          <div class="col-sm-6">
            <h1>Journals</h1>
          </div>
          <div class="col-sm-6 text-sm-right">
            <a class="btn btn-outline-secondary btn-sm" href="{{ url('/viewjournal?id='.$entry['entry_no']) }}"><i class="fas fa-eye mr-1"></i> View</a>
            @if ($role == 1)
              <a class="btn btn-outline-info btn-sm" href="{{ url('/journalaudit?journal='.$entry['entry_no']) }}"><i class="fas fa-history mr-1"></i> Audit Log</a>
            @endif
          </div>
        </div>
      </div>
    </section>

    <section class="content">
      <div class="container-fluid">
        @include('partials.general-journal-form', [
            'mode' => 'edit',
            'journalNo' => $entry['entry_no'],
            'currencyAbb' => $entry['currency_abb'],
            'branchName' => $entry['branch_name'],
            'dateValue' => (string) old('date', date('d/m/Y', strtotime($entry['date']) ?: 0)),
            'memo' => (string) old('memo', $entry['memo']),
            'rateField' => 'exchangerateeditjournal',
            'rateValue' => old('exchangerateeditjournal', $entry['exchangerate']),
            'saveName' => 'saveeditjournal',
        ])
        <p class="gj-help mt-n2">
          Created by <b>{{ $entry['creator_name'] ?: '-' }}</b> {{ $entry['created_at'] ? date('d/m/Y h:i A', strtotime($entry['created_at'])) : '' }}
          @if ($entry['editor_name'] !== '')
            · last edited by <b>{{ $entry['editor_name'] }}</b> {{ $entry['edited_at'] ? date('d/m/Y h:i A', strtotime($entry['edited_at'])) : '' }}
          @endif
        </p>
      </div>
    </section>
  </div>

</form>
@endsection
