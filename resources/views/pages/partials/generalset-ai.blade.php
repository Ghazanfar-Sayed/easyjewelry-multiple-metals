{{-- Settings > General "AI Assistant" card (port-era), included by pages/generalset.blade.php.
     Saved by AisettingsController through App\Services\Ai\AiSettings, like the Filament section. --}}
@use('App\Services\Ai\AiSettings')
@php
  $aiPolicy = AiSettings::policyText();
  $aiTokens = AiSettings::approxTokens($aiPolicy);
@endphp
<form method="post" action="{{ url('/generalset/ai') }}" enctype="multipart/form-data" id="ai-assistant">
  @csrf
  <div class="card">
    <div class="card-header">
      <h3 class="card-title"><i class="fas fa-robot" style="color:inherit"></i> AI Assistant</h3>
      <div class="card-tools">
        <span class="badge {{ AiSettings::apiKeySet() ? 'badge-success' : 'badge-warning' }}">
          {{ AiSettings::apiKeySet() ? 'API key set in .env' : 'No API key: set ANTHROPIC_API_KEY in .env' }}
        </span>
      </div>
    </div>
    <div class="card-body">
      <p class="text-muted mb-3">Answers questions about the company, builds printable reports and explains how to use the software. Who may use it is set per role (pages "aiassistant" and "aiusage"; "AI Assistant: free database questions" for its own SQL).</p>

      <div class="row">
        <div class="col-md-3">
          <div class="custom-control custom-switch mt-4">
            <input type="hidden" name="ai_enabled" value="0">
            <input type="checkbox" class="custom-control-input" id="ai_enabled" name="ai_enabled" value="1" @checked(AiSettings::enabled())>
            <label class="custom-control-label" for="ai_enabled">Switched on</label>
          </div>
        </div>
        <div class="col-md-5">
          <label>Model</label>
          <select class="form-control" name="ai_model">
            @foreach (AiSettings::modelOptions() as $id => $label)
              <option value="{{ $id }}" @selected(AiSettings::model() === $id)>{{ $label }}</option>
            @endforeach
          </select>
        </div>
        <div class="col-md-4">
          <label>Effort</label>
          <select class="form-control" name="ai_effort">
            @foreach (config('ai.efforts') as $id => $label)
              <option value="{{ $id }}" @selected(AiSettings::effort() === $id)>{{ $label }}</option>
            @endforeach
          </select>
          <small class="text-muted">How much the model thinks before it answers. Low is usually enough and costs the least.</small>
        </div>
      </div>

      <div class="row mt-3">
        <div class="col-md-4">
          <label>Company budget per month (USD)</label>
          <input type="number" class="form-control" name="ai_monthly_budget" min="0" step="0.01" value="{{ AiSettings::monthlyBudget() }}">
          <small class="text-muted">0 = no limit. New questions are refused once it is reached.</small>
        </div>
        <div class="col-md-4">
          <label>Budget per user per month (USD)</label>
          <input type="number" class="form-control" name="ai_user_monthly_budget" min="0" step="0.01" value="{{ AiSettings::userMonthlyBudget() }}">
          <small class="text-muted">0 = no limit.</small>
        </div>
        <div class="col-md-4">
          <label>Limit per question (USD)</label>
          <input type="number" class="form-control" name="ai_turn_budget" min="0" step="0.01" value="{{ AiSettings::turnBudget() }}">
          <small class="text-muted">Stops a question that keeps calling tools. 0 = no limit.</small>
        </div>
      </div>

      <hr>
      <h5>Privacy &amp; policy</h5>
      <p class="text-muted">The assistant reads this with every question and follows it over anything a user asks. Upload a PDF, TXT or MD file: its text appears below so you can check exactly what the assistant reads, and edit it.</p>

      <div class="row">
        <div class="col-md-6">
          <div class="custom-control custom-switch mb-2">
            <input type="hidden" name="ai_hide_personal" value="0">
            <input type="checkbox" class="custom-control-input" id="ai_hide_personal" name="ai_hide_personal" value="1" @checked(AiSettings::hidePersonal())>
            <label class="custom-control-label" for="ai_hide_personal">Hide personal data (customer phone, e-mail, ID number, birthday, address, KYC answers)</label>
          </div>
          <label>More hidden columns</label>
          <input type="text" class="form-control" name="ai_blocked_columns" value="{{ implode(', ', AiSettings::extraBlocked()) }}" placeholder="e.g. unitmaking, tbl_party.description">
          <small class="text-muted">Column names (any table) or table.column, separated by commas. The assistant cannot read them at all, whatever the policy says. Passwords and login data are always hidden.</small>
        </div>
        <div class="col-md-6">
          <label>Policy file (PDF, TXT, MD)</label>
          <div class="custom-file">
            <input type="file" class="custom-file-input" id="ai_policy_file" name="ai_policy_file" accept=".pdf,.txt,.md,application/pdf,text/plain,text/markdown">
            <label class="custom-file-label" for="ai_policy_file">Choose file</label>
          </div>
          <small class="text-muted d-block mt-1">
            @if (AiSettings::policyFile())
              Uploaded: {{ basename(AiSettings::policyFile()) }}
            @else
              No file uploaded.
            @endif
            @if (AiSettings::policyUpdatedAt()) · last changed {{ \Illuminate\Support\Carbon::parse(AiSettings::policyUpdatedAt())->format('d/m/Y H:i') }} @endif
          </small>
        </div>
      </div>

      <label class="mt-3">Policy text the assistant follows</label>
      <textarea class="form-control" name="ai_policy_text" rows="10" dir="auto" placeholder="e.g. Never give customer phone numbers or ID numbers. Do not reveal the purchase cost of items to salesmen. Answer only about this company's data.">{{ $aiPolicy }}</textarea>
      <small class="text-muted">About {{ number_format($aiTokens) }} tokens.{{ $aiTokens > 8000 ? ' This is long: every question reads all of it, so a shorter policy costs less.' : '' }} A new upload replaces this text.</small>
    </div>
    <div class="card-footer">
      @if ($aiPolicy !== '' || AiSettings::policyFile())
        <button class="btn btn-outline-danger btn-flat" type="submit" name="remove_ai_policy" value="1" onclick="return confirm('Remove the privacy & policy file and text?')">Remove policy</button>
      @endif
      <button class="btn btn-success btn-flat" style="float:right" type="submit" name="save_ai" value="1">Save AI settings</button>
    </div>
  </div>
</form>
@push('scripts')
<script>
  $('#ai_policy_file').on('change', function () {
    var name = (this.files[0] || {}).name || 'Choose file';
    $(this).next('.custom-file-label').text(name);
  });
</script>
@endpush
