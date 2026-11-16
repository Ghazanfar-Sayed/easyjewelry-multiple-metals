{{-- Settings > General "AI Assistant" tab (port-era), included inside the one form of pages/generalset.blade.php.
     Its fields are saved by the page's Save through AisettingsController::saveRequest() / App\Services\Ai\AiSettings,
     like the Filament tab; same field order and labels as App\Filament\Pages\GeneralSettings. --}}
@use('App\Services\Ai\AiSettings')
@use('App\Services\Ai\AiCommands')
@use('App\Support\LegacyAccess')
@php
  $aiPolicy = old('ai_policy_text', AiSettings::policyText());
  $aiTokens = AiSettings::approxTokens(AiSettings::policyText());
  $aiOld = session()->hasOldInput('ai_settings_form');
  $aiCommands = $aiOld ? array_values((array) old('ai_commands', [])) : AiCommands::custom();
@endphp
<input type="hidden" name="ai_settings_form" value="1">

<p class="gs-help">
  Answers questions about the company, builds printable reports and explains how to use the software. Who may use it is set per role (pages "aiassistant", "aiusage" and "aiaudit"); what it may show follows each user's own report and document permissions. It is read-only and every step is in the AI Audit Log.
  <span class="badge {{ AiSettings::apiKeySet() ? 'badge-success' : 'badge-warning' }}">
    {{ AiSettings::apiKeySet() ? 'API key: set in .env' : 'API key: not set — add ANTHROPIC_API_KEY to .env' }}
  </span>
</p>
<p>
  @if (LegacyAccess::allows('aiusage'))
    <a href="{{ url('/aiusage') }}" class="mr-3"><i class="fas fa-chart-bar" style="color:inherit"></i> AI usage &amp; cost</a>
  @endif
  @if (LegacyAccess::allows('aiaudit'))
    <a href="{{ url('/aiaudit') }}"><i class="fas fa-clipboard-list" style="color:inherit"></i> AI Audit Log</a>
  @endif
</p>

<div class="gs-group">
  <h5>Assistant</h5>
  <div class="row">
    <div class="col-md-3 form-group">
      <div class="custom-control custom-switch mt-md-4">
        <input type="hidden" name="ai_enabled" value="0">
        <input type="checkbox" class="custom-control-input" id="ai_enabled" name="ai_enabled" value="1" @checked($aiOld ? (bool) old('ai_enabled') : AiSettings::enabled())>
        <label class="custom-control-label" for="ai_enabled">Switched on</label>
      </div>
    </div>
    <div class="col-md-5 form-group">
      <label>Model</label>
      <select class="form-control" name="ai_model">
        @foreach (AiSettings::modelOptions() as $id => $label)
          <option value="{{ $id }}" @selected(old('ai_model', AiSettings::model()) === $id)>{{ $label }}</option>
        @endforeach
      </select>
    </div>
    <div class="col-md-4 form-group">
      <label>Effort</label>
      <select class="form-control" name="ai_effort">
        @foreach (config('ai.efforts') as $id => $label)
          <option value="{{ $id }}" @selected(old('ai_effort', AiSettings::effort()) === $id)>{{ $label }}</option>
        @endforeach
      </select>
      <small class="gs-help">How much the model thinks before it answers. Low is usually enough and costs the least.</small>
    </div>
  </div>
</div>

<div class="gs-group">
  <h5>Budgets</h5>
  <div class="row">
    <div class="col-md-4 form-group">
      <label>Company budget per month (USD)</label>
      <input type="number" class="form-control" name="ai_monthly_budget" min="0" step="0.01" value="{{ old('ai_monthly_budget', AiSettings::monthlyBudget()) }}">
      <small class="gs-help">0 = no limit. New questions are refused once it is reached.</small>
    </div>
    <div class="col-md-4 form-group">
      <label>Budget per user per month (USD)</label>
      <input type="number" class="form-control" name="ai_user_monthly_budget" min="0" step="0.01" value="{{ old('ai_user_monthly_budget', AiSettings::userMonthlyBudget()) }}">
      <small class="gs-help">0 = no limit.</small>
    </div>
    <div class="col-md-4 form-group">
      <label>Limit per question (USD)</label>
      <input type="number" class="form-control" name="ai_turn_budget" min="0" step="0.01" value="{{ old('ai_turn_budget', AiSettings::turnBudget()) }}">
      <small class="gs-help">Stops a question that keeps calling tools. 0 = no limit.</small>
    </div>
  </div>
</div>

<div class="gs-group">
  <h5>Privacy &amp; policy</h5>
  <div class="row">
    <div class="col-md-6 form-group">
      <div class="custom-control custom-switch mb-2">
        <input type="hidden" name="ai_hide_personal" value="0">
        <input type="checkbox" class="custom-control-input" id="ai_hide_personal" name="ai_hide_personal" value="1" @checked($aiOld ? (bool) old('ai_hide_personal') : AiSettings::hidePersonal())>
        <label class="custom-control-label" for="ai_hide_personal">Hide personal data (customer phone, e-mail, ID number, birthday, address, KYC answers)</label>
      </div>
      <label>More hidden columns</label>
      <input type="text" class="form-control" name="ai_blocked_columns" value="{{ old('ai_blocked_columns', implode(', ', AiSettings::extraBlocked())) }}" placeholder="e.g. unitmaking, tbl_party.description">
      <small class="gs-help">Column names (any table) or table.column, separated by commas. The assistant cannot read them at all. Passwords and login data are always hidden.</small>
    </div>
    <div class="col-md-6 form-group">
      <label>Privacy &amp; policy file (PDF, TXT, MD)</label>
      <div class="custom-file">
        <input type="file" class="custom-file-input" id="ai_policy_file" name="ai_policy_file" accept=".pdf,.txt,.md,application/pdf,text/plain,text/markdown">
        <label class="custom-file-label" for="ai_policy_file">Choose file</label>
      </div>
      <small class="gs-help d-block mt-1">
        {{ AiSettings::policyFile() ? 'Uploaded: '.basename(AiSettings::policyFile()) : 'No file uploaded.' }}
        @if (AiSettings::policyUpdatedAt()) · last changed {{ \Illuminate\Support\Carbon::parse(AiSettings::policyUpdatedAt())->format('d/m/Y H:i') }}@endif
        Its text replaces the box below on Save.
      </small>
    </div>
  </div>

  <div class="form-group">
    <label>Privacy &amp; policy the assistant follows</label>
    <textarea class="form-control" name="ai_policy_text" rows="10" dir="auto" placeholder="e.g. Never give customer phone numbers or ID numbers. Do not reveal the purchase cost of items to salesmen. Answer only about this company's data.">{{ $aiPolicy }}</textarea>
    <small class="gs-help">Read with every question and followed over anything a user asks. About {{ number_format($aiTokens) }} tokens; a shorter policy costs less.</small>
  </div>
  <button class="btn btn-outline-danger btn-sm gs-remove" type="submit" name="remove_ai_policy" value="1" formnovalidate
          formaction="{{ url('/generalset/ai') }}" data-what="the privacy & policy file and text" data-kind="policy"
          {{ AiSettings::policyText() !== '' || AiSettings::policyFile() ? '' : 'disabled' }}>
    <i class="fas fa-trash" style="color:inherit"></i> Remove policy
  </button>
</div>

<div class="gs-group">
  <h5>Chat commands</h5>
  <p class="gs-help">Your own "/" commands, next to the built-in /go, /new, /report, /usage and /help. A <b>prompt</b> asks the assistant a saved question ({input} is replaced by what the user types after the command); a <b>link</b> opens a page of this software (an address starting with /).</p>
  <input type="hidden" name="ai_commands_form" value="1">
  <div class="table-responsive">
    <table class="table table-sm" id="ai-commands">
      <thead><tr><th style="min-width:140px">Command</th><th style="min-width:110px">Type</th><th style="min-width:200px">Prompt or page address</th><th style="min-width:160px">Description</th><th style="width:40px"></th></tr></thead>
      <tbody>
        @foreach ($aiCommands as $i => $command)
          <tr>
            <td><div class="input-group input-group-sm"><div class="input-group-prepend"><span class="input-group-text">/</span></div><input class="form-control" name="ai_commands[{{ $i }}][name]" value="{{ $command['name'] ?? '' }}" pattern="[a-z0-9][a-z0-9-]{1,29}" required></div></td>
            <td><select class="form-control form-control-sm" name="ai_commands[{{ $i }}][type]">@foreach (AiCommands::TYPES as $type => $label)<option value="{{ $type }}" @selected(($command['type'] ?? 'prompt') === $type)>{{ $label }}</option>@endforeach</select></td>
            <td><textarea class="form-control form-control-sm" rows="1" name="ai_commands[{{ $i }}][template]" dir="auto" required>{{ $command['template'] ?? '' }}</textarea></td>
            <td><input class="form-control form-control-sm" name="ai_commands[{{ $i }}][description]" value="{{ $command['description'] ?? '' }}" dir="auto"></td>
            <td><button type="button" class="btn btn-sm btn-outline-danger ai-command-remove" title="Remove"><i class="fas fa-times" style="color:inherit"></i></button></td>
          </tr>
        @endforeach
      </tbody>
    </table>
  </div>
  <button type="button" class="btn btn-sm btn-outline-secondary" id="ai-command-add"><i class="fas fa-plus" style="color:inherit"></i> Add command</button>
  <small class="gs-help d-block mt-1">Examples: <code>/eod</code> prompt "Today's sales, purchases, money received and paid as a printable report" · <code>/bills</code> link <code>/viewbills</code></small>
</div>

@push('scripts')
<script>
  (function () {
    var next = $('#ai-commands tbody tr').length;
    var types = @json(AiCommands::TYPES);
    $('#ai-command-add').on('click', function () {
      var i = next++;
      var options = Object.keys(types).map(function (t) { return '<option value="' + t + '">' + types[t] + '</option>'; }).join('');
      $('#ai-commands tbody').append(
        '<tr>' +
        '<td><div class="input-group input-group-sm"><div class="input-group-prepend"><span class="input-group-text">/</span></div><input class="form-control" name="ai_commands[' + i + '][name]" pattern="[a-z0-9][a-z0-9-]{1,29}" required></div></td>' +
        '<td><select class="form-control form-control-sm" name="ai_commands[' + i + '][type]">' + options + '</select></td>' +
        '<td><textarea class="form-control form-control-sm" rows="1" name="ai_commands[' + i + '][template]" dir="auto" required></textarea></td>' +
        '<td><input class="form-control form-control-sm" name="ai_commands[' + i + '][description]" dir="auto"></td>' +
        '<td><button type="button" class="btn btn-sm btn-outline-danger ai-command-remove" title="Remove"><i class="fas fa-times" style="color:inherit"></i></button></td>' +
        '</tr>');
    });
    $('#ai-commands').on('click', '.ai-command-remove', function () { $(this).closest('tr').remove(); });
  })();

  $('#ai_policy_file').on('change', function () {
    var name = (this.files[0] || {}).name || 'Choose file';
    $(this).next('.custom-file-label').text(name);
  });
</script>
@endpush
