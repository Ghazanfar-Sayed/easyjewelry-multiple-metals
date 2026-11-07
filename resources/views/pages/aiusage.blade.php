{{-- AI Usage (port-era page, no legacy aiusage.php) — AiusageController / App\Services\Ai\UsageReport --}}
@extends('layouts.app')

@section('content')
@php($t = $usage['totals'])
@php($b = $usage['budget'])
  <div class="content-wrapper">
    <section class="content-header">
      <div class="container-fluid">
        <div class="row mb-2">
          <div class="col-sm-6"><h1>AI Usage &amp; Cost</h1></div>
          <div class="col-sm-6 text-right">
            @if (\App\Support\LegacyAccess::allows('aiassistant'))
              <a href="{{ url('/aiassistant') }}" class="btn btn-sm btn-outline-secondary">Open the AI Assistant</a>
            @endif
          </div>
        </div>
      </div>
    </section>

    <section class="content">
      <div class="container-fluid">
        <form method="get" class="card card-body py-2 mb-3">
          <div class="form-row align-items-end">
            <div class="col-sm-3"><label class="mb-0">From</label><input type="date" class="form-control form-control-sm" name="fromdate" value="{{ $usage['from'] }}"></div>
            <div class="col-sm-3"><label class="mb-0">To</label><input type="date" class="form-control form-control-sm" name="todate" value="{{ $usage['to'] }}"></div>
            @if ($usage['user_options'] !== [])
              <div class="col-sm-3"><label class="mb-0">User</label>
                <select name="user" class="form-control form-control-sm">
                  <option value="">All users</option>
                  @foreach ($usage['user_options'] as $id => $name)
                    <option value="{{ $id }}" @selected((string) $usage['user'] === (string) $id)>{{ $name }}</option>
                  @endforeach
                </select>
              </div>
            @endif
            <div class="col-sm-3"><button class="btn btn-sm btn-success btn-block" type="submit">Show</button></div>
          </div>
        </form>

        <div class="row">
          @foreach ([
            ['Cost', '$'.number_format($t['cost'], 2), 'fa-dollar-sign', 'bg-warning'],
            ['Questions', number_format($t['questions']), 'fa-comments', 'bg-info'],
            ['Avg / question', '$'.number_format($t['per_question'], 4), 'fa-balance-scale', 'bg-secondary'],
            ['Cache hit rate', $t['cache_hit'].'%', 'fa-bolt', 'bg-success'],
          ] as [$label, $value, $icon, $bg])
            <div class="col-6 col-md-3">
              <div class="info-box">
                <span class="info-box-icon {{ $bg }}"><i class="fas {{ $icon }}"></i></span>
                <div class="info-box-content"><span class="info-box-text">{{ $label }}</span><span class="info-box-number">{{ $value }}</span></div>
              </div>
            </div>
          @endforeach
        </div>

        <div class="card">
          <div class="card-header"><h3 class="card-title">This month against the budgets</h3></div>
          <div class="card-body">
            @foreach ([['Your spending', $b['user_month'], $b['user_cap']], ['Company spending', $b['company_month'], $b['company_cap']]] as [$label, $spent, $cap])
              <div class="mb-2">
                <div class="d-flex justify-content-between"><span>{{ $label }}</span><span>${{ number_format($spent, 2) }} {{ $cap > 0 ? 'of $'.number_format($cap, 2) : '(no limit)' }}</span></div>
                @if ($cap > 0)
                  @php($pct = min(100, round(100 * $spent / $cap)))
                  <div class="progress progress-sm"><div class="progress-bar {{ $pct >= 80 ? 'bg-danger' : 'bg-success' }}" style="width: {{ $pct }}%"></div></div>
                @endif
              </div>
            @endforeach
            <small class="text-muted">At 100% new questions are refused until next month, or until an admin raises the limit in Settings &gt; General &gt; AI Assistant.</small>
          </div>
        </div>

        <div class="card">
          <div class="card-header"><h3 class="card-title">Cost per day</h3></div>
          <div class="card-body"><canvas id="aiUsageChart" height="80"></canvas></div>
        </div>

        <div class="row">
          <div class="col-md-6">
            <div class="card">
              <div class="card-header"><h3 class="card-title">By user</h3></div>
              <div class="card-body p-0">
                <table class="table table-sm table-striped mb-0">
                  <thead><tr><th>User</th><th class="text-right">Model calls</th><th class="text-right">Cost</th></tr></thead>
                  <tbody>
                    @forelse ($usage['users'] as $row)
                      <tr><td>{{ $row['user'] }}</td><td class="text-right">{{ number_format($row['calls']) }}</td><td class="text-right">${{ number_format($row['cost'], 4) }}</td></tr>
                    @empty
                      <tr><td colspan="3" class="text-muted">No usage in this period.</td></tr>
                    @endforelse
                  </tbody>
                </table>
              </div>
            </div>
          </div>
          <div class="col-md-6">
            <div class="card">
              <div class="card-header"><h3 class="card-title">By model</h3></div>
              <div class="card-body p-0">
                <table class="table table-sm table-striped mb-0">
                  <thead><tr><th>Model</th><th class="text-right">Calls</th><th class="text-right">Cache hit</th><th class="text-right">Cost</th></tr></thead>
                  <tbody>
                    @forelse ($usage['models'] as $row)
                      <tr><td>{{ $row['model'] }}</td><td class="text-right">{{ number_format($row['calls']) }}</td><td class="text-right">{{ $row['cache_hit'] }}%</td><td class="text-right">${{ number_format($row['cost'], 4) }}</td></tr>
                    @empty
                      <tr><td colspan="4" class="text-muted">No usage in this period.</td></tr>
                    @endforelse
                  </tbody>
                </table>
              </div>
            </div>
          </div>
        </div>

        <div class="card">
          <div class="card-header"><h3 class="card-title">Most expensive questions</h3></div>
          <div class="card-body p-0">
            <table class="table table-sm table-striped mb-0">
              <thead><tr><th>When</th><th>User</th><th>Question</th><th class="text-right">Model calls</th><th class="text-right">Cost</th></tr></thead>
              <tbody>
                @forelse ($usage['top'] as $row)
                  <tr><td class="text-nowrap">{{ substr($row['at'], 0, 16) }}</td><td>{{ $row['user'] }}</td><td dir="auto">{{ $row['question'] }}</td><td class="text-right">{{ $row['calls'] }}</td><td class="text-right">${{ number_format($row['cost'], 4) }}</td></tr>
                @empty
                  <tr><td colspan="5" class="text-muted">No questions in this period.</td></tr>
                @endforelse
              </tbody>
            </table>
          </div>
        </div>

        <div class="card">
          <div class="card-header"><h3 class="card-title">Tokens</h3></div>
          <div class="card-body">
            <div class="row text-center">
              <div class="col"><b>{{ number_format($t['input']) }}</b><br><small>new input</small></div>
              <div class="col"><b>{{ number_format($t['cache_read']) }}</b><br><small>read from cache</small></div>
              <div class="col"><b>{{ number_format($t['cache_write']) }}</b><br><small>written to cache</small></div>
              <div class="col"><b>{{ number_format($t['output']) }}</b><br><small>output (incl. thinking)</small></div>
            </div>
            <small class="text-muted d-block mt-2">The rules, the table index and the privacy &amp; policy are cached for an hour, so a question asked after the first one of the hour re-reads them at a small fraction of the price. A higher cache hit rate means lower cost.</small>
          </div>
        </div>
      </div>
    </section>
  </div>
@endsection

@push('scripts')
<script>
  (function () {
    var days = @json($usage['days']);
    var el = document.getElementById('aiUsageChart');
    if (!el || !window.Chart) { return; }
    new Chart(el, {
      type: 'bar',
      data: {
        labels: days.map(function (d) { return d.day; }),
        datasets: [{ label: 'Cost (USD)', data: days.map(function (d) { return d.cost; }), backgroundColor: '#007bff', maxBarThickness: 48 }]
      },
      options: { plugins: { legend: { display: false } }, scales: { y: { beginAtZero: true } } }
    });
  })();
</script>
@endpush
