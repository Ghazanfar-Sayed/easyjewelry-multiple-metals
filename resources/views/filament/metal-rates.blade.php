{{--
  Added after the port — the rate bar of the Filament topbar, the same controls the classic
  navbar carries (resources/views/partials/metal-rates.blade.php):

    Spot $        tbl_config.actual_metal_rate, the gold spot price in USD per ounce
    22K g/AED     tbl_config.metal_rate, and the karat 22 rate — one price, kept in step
    Karat rates   one shared AED price per GROSS gram of every karat the items use

  Rendered into PanelsRenderHook::TOPBAR_START by App\Providers\Filament\AdminPanelProvider.
  Filament pages are Livewire, not jQuery, so this posts with fetch(); the endpoints are the
  same ones the classic navbar uses. Saving a rate here changes it for everyone, and the
  classic entry pages pick it up on their next load.
--}}
@php
    $rates = \App\Services\MetalRates::all();
    $primaryKarat = \App\Services\MetalRates::PRIMARY_KARAT;
    $accuracy = (int) cfg('exchange_rate_accuracy');
@endphp

<div
    class="ej-rates"
    x-data="ejMetalRates({{ Illuminate\Support\Js::from($rates) }}, @js($primaryKarat), @js(csrf_token()), @js(url('/ajax')))"
>
    <label class="ej-rates__field" title="Gold spot rate (USD per ounce)">
        <span class="ej-rates__tag">Spot&nbsp;$</span>
        <input type="text" inputmode="decimal" aria-label="Gold spot rate in USD per ounce"
               value="{{ number_format(fetchactualgoldrate(), $accuracy, '.', '') }}"
               x-on:change="saveSpot($event.target.value)">
    </label>

    <label class="ej-rates__field" title="22K rate (AED per gram)">
        <span class="ej-rates__tag">22K&nbsp;g/AED</span>
        <input type="text" inputmode="decimal" aria-label="22K rate in AED per gram"
               x-model="rates[primary]"
               x-on:change="save(primary, $event.target.value)">
    </label>

    <div class="ej-rates__menu" x-on:keydown.escape="open = false">
        <button type="button" class="ej-rates__button" x-on:click="open = !open"
                :aria-expanded="open ? 'true' : 'false'"
                title="Gold rate of each karat, in AED per gram — shared by everyone">
            <span>Karat rates</span>
            <span aria-hidden="true">&#9662;</span>
        </button>

        <div class="ej-rates__panel" x-show="open" x-cloak x-on:click.outside="open = false">
            <div class="ej-rates__panel-head">
                <span>Karat rates</span><small>AED / gram</small>
            </div>

            @forelse ($rates as $karat => $rate)
                <label class="ej-rates__row">
                    <span class="ej-rates__tag">{{ $karat }}</span>
                    <input type="text" inputmode="decimal" aria-label="{{ $karat }} rate in AED per gram"
                           x-model="rates[@js((string) $karat)]"
                           x-on:change="save(@js((string) $karat), $event.target.value)">
                </label>
            @empty
                <p class="ej-rates__note">No karats yet — add an item first.</p>
            @endforelse

            <p class="ej-rates__note">
                Price of one <b>gross</b> gram at that karat, shared by everyone.
                Set a karat to <b>0</b> to price its lines the old way (pure weight &times; the document rate).
            </p>
        </div>
    </div>
</div>

<script>
    window.ejMetalRates = function (rates, primary, token, ajaxBase) {
        return {
            rates: rates,
            primary: primary,
            open: false,

            post: function (url, body) {
                return fetch(url, {
                    method: 'POST',
                    headers: {
                        'Content-Type': 'application/x-www-form-urlencoded; charset=UTF-8',
                        'X-CSRF-TOKEN': token,
                        'X-Requested-With': 'XMLHttpRequest',
                    },
                    body: new URLSearchParams(body).toString(),
                    credentials: 'same-origin',
                });
            },

            save: function (karat, value) {
                var rate = parseFloat(String(value).replace(/,/g, ''));
                rate = isFinite(rate) ? rate : 0;

                this.rates[karat] = rate;

                // the 22K box and the karat 22 rate are one price
                this.post(ajaxBase + '/ajaxupdatekaratrate', { karat: karat, qval: rate });
            },

            saveSpot: function (value) {
                var rate = parseFloat(String(value).replace(/,/g, ''));

                this.post(ajaxBase + '/ajaxupdateactualmetalrate', { qval: isFinite(rate) ? rate : 0 });
            },
        };
    };
</script>
