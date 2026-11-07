{{-- IP Blocking (port-era, App\Http\Controllers\Pages\IpblockingController). Filament twin: App\Filament\Pages\IpBlocking. --}}
@extends('layouts.app')

@php
  use App\Models\IpRule;
  use App\Services\IpBlocking\Countries;
  $form = [
    'id' => old('id', $edit?->id),
    'action' => old('action', $edit?->action ?? IpRule::BLOCK),
    'type' => old('type', $edit?->type ?? IpRule::TYPE_IP),
    'value' => old('value', $edit && $edit->type !== IpRule::TYPE_COUNTRY ? $edit->value : ''),
    'country' => old('country', $edit && $edit->type === IpRule::TYPE_COUNTRY ? $edit->value : ''),
    'note' => old('note', $edit?->note ?? ''),
    'active' => (bool) old('active', $edit?->active ?? true),
  ];
  $allowOnly = $rules->where('active', true)->where('action', IpRule::ALLOW)->isNotEmpty();
@endphp

@section('content')
  <div class="content-wrapper">
    <section class="content-header">
      <div class="container-fluid">
        <div class="row mb-2">
          <div class="col-sm-6"><h1>IP Blocking</h1></div>
        </div>
      </div>
    </section>

    <section class="content">
      @if (session('ipblocking_ok'))
        <div class="alert alert-success">{{ session('ipblocking_ok') }}</div>
      @endif
      @if (session('ipblocking_error'))
        <div class="alert alert-danger">{{ session('ipblocking_error') }}</div>
      @endif
      @unless ($enabled)
        <div class="alert alert-warning">IP blocking is switched off on this server (<code>IP_BLOCKING_ENABLED=false</code> in .env): the rules below are kept but not applied.</div>
      @endunless

      <div class="row">
        <div class="col-lg-4">
          <div class="card card-outline card-info">
            <div class="card-header"><h3 class="card-title">Your connection</h3></div>
            <div class="card-body">
              <p class="mb-1"><b>Your IP:</b> <code>{{ $myIp }}</code></p>
              <p class="mb-1"><b>Country:</b>
                @if ($myCountry === null) <span class="text-warning">lookup failed</span>
                @elseif ($myCountry === '') <span class="text-muted">private / local network</span>
                @else {{ $myCountry }} — {{ Countries::name($myCountry) }}
                @endif
              </p>
              <p class="mb-0"><b>Result:</b>
                <span class="badge {{ $myDecision->allowed ? 'badge-success' : 'badge-danger' }}">{{ $myDecision->allowed ? 'Allowed' : 'Blocked' }}</span>
                <small class="text-muted">{{ $myDecision->reason }}</small>
              </p>
              <hr>
              <p class="mb-0 small text-muted">
                A change that would block your own IP is refused. Locked out anyway (for example, your IP changed)? Put your IP in
                <code>IP_BLOCKING_BYPASS</code> in .env, or run <code>php artisan ej:ip-blocking off</code>.
              </p>
            </div>
          </div>

          <form method="post" action="{{ url('/ipblocking') }}">
            @csrf
            <div class="card">
              <div class="card-header"><h3 class="card-title">When the country lookup fails</h3></div>
              <div class="card-body">
                <p class="small text-muted">Countries are looked up online ({{ $provider }}) and remembered for {{ (int) config('ipblocking.cache_days', 7) }} days per IP. This choice only matters while country rules exist.</p>
                <div class="custom-control custom-radio">
                  <input class="custom-control-input" type="radio" id="lookup_fail_allow" name="lookup_fail" value="allow" @checked(! $failBlocks)>
                  <label class="custom-control-label" for="lookup_fail_allow">Let the visitor in</label>
                </div>
                <div class="custom-control custom-radio">
                  <input class="custom-control-input" type="radio" id="lookup_fail_block" name="lookup_fail" value="block" @checked($failBlocks)>
                  <label class="custom-control-label" for="lookup_fail_block">Refuse the visitor</label>
                </div>
              </div>
              <div class="card-footer">
                <button type="submit" class="btn btn-success btn-flat float-right" name="savesettings" value="1">Save</button>
              </div>
            </div>
          </form>
        </div>

        <div class="col-lg-8">
          <form method="post" action="{{ url('/ipblocking') }}" id="ruleform">
            @csrf
            <input type="hidden" name="id" value="{{ $form['id'] }}">
            <div class="card card-outline {{ $form['id'] ? 'card-warning' : 'card-success' }}">
              <div class="card-header"><h3 class="card-title">{{ $form['id'] ? 'Edit rule #'.$form['id'] : 'Add rule' }}</h3></div>
              <div class="card-body">
                <div class="row">
                  <div class="col-sm-3 form-group">
                    <label for="action">Action</label>
                    <select class="form-control" name="action" id="action">
                      @foreach (IpRule::ACTIONS as $key => $label)
                        <option value="{{ $key }}" @selected($form['action'] === $key)>{{ $label }}</option>
                      @endforeach
                    </select>
                  </div>
                  <div class="col-sm-3 form-group">
                    <label for="type">Type</label>
                    <select class="form-control" name="type" id="type">
                      @foreach (IpRule::TYPES as $key => $label)
                        <option value="{{ $key }}" @selected($form['type'] === $key)>{{ $label }}</option>
                      @endforeach
                    </select>
                  </div>
                  <div class="col-sm-6 form-group" id="valuegroup">
                    <label for="value" id="valuelabel">IP address</label>
                    <input type="text" class="form-control" name="value" id="value" value="{{ $form['value'] }}" maxlength="100" autocomplete="off">
                    <small class="form-text text-muted" id="valuehelp"></small>
                  </div>
                  <div class="col-sm-6 form-group" id="countrygroup">
                    <label for="country">Country</label>
                    <select class="form-control" name="country" id="country">
                      <option value="">— choose —</option>
                      @foreach (Countries::ALL as $code => $name)
                        <option value="{{ $code }}" @selected($form['country'] === $code)>{{ $name }} ({{ $code }})</option>
                      @endforeach
                    </select>
                  </div>
                </div>
                <div class="row">
                  <div class="col-sm-9 form-group">
                    <label for="note">Note</label>
                    <input type="text" class="form-control" name="note" id="note" value="{{ $form['note'] }}" maxlength="250" placeholder="Why (optional)">
                  </div>
                  <div class="col-sm-3 form-group d-flex align-items-end">
                    <div class="custom-control custom-switch mb-2">
                      <input type="hidden" name="active" value="0">
                      <input type="checkbox" class="custom-control-input" id="active" name="active" value="1" @checked($form['active'])>
                      <label class="custom-control-label" for="active">Active</label>
                    </div>
                  </div>
                </div>
              </div>
              <div class="card-footer">
                @if ($form['id'])
                  <a href="{{ url('/ipblocking') }}" class="btn btn-default">Cancel</a>
                @endif
                <button type="submit" class="btn btn-success btn-flat float-right" name="saverule" value="1">{{ $form['id'] ? 'Save rule' : 'Add rule' }}</button>
              </div>
            </div>
          </form>

          <div class="card">
            <div class="card-header">
              <h3 class="card-title">Rules</h3>
              @if ($allowOnly)
                <span class="badge badge-warning ml-2">Allow-only mode: visitors that match no Allow rule are refused</span>
              @endif
            </div>
            <div class="card-body table-responsive p-0">
              <table class="table table-sm table-hover mb-0">
                <thead>
                  <tr><th>#</th><th>Action</th><th>Type</th><th>Value</th><th>Note</th><th class="text-right">Hits</th><th>Last hit</th><th>Status</th><th></th></tr>
                </thead>
                <tbody>
                  @forelse ($rules as $rule)
                    <tr @class(['text-muted' => ! $rule->active])>
                      <td>{{ $rule->id }}</td>
                      <td><span class="badge {{ $rule->action === IpRule::BLOCK ? 'badge-danger' : 'badge-success' }}">{{ IpRule::ACTIONS[$rule->action] }}</span></td>
                      <td>{{ IpRule::TYPES[$rule->type] ?? $rule->type }}</td>
                      <td><code>{{ $rule->label() }}</code></td>
                      <td>{{ $rule->note }}</td>
                      <td class="text-right">{{ $rule->hits }}</td>
                      <td>{{ $rule->last_hit_at?->format('d-m-Y H:i') }}</td>
                      <td>{{ $rule->active ? 'Active' : 'Inactive' }}</td>
                      <td class="text-nowrap">
                        <a href="{{ url('/ipblocking?edit='.$rule->id) }}" class="btn btn-xs btn-info" title="Edit"><i class="fas fa-edit"></i></a>
                        <form method="post" action="{{ url('/ipblocking') }}" class="d-inline">
                          @csrf
                          <button type="submit" name="togglerule" value="{{ $rule->id }}" class="btn btn-xs btn-warning" title="{{ $rule->active ? 'Deactivate' : 'Activate' }}"><i class="fas {{ $rule->active ? 'fa-pause' : 'fa-play' }}"></i></button>
                        </form>
                        <form method="post" action="{{ url('/ipblocking') }}" class="d-inline" onsubmit="return confirm('Delete this rule?');">
                          @csrf
                          <button type="submit" name="deleterule" value="{{ $rule->id }}" class="btn btn-xs btn-danger" title="Delete"><i class="fas fa-trash"></i></button>
                        </form>
                      </td>
                    </tr>
                  @empty
                    <tr><td colspan="9" class="text-center text-muted">No rules yet: everybody can open the site.</td></tr>
                  @endforelse
                </tbody>
              </table>
            </div>
          </div>

          <div class="card collapsed-card">
            <div class="card-header">
              <h3 class="card-title">Recent blocked attempts ({{ $attempts->count() }}{{ $attempts->count() === 100 ? '+' : '' }})</h3>
              <div class="card-tools"><button type="button" class="btn btn-tool" data-card-widget="collapse"><i class="fas fa-plus"></i></button></div>
            </div>
            <div class="card-body table-responsive p-0">
              <table class="table table-sm table-hover mb-0">
                <thead><tr><th>When</th><th>IP</th><th>Country</th><th>Reason</th><th>Page</th><th>Browser</th><th></th></tr></thead>
                <tbody>
                  @forelse ($attempts as $a)
                    <tr>
                      <td class="text-nowrap">{{ \Illuminate\Support\Carbon::parse($a->created_at)->format('d-m-Y H:i:s') }}</td>
                      <td><code>{{ $a->ip }}</code></td>
                      <td>{{ $a->country ? $a->country.' — '.Countries::name($a->country) : '' }}</td>
                      <td>{{ $a->reason }}</td>
                      <td>{{ $a->method }} {{ \Illuminate\Support\Str::limit($a->path, 40) }}</td>
                      <td><small>{{ \Illuminate\Support\Str::limit($a->user_agent, 50) }}</small></td>
                      <td>
                        @unless ($rules->where('type', IpRule::TYPE_IP)->where('value', $a->ip)->isNotEmpty())
                          <form method="post" action="{{ url('/ipblocking') }}" onsubmit="return confirm('Block {{ $a->ip }}?');">
                            @csrf
                            <button type="submit" name="blockip" value="{{ $a->ip }}" class="btn btn-xs btn-danger">Block IP</button>
                          </form>
                        @endunless
                      </td>
                    </tr>
                  @empty
                    <tr><td colspan="7" class="text-center text-muted">Nobody has been refused yet.</td></tr>
                  @endforelse
                </tbody>
              </table>
            </div>
          </div>
        </div>
      </div>
    </section>
  </div>
@endsection

@push('scripts')
<script>
$(function () {
  var help = {
    ip: ['IP address', 'IPv4 or IPv6, e.g. 203.0.113.7 or 2001:db8::1', '203.0.113.7'],
    range: ['IP range', 'CIDR (203.0.113.0/24) or start-end (10.0.0.1-10.0.0.50)', '203.0.113.0/24']
  };
  function sync() {
    var type = $('#type').val();
    var country = type === 'country';
    $('#valuegroup').toggle(!country);
    $('#countrygroup').toggle(country);
    if (!country) {
      $('#valuelabel').text(help[type][0]);
      $('#valuehelp').text(help[type][1]);
      $('#value').attr('placeholder', help[type][2]);
    }
  }
  $('#type').on('change', sync);
  sync();
});
</script>
@endpush
