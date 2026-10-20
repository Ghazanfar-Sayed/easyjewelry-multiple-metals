{{--
  Added after the port — the per-karat gold rates of the navbar (App\Services\MetalRates).

  The legacy header had three boxes labelled 18K / 21K / 24K that were remembered in localStorage
  and read by nothing; only "22K g/AED" (tbl_config.metal_rate) actually reached a document. These
  are the real thing: one shared rate per karat the items use, saved for everyone, and applied to
  the open entry page's lines as you type (see ejMetalRates in layouts/app.blade.php).

  A rate is the price of one GROSS gram at that karat, which is what "22K g/AED" always meant.
  Karat 22 is the same value as the navbar's own 22K box, so the two stay in step.

  $rateKarats / $metalRates come from the view composer (App\Providers\AppServiceProvider).
--}}
<li class="nav-item dropdown ej-rate-karat-menu">
  <a class="nav-link" data-toggle="dropdown" href="#" role="button" aria-haspopup="true" aria-expanded="false"
     title="Gold rate of each karat, in AED per gram — shared by everyone">
    <i class="fas fa-coins"></i>
    <span class="d-none d-lg-inline">Karat rates</span>
    <i class="fas fa-angle-down"></i>
  </a>

  <div class="dropdown-menu dropdown-menu-right ej-karat-dropdown p-0" style="min-width:16rem">
    <div class="dropdown-header d-flex justify-content-between align-items-center">
      <span>Karat rates</span>
      <small class="text-muted">AED / gram</small>
    </div>

    @forelse ($rateKarats as $karat)
      <div class="px-3 py-1">
        <div class="input-group input-group-sm">
          <div class="input-group-prepend" style="min-width:5.5rem">
            <span class="input-group-text w-100">{{ $karat }}</span>
          </div>
          <input type="text"
                 class="form-control autonumericexchangeratemetal_rate ej-karat-rate text-right"
                 data-karat="{{ $karat }}"
                 aria-label="{{ $karat }} rate in AED per gram"
                 autocomplete="off"
                 value="{{ $metalRates[$karat] ?? 0 }}">
        </div>
      </div>
    @empty
      <div class="px-3 py-2 text-muted"><small>No karats yet — add an item first.</small></div>
    @endforelse

    @if ($rateKarats)
      <div class="dropdown-divider mb-0"></div>
      <div class="px-3 py-2">
        <button type="button" class="btn btn-sm btn-outline-primary btn-block ej-karat-sync"
                title="Overwrite the rates above with today's Dubai retail rate published by the Dubai Jewellery Group">
          <i class="fas fa-sync-alt mr-1"></i><span class="ej-karat-sync-label">Sync Dubai rate</span>
        </button>
        <small class="d-block mt-1 text-muted ej-karat-sync-note">
          Fills the karats above from <b>dubaicityofgold.com</b>. Their feed is unsupported, so
          if it is unavailable nothing changes and you enter the rates yourself.
        </small>
      </div>
    @endif

    <div class="dropdown-divider mb-0"></div>
    <div class="px-3 py-2 text-muted">
      <small>
        Price of one <b>gross</b> gram at that karat. Saved for everyone and applied to the open
        entry form straight away. Set a karat to <b>0</b> to price its lines the old way
        (pure weight &times; the document rate).
      </small>
    </div>
  </div>
</li>
