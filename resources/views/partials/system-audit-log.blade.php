{{--
    FTA plan F17: the rows of the system audit log (App\Services\ChangeLog) — shared by the panel
    (filament/pages/system-audit-log) and the classic page (pages/systemauditlog). Needs: $rows.
--}}
<table class="table table-sm table-bordered table-striped w-full text-sm">
  <thead>
    <tr>
      <th class="text-left">Time</th>
      <th class="text-left">User</th>
      <th class="text-left">Area</th>
      <th class="text-left">Action</th>
      <th class="text-left">Record</th>
      <th class="text-left">Changes</th>
      <th class="text-left">IP</th>
    </tr>
  </thead>
  <tbody>
    @forelse ($rows as $row)
      <tr>
        <td style="white-space: nowrap;">{{ date('d/m/Y H:i:s', strtotime($row->event_at)) }}</td>
        <td>{{ $row->username ?? ($row->user_id ? '#'.$row->user_id : 'system') }}</td>
        <td>{{ $row->area }}</td>
        <td>{{ $row->action }}</td>
        <td>{{ $row->label }}@if ($row->record_id !== null && $row->record_id !== '' && $row->area !== 'Login') <span style="opacity: .6;">#{{ $row->record_id }}</span>@endif</td>
        <td style="max-width: 40rem; word-break: break-word;">{{ $row->summary }}</td>
        <td>{{ $row->ip }}@if ($row->via) <span style="opacity: .6;">· {{ $row->via }}</span>@endif</td>
      </tr>
    @empty
      <tr><td colspan="7" class="text-center">Nothing was logged in this period.</td></tr>
    @endforelse
  </tbody>
</table>
