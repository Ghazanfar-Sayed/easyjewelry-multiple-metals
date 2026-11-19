{{-- Home dashboard, Cash & bank (App\Services\HomeDashboard::cashAndBank), Classic and Filament alike. --}}
<div class="ej-home">
  <div class="ej-home-label">Total in {{ $d['base'] }}</div>
  <div class="ej-home-big {{ $d['total'] < 0 ? 'ej-home-neg' : '' }}">{{ \App\Services\HomeDashboard::amount($d['total']) }} <span class="ej-home-unit">{{ $d['base'] }}</span></div>
  <div class="ej-home-caption">{{ count($d['accounts']) }} {{ count($d['accounts']) === 1 ? 'account' : 'accounts' }} · balances as of today{{ $d['allBranches'] ? ' · all branches' : '' }}</div>

  @if ($d['accounts'])
    <ul class="ej-home-list">
      @foreach ($d['accounts'] as $a)
        <li>
          <span class="ej-home-name">
            @if ($a['url'])<a href="{{ $a['url'] }}" title="Account statement">{{ $a['name'] }}</a>@else{{ $a['name'] }}@endif
            @if ($d['allBranches'])<small>{{ $a['branch'] }}</small>@endif
          </span>
          <span class="ej-home-num {{ $a['balance'] < 0 ? 'ej-home-neg' : '' }}">
            {{ \App\Services\HomeDashboard::amount($a['balance']) }} <span class="ej-home-unit">{{ $a['currency'] }}</span>
            @if ($a['foreign'])<small>≈ {{ \App\Services\HomeDashboard::amount($a['base']) }} {{ $d['base'] }}</small>@endif
          </span>
        </li>
      @endforeach
    </ul>
  @else
    <div class="ej-home-empty">No bank or cash accounts in this branch.</div>
  @endif

  <div class="ej-home-more"><a href="{{ $d['chartUrl'] }}">Chart of accounts</a></div>
</div>
