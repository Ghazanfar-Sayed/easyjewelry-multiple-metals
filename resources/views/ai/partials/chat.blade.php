{{-- AI Assistant chat (port-era), shared by the classic /aiassistant page and the Filament AI Assistant
     page. Plain JavaScript (public/assets/js/ai-chat.js) — no jQuery, so it runs in both shells.
     Endpoints: App\Http\Controllers\Ai\AiChatController. --}}
@php($aiCanUsage = \App\Support\LegacyAccess::allows('aiusage'))
@php($compact = $compact ?? false)
<link rel="stylesheet" href="{{ asset('assets/css/ai-chat.css') }}?v={{ @filemtime(public_path('assets/css/ai-chat.css')) }}">
<div class="ejai{{ $compact ? ' compact' : '' }}" id="ejai"
     data-lazy="{{ $compact ? '1' : '0' }}"
     data-ui="{{ request()->is('admin', 'admin/*') ? 'filament' : 'classic' }}"
     data-base="{{ url('/') }}"
     data-csrf="{{ csrf_token() }}"
     data-ready="{{ $aiReady ? '1' : '0' }}"
     data-usage-url="{{ $aiCanUsage ? $usageUrl : '' }}">
  <aside class="ejai-side" aria-label="Conversations">
    <button type="button" class="ejai-new" data-action="new"><span aria-hidden="true">＋</span> New chat</button>
    <ul class="ejai-list" role="list"></ul>
  </aside>

  <section class="ejai-main">
    <header class="ejai-head">
      <button type="button" class="ejai-toggle" data-action="toggle" aria-label="Show conversations">☰</button>
      <h2 class="ejai-title">{{ $compact ? 'New chat' : 'AI Assistant' }}</h2>
      <div class="ejai-budget" title="AI spending this month"></div>
    </header>

    @unless ($aiReady)
      <div class="ejai-notice">
        {{ $aiEnabled ? 'The AI Assistant has no API key yet: set ANTHROPIC_API_KEY in .env.' : 'The AI Assistant is switched off. An admin can switch it on in Settings > General > AI Assistant.' }}
      </div>
    @endunless

    <div class="ejai-log" aria-live="polite">
      <div class="ejai-empty">
        <p class="ejai-empty-title">Ask about your business, get a report, or ask how to do something.</p>
        <div class="ejai-chips">
          <button type="button" data-ask="How is the company doing this month compared with last month?">How are we doing this month?</button>
          <button type="button" data-ask="Give me a printable report of the top 20 customers by sales this year.">Top 20 customers this year (report)</button>
          <button type="button" data-ask="Which customers owe us the most money right now?">Who owes us the most?</button>
          <button type="button" data-ask="What is in stock, by karat, and how much has been in stock for over 180 days?">Stock by karat and aging</button>
          <button type="button" data-ask="How do I add a new customer and make a sales invoice for them?">How do I make a sales invoice?</button>
          <button type="button" data-ask="How is the profit on the Profit & Loss Statement calculated?">How is profit calculated?</button>
        </div>
      </div>
    </div>

    <form class="ejai-input" autocomplete="off">
      <textarea name="message" rows="1" maxlength="4000" placeholder="{{ $compact ? 'Ask, or type / for commands…' : 'Ask the assistant, or type / for commands (/go create invoice, /help)…' }}" @disabled(! $aiReady)></textarea>
      <button type="submit" class="ejai-send" @disabled(! $aiReady)>Send</button>
    </form>
    <div class="ejai-foot">
      <span class="ejai-foot-cost"></span>
      @if ($aiCanUsage)<a href="{{ $usageUrl }}">Usage &amp; cost</a>@endif
    </div>
  </section>
</div>
<script src="https://cdn.jsdelivr.net/npm/marked@12.0.2/marked.min.js" defer></script>
<script src="https://cdn.jsdelivr.net/npm/dompurify@3.1.6/dist/purify.min.js" defer></script>
<script src="{{ asset('assets/js/ai-chat.js') }}?v={{ @filemtime(public_path('assets/js/ai-chat.js')) }}" defer></script>
