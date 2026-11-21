{{-- Port of viewjournal.php — PORT-ERA ADDITION: the whole multi-line journal entry (JournalEntryService::load()); keep on re-port --}}
@extends('layouts.app')

@push('head')
@include('partials.general-journal-styles')
@endpush

@php
    $fmt = fn ($n) => number_format((float) $n, (int) $amount_accuracy);
    $dt = fn ($v) => $v ? date('d/m/Y h:i A', strtotime((string) $v) ?: 0) : '';
@endphp

@section('content')
  <div class="content-wrapper gj-page">
    <section class="content-header">
      <div class="container-fluid">
        <div class="row mb-2">
          <div class="col-sm-6">
            <h1>Journals</h1>
          </div>
          @if ($role == 1 && $entry)
          <div class="col-sm-6 text-sm-right">
            <a class="btn btn-info btn-sm" href="{{ url('/journalaudit') }}?journal={{ (int) $entry['entry_no'] }}"><i class="fas fa-history"></i> Audit Log</a>
          </div>
          @endif
        </div>
      </div>
    </section>

    <section class="content">
      <div class="container-fluid">
      @if (! $entry)
        <div class="gj-card">
          <div class="gj-card-body">
            <div class="gj-empty">
              <p class="font-weight-bold">Journal not found</p>
              <p class="gj-muted small mt-1">Journal #{{ (int) $id }} does not exist or was deleted.</p>
              <a class="btn btn-outline-secondary btn-sm mt-3" href="{{ url('/viewjournals') }}">Back to journals</a>
            </div>
          </div>
        </div>
      @else
        @php($foreign = (int) $entry['currency'] !== 1)
        <div class="gj-card">
          <div class="gj-card-head">
            <div class="gj-head-left">
              <span class="gj-icon"><i class="fas fa-book"></i></span>
              <div>
                <h3 class="gj-title">Journal #{{ $entry['entry_no'] }}</h3>
                <p class="gj-sub">{{ date('d/M/Y', strtotime($entry['date']) ?: 0) }}{{ $entry['memo'] !== '' ? ' · '.$entry['memo'] : '' }}</p>
              </div>
            </div>
            <div class="d-flex flex-wrap align-items-center" style="gap:.4rem">
              @if ($entry['locked_year'])
                <a href="{{ \App\Services\CorporateTaxService::lockUrl($entry['locked_year']) }}" class="badge badge-secondary" style="white-space:normal" title="{{ \App\Services\CorporateTaxService::lockMessage($entry['locked_year']) }}"><i class="fas fa-lock"></i> {{ \App\Services\CorporateTaxService::lockBadge($entry['locked_year']) }}</a>
              @endif
              <span class="gj-pill gj-pill-ok">Balanced</span>
              <span class="gj-branch-badge"><i class="fas fa-store-alt"></i> {{ $entry['branch_name'] }}</span>
            </div>
          </div>

          <div class="gj-card-body">
            <div class="gj-facts mb-4">
              <div><p class="gj-kicker">Journal #</p><div class="gj-fact-value">{{ $entry['entry_no'] }}</div></div>
              <div><p class="gj-kicker">Date</p><div class="gj-fact-value">{{ date('d/m/Y', strtotime($entry['date']) ?: 0) }}</div></div>
              <div><p class="gj-kicker">Currency</p><div class="gj-fact-value">{{ $entry['currency_abb'] }}@if ($foreign) <span class="gj-muted small">· rate {{ rtrim(rtrim(number_format($entry['exchangerate'], (int) $exchange_rate_accuracy), '0'), '.') }} to {{ $baseCurrency }}</span>@endif</div></div>
              <div><p class="gj-kicker">Branch</p><div class="gj-fact-value">{{ $entry['branch_name'] }}</div></div>
              <div class="gj-span-2" style="grid-column: span 2"><p class="gj-kicker">Memo</p><div class="gj-fact-value">{{ $entry['memo'] !== '' ? $entry['memo'] : '—' }}</div></div>
              <div><p class="gj-kicker">Created by</p><div class="gj-fact-value">{{ $entry['creator_name'] ?: '-' }} <span class="gj-muted small d-block">{{ $dt($entry['created_at']) }}</span></div></div>
              <div><p class="gj-kicker">Last edited by</p><div class="gj-fact-value">{{ $entry['editor_name'] ?: '—' }} <span class="gj-muted small d-block">{{ $dt($entry['edited_at']) }}</span></div></div>
            </div>

            <table class="gj-view-lines" id="gj-view-lines">
              <thead>
                <tr>
                  <th>Account / party</th>
                  <th class="text-right" style="width:20%">Debit ({{ $entry['currency_abb'] }})</th>
                  <th class="text-right" style="width:20%">Credit ({{ $entry['currency_abb'] }})</th>
                </tr>
              </thead>
              <tbody>
                @foreach ($entry['lines'] as $line)
                  <tr>
                    <td data-label="Account / party">
                      <a href="{{ url(($line['is_party'] ? '/partystatement' : '/accountstatement').'?id='.$line['id']) }}" title="Open the {{ $line['is_party'] ? 'party' : 'account' }} statement">{{ $line['label'] }}</a>
                    </td>
                    <td data-label="Debit" class="gj-num">{{ $line['debit'] > 0 ? $fmt($line['debit']) : '' }}</td>
                    <td data-label="Credit" class="gj-num">{{ $line['credit'] > 0 ? $fmt($line['credit']) : '' }}</td>
                  </tr>
                @endforeach
              </tbody>
              <tfoot>
                <tr>
                  <td data-label="">Total</td>
                  <td data-label="Total debit" class="gj-num">{{ $fmt($entry['total_debit']) }}</td>
                  <td data-label="Total credit" class="gj-num">{{ $fmt($entry['total_credit']) }}</td>
                </tr>
              </tfoot>
            </table>

            @if ($foreign)
              <p class="gj-help"><b>Home-currency total: {{ $fmt($entry['base_total']) }} {{ $baseCurrency }}</b> ({{ $fmt($entry['total']) }} {{ $entry['currency_abb'] }} × {{ rtrim(rtrim(number_format($entry['exchangerate'], (int) $exchange_rate_accuracy), '0'), '.') }}).</p>
            @endif
            <p class="gj-help">Select an account or party to open its statement.</p>
          </div>

          <div class="gj-card-foot" style="justify-content:space-between">
            <button class="btn btn-outline-secondary" onclick="window.history.go(-1); return false;"><i class="fas fa-arrow-left mr-1"></i> Back</button>
            <div class="d-flex flex-wrap" style="gap:.5rem">
              @if (! $entry['locked_year'])
                <button type="button" id="{{ $entry['entry_no'] }}" class="btn btn-outline-danger btndeleteviewjournal" data-summary="Journal #{{ $entry['entry_no'] }} · {{ date('d/m/Y', strtotime($entry['date']) ?: 0) }} · {{ $fmt($entry['total']) }} {{ $entry['currency_abb'] }} · {{ count($entry['lines']) }} lines"><i class="fas fa-trash-alt mr-1"></i> Delete</button>
                <a href="{{ url('/editjournal?id='.$entry['entry_no']) }}" class="btn btn-warning btneditviewjournal"><i class="fas fa-edit mr-1"></i> Edit</a>
              @endif
            </div>
          </div>
        </div>
      @endif
      </div>
    </section>
  </div>
@endsection

@push('scripts')
<script>
$(document).ready(function () {
  $('.btndeleteviewjournal').on('click', function () {
    var pid = $(this).attr('id');
    swal({
      title: 'Delete this journal entry?',
      text: $(this).data('summary') + "\n\nEvery line of the entry is removed from the ledgers and reports. The deletion is recorded in the audit log.",
      icon: 'warning',
      buttons: ['Cancel', 'Delete journal'],
      dangerMode: true,
    }).then(function (willDelete) {
      if (!willDelete) { return; }
      $.ajax({
        url: '{{ url('/ajax/ajaxdelete') }}',
        type: 'post',
        data: { id: pid, type: 37 },
        success: function () { window.location.href = '{{ url('/viewjournals') }}'; }
        // a refusal (CT lock, edit lock, closed period) answers 409 / 423: partials/edit-guard and partials/closing-date show it
      });
    });
  });
});
</script>
@endpush
