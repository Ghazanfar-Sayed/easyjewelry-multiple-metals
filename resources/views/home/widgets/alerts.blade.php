{{-- Home dashboard, Alerts & reminders (App\Services\HomeDashboard::alerts), Classic and Filament alike. --}}
<div class="ej-home">
  @if ($d['items'])
    <ul class="ej-home-alerts">
      @foreach ($d['items'] as $item)
        <li>
          <span class="ej-home-dot {{ $item['level'] }}" aria-hidden="true"></span>
          <div style="min-width:0">
            <span class="ej-home-kind">{{ ['alert' => 'Alert', 'tax' => 'Tax', 'reminder' => 'Reminder'][$item['kind']] }}</span>
            @if ($item['url'])<a href="{{ $item['url'] }}"><b>{{ $item['title'] }}</b></a>@else<b>{{ $item['title'] }}</b>@endif
            @if ($item['detail'] !== '')<div class="ej-home-caption">{{ $item['detail'] }}</div>@endif
          </div>
        </li>
      @endforeach
    </ul>
  @else
    <div class="ej-home-empty ok">All clear: no open alerts and no reminders due.</div>
  @endif
</div>
