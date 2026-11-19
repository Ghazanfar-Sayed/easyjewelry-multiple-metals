{{-- Home dashboard, Today's activity (App\Services\HomeDashboard::todaysActivity), Classic and Filament alike. --}}
<div class="ej-home">
  <div class="ej-home-stats">
    @foreach ($d['types'] as $type)
      <div class="ej-home-stat">
        <div class="ej-home-caption">{{ $type['label'] }}</div>
        <div class="ej-home-mid">{{ $type['count'] }}</div>
        <div class="ej-home-caption ej-home-num" style="text-align:left">{{ \App\Services\HomeDashboard::amount($type['total']) }} {{ $d['base'] }}</div>
      </div>
    @endforeach
  </div>

  <div class="ej-home-label" style="margin-top:1rem">Latest documents</div>
  @if ($d['latest'])
    <div class="ej-home-scroll">
      <table class="ej-home-table">
        <thead><tr><th>Type</th><th>No.</th><th>Party</th><th class="ej-home-num">Amount</th><th>Time</th><th>User</th></tr></thead>
        <tbody>
          @foreach ($d['latest'] as $doc)
            <tr>
              <td>{{ $doc['type'] }}</td>
              <td>@if ($doc['url'])<a href="{{ $doc['url'] }}">#{{ $doc['number'] }}</a>@else#{{ $doc['number'] }}@endif</td>
              <td>{{ $doc['party'] !== '' ? $doc['party'] : '—' }}</td>
              <td class="ej-home-num">{{ \App\Services\HomeDashboard::amount($doc['amount']) }} <span class="ej-home-unit">{{ $doc['currency'] }}</span></td>
              <td>{{ $doc['time'] }}</td>
              <td>{{ $doc['user'] }}</td>
            </tr>
          @endforeach
        </tbody>
      </table>
    </div>
  @else
    <div class="ej-home-empty">Nothing entered today yet.</div>
  @endif

  <div class="ej-home-more"><a href="{{ $d['dailyUrl'] }}">Daily report</a></div>
</div>
