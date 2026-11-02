{{-- AI Assistant floating button (port-era) on every page of both UIs: classic layouts/app.blade.php and the
     panel's BODY_END render hook. Opens the shared chat in a pop-up; the chat loads nothing until the first
     open (data-lazy). Not shown on the AI Assistant pages themselves, nor to users without page.aiassistant,
     nor while the assistant is switched off. --}}
@php
  $aiLauncher = auth()->check()
      && \App\Services\Ai\AiSettings::enabled()
      && \App\Http\Controllers\Ai\AiChatController::allowed()
      && ! request()->routeIs('aiassistant', 'filament.admin.pages.ai-assistant');
@endphp
@if ($aiLauncher)
  @php
    $aiPanel = request()->is('admin', 'admin/*');
    $aiFullUrl = $aiPanel ? \App\Filament\Pages\AiAssistant::getUrl() : url('/aiassistant');
    $aiUsageUrl = $aiPanel ? \App\Filament\Pages\AiUsage::getUrl() : url('/aiusage');
    // classic UI: the user's bar colour (tbl_user.color, the navbar colour picker); the panel uses its own theme in CSS
    $aiTheme = '';
    if (! $aiPanel) {
        $hex = (string) (auth()->user()->color ?? '');
        $hex = preg_match('/^#[0-9a-f]{6}$/i', $hex) ? $hex : '#343a40';
        [$r, $g, $b] = array_map('hexdec', str_split(substr($hex, 1), 2));
        $ink = (0.299 * $r + 0.587 * $g + 0.114 * $b) > 160 ? '#111827' : '#ffffff';
        $aiTheme = "--ejai-fab: {$hex}; --ejai-fab-ink: {$ink};";
    }
  @endphp
  <div class="ejai-float" id="ejai-float" @if ($aiTheme !== '') style="{{ $aiTheme }}" @endif>
    <div class="ejai-pop" id="ejai-pop" role="dialog" aria-label="AI Assistant" hidden>
      <div class="ejai-pop-bar">
        <span class="ejai-pop-title">AI Assistant</span>
        <a href="{{ $aiFullUrl }}" class="ejai-pop-btn" title="Open the full page" aria-label="Open the full page">
          <svg viewBox="0 0 24 24" width="16" height="16" aria-hidden="true"><path fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" d="M14 4h6v6M10 20H4v-6M20 4l-7 7M4 20l7-7"/></svg>
        </a>
        <button type="button" class="ejai-pop-btn" data-ejai-close title="Close" aria-label="Close">
          <svg viewBox="0 0 24 24" width="16" height="16" aria-hidden="true"><path fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" d="M6 6l12 12M18 6L6 18"/></svg>
        </button>
      </div>
      @include('ai.partials.chat', [
          'aiReady' => \App\Services\Ai\AiSettings::ready(),
          'aiEnabled' => true,
          'usageUrl' => $aiUsageUrl,
          'compact' => true,
      ])
    </div>
    <button type="button" class="ejai-launcher" id="ejai-launcher" aria-label="Ask the AI Assistant" aria-expanded="false" aria-controls="ejai-pop" title="Ask the AI Assistant">
      <svg viewBox="0 0 24 24" width="26" height="26" aria-hidden="true">
        <path fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"
              d="M12 3.5a8.5 8.5 0 0 1 7.6 12.3L21 20.5l-4.9-1.3A8.5 8.5 0 1 1 12 3.5z"/>
      </svg>
    </button>
  </div>
  <script>
    (function () {
      var wrap = document.getElementById('ejai-float');
      if (!wrap || wrap.dataset.bound) { return; }
      wrap.dataset.bound = '1';
      var button = document.getElementById('ejai-launcher');
      var pop = document.getElementById('ejai-pop');

      function toggle(open) {
        pop.hidden = !open;
        button.setAttribute('aria-expanded', open ? 'true' : 'false');
        wrap.classList.toggle('open', open);
        if (open) {
          document.getElementById('ejai').dispatchEvent(new CustomEvent('ejai:open'));
          var input = pop.querySelector('textarea');
          if (input && !input.disabled) { setTimeout(function () { input.focus(); }, 50); }
        } else {
          button.focus();
        }
      }

      // classic UI: follow the navbar colour picker without a reload
      var picker = document.getElementById('color-picker');
      if (picker) {
        picker.addEventListener('change', function () {
          var hex = picker.value;
          if (!/^#[0-9a-f]{6}$/i.test(hex)) { return; }
          var r = parseInt(hex.substr(1, 2), 16), g = parseInt(hex.substr(3, 2), 16), b = parseInt(hex.substr(5, 2), 16);
          wrap.style.setProperty('--ejai-fab', hex);
          wrap.style.setProperty('--ejai-fab-ink', (0.299 * r + 0.587 * g + 0.114 * b) > 160 ? '#111827' : '#ffffff');
        });
      }

      button.addEventListener('click', function () { toggle(pop.hidden); });
      pop.querySelector('[data-ejai-close]').addEventListener('click', function () { toggle(false); });
      // "/go new customer" in the classic UI opens the sidebar's form: the pop-up makes way for it
      document.getElementById('ejai').addEventListener('ejai:close', function () { if (!pop.hidden) { toggle(false); } });
      document.addEventListener('keydown', function (e) {
        if (e.key === 'Escape' && !pop.hidden) { toggle(false); }
      });
    })();
  </script>
@endif
