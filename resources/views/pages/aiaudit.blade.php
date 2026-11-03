{{-- AI Audit Log (port-era page, no legacy aiaudit.php) — AiauditController / App\Services\Ai\AiAudit --}}
@extends('layouts.app')

@section('content')
<link rel="stylesheet" href="{{ asset('assets/css/ai-chat.css') }}?v={{ @filemtime(public_path('assets/css/ai-chat.css')) }}">
  <div class="content-wrapper">
    <section class="content-header">
      <div class="container-fluid">
        <div class="row mb-2">
          <div class="col-sm-8">
            <h1>AI Audit Log</h1>
            @if ($conversation)
              <p class="text-muted mb-0">Transcript of chat #{{ $conversation->id }} “{{ $conversation->title }}”{{ $conversation->deleted_at ? ' — deleted by its user on '.substr($conversation->deleted_at, 0, 16) : '' }} · <a href="{{ url('/aiaudit') }}">back to all events</a></p>
            @endif
          </div>
        </div>
      </div>
    </section>

    <section class="content">
      <div class="container-fluid">
        @unless ($conversation)
          <form method="get" class="card card-body py-2 mb-3">
            <div class="form-row align-items-end">
              <div class="col-sm-2"><label class="mb-0">From</label><input type="date" class="form-control form-control-sm" name="fromdate" value="{{ $filters['from'] }}"></div>
              <div class="col-sm-2"><label class="mb-0">To</label><input type="date" class="form-control form-control-sm" name="todate" value="{{ $filters['to'] }}"></div>
              <div class="col-sm-2"><label class="mb-0">User</label>
                <select name="user" class="form-control form-control-sm"><option value="">All users</option>
                  @foreach ($users as $id => $name)<option value="{{ $id }}" @selected((string) $filters['user'] === (string) $id)>{{ $name }}</option>@endforeach
                </select>
              </div>
              <div class="col-sm-2"><label class="mb-0">Event</label>
                <select name="event" class="form-control form-control-sm"><option value="">All events</option>
                  @foreach (\App\Services\Ai\AiAudit::EVENTS as $key => $label)<option value="{{ $key }}" @selected($filters['event'] === $key)>{{ $label }}</option>@endforeach
                </select>
              </div>
              <div class="col-sm-2"><label class="mb-0">Result</label>
                <select name="outcome" class="form-control form-control-sm"><option value="">All</option>
                  @foreach (['ok', 'flagged', 'refused', 'blocked', 'error'] as $o)<option value="{{ $o }}" @selected($filters['outcome'] === $o)>{{ $o }}</option>@endforeach
                </select>
              </div>
              <div class="col-sm-2"><button class="btn btn-sm btn-success btn-block" type="submit">Show</button></div>
            </div>
          </form>
        @endunless

        <div class="card">
          <div class="card-body p-0">
            @include('ai.partials.audit-table', ['rows' => $rows, 'conversationUrl' => fn (int $id) => url('/aiaudit?conversation='.$id)])
          </div>
          <div class="card-footer">{{ $rows->links('pagination::bootstrap-4') }}</div>
        </div>
        <small class="text-muted">The audit trail is append-only: the application never changes or deletes it. A chat a user deletes is only hidden from them; its transcript stays here.</small>
      </div>
    </section>
  </div>
@endsection
