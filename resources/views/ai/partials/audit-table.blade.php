{{-- AI Audit Log rows (port-era), shared by the classic /aiaudit page and the Filament AI Audit Log.
     $rows: AiAudit::search() paginator; $conversationUrl: fn (int $id): string — the transcript of one chat. --}}
<div class="ejau-scroll">
  <table class="ejau-table ejau-audit">
    <thead>
      <tr><th>When</th><th>User</th><th>Event</th><th>Subject</th><th>Result</th><th>Details</th><th>Chat</th></tr>
    </thead>
    <tbody>
      @forelse ($rows as $row)
        @php
          $d = $row->detail_data;
          $summary = match ($row->event) {
              'question', 'answer' => (string) ($d['text'] ?? ''),
              'tool' => json_encode($d['input'] ?? [], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
              'navigate' => 'searched "'.($d['query'] ?? '').'"',
              'report.created' => ($d['title'] ?? '').' · '.($d['rows'] ?? 0).' rows',
              'report.opened' => ($d['title'] ?? '').' · '.($d['format'] ?? ''),
              'settings.changed' => collect($d ?? [])->map(fn ($c, $k) => $k.': '.json_encode($c['from'] ?? null, JSON_UNESCAPED_UNICODE).' → '.json_encode($c['to'] ?? null, JSON_UNESCAPED_UNICODE))->implode('; '),
              'policy.changed' => mb_strlen((string) ($d['to'] ?? '')).' characters (was '.mb_strlen((string) ($d['from'] ?? '')).')',
              default => is_array($d) ? json_encode($d, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) : (string) $row->detail,
          };
        @endphp
        <tr>
          <td class="ejau-nowrap">{{ substr((string) $row->created_at, 0, 19) }}</td>
          <td>{{ $row->username }}<br><small class="ejau-mute">{{ $row->ip }}</small></td>
          <td class="ejau-nowrap">{{ $row->event_label }}</td>
          <td>{{ $row->subject }}</td>
          <td class="ejau-nowrap"><span class="ejau-pill ejau-{{ $row->outcome }}">{{ $row->outcome }}</span>@if ($row->duration_ms !== null)<br><small class="ejau-mute">{{ number_format($row->duration_ms) }} ms</small>@endif</td>
          <td dir="auto">
            <div class="ejau-summary">{{ \Illuminate\Support\Str::limit($summary, 220) }}</div>
            @if ($row->detail !== null && (mb_strlen($summary) > 220 || in_array($row->event, ['tool', 'settings.changed', 'policy.changed'], true)))
              <details><summary>Full record</summary><pre class="ejau-pre">{{ json_encode($d ?? $row->detail, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) }}</pre></details>
            @endif
          </td>
          <td class="ejau-nowrap">@if ($row->conversation_id)<a href="{{ $conversationUrl((int) $row->conversation_id) }}">#{{ $row->conversation_id }}</a>@endif</td>
        </tr>
      @empty
        <tr><td colspan="7" class="ejau-note">Nothing recorded for these filters.</td></tr>
      @endforelse
    </tbody>
  </table>
</div>
