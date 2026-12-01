{{--
  Added after the port — the rate bar of the Filament topbar, the same controls the classic
  navbar carries (resources/views/partials/metal-rates.blade.php):

    Spot $        tbl_config.actual_metal_rate, the gold spot price in USD per ounce
    22K g/AED     tbl_config.metal_rate, and the karat 22 rate — one price, kept in step
    Karat rates   one shared AED price per GROSS gram of every karat the items use

  Rendered into PanelsRenderHook::TOPBAR_START by App\Providers\Filament\AdminPanelProvider.
  Filament pages are Livewire, not jQuery, so this posts with fetch() to /admin/ajax/* — the panel
  twins of the classic navbar's /ajax/* (same SharedAjaxController code). Saving a rate here changes it for everyone, and the
  classic entry pages pick it up on their next load.
--}}
@php
    $rates = \App\Services\MetalRates::all();
    $primaryKarat = \App\Services\MetalRates::PRIMARY_KARAT;
    $accuracy = (int) cfg('exchange_rate_accuracy');

    // An invoice is written at today's rate, so the invoice pages sync on load instead of relying
    // on someone pressing the button — the same thing layouts/app.blade.php does for the classic
    // entry pages. Create only: editing a saved invoice keeps the rate it was written with.
    $autoSync = in_array(request()->route()?->getName(), [
        'filament.admin.resources.invoices.create',
        'filament.admin.resources.invoices.create-wholesale',
    ], true);
@endphp

<div
    class="ej-rates"
    x-data="ejMetalRates({{ Illuminate\Support\Js::from($rates) }}, @js($primaryKarat), @js(csrf_token()), @js(url('/admin/ajax')))"
    @if ($autoSync && $rates) x-init="syncRates({ auto: true })" @endif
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

            @if ($rates)
                <button type="button" class="ej-rates__sync" x-on:click="syncRates()" :disabled="syncing"
                        title="Overwrite the rates above with today's Dubai retail rate published by the Dubai Jewellery Group">
                    <span x-text="syncing ? 'Syncing…' : 'Sync Dubai rate'">Sync Dubai rate</span>
                </button>

                <p class="ej-rates__note">
                    Fills the karats above from <b>dubaicityofgold.com</b>. Their feed is unsupported, so
                    if it is unavailable nothing changes and you enter the rates yourself.
                </p>
            @endif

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
            syncing: false,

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

            notify: function (title, body, status, sticky) {
                if (! window.FilamentNotification) {
                    window.alert(title + '\n\n' + body.replace(/<br>/g, '\n'));

                    return;
                }

                var notification = new window.FilamentNotification().title(title).body(body);

                notification[status]();

                // a feed the user has to act on stays until they dismiss it; the rest time out
                if (sticky) { notification.persistent(); } else { notification.duration(8000); }

                notification.send();
            },

            /**
             * "Sync Dubai rate": fills every karat from the retail rate the Dubai Jewellery Group
             * publishes (App\Services\GoldRateFeed). They support nothing about that feed, so an
             * unavailable one is a normal answer — the endpoint writes no rate and answers
             * ok: false, and the user is told to enter the rates by hand.
             */
            syncRates: function (options) {
                if (this.syncing) {
                    return;
                }

                var auto = !!(options && options.auto);
                var self = this;
                var unavailable = function (message) {
                    self.notify(
                        'Rate feed unavailable',
                        message || 'The Dubai City of Gold rate feed is not available right now, so no rate was changed. Please enter the karat rates manually.',
                        'warning',
                        true   // the user has to act on this one
                    );
                };
                var escape = function (text) {
                    return String(text).replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;');
                };

                this.syncing = true;

                this.post(ajaxBase + '/ajaxsynckaratrates', auto ? { auto: 1 } : {})
                    .then(function (response) { return response.json(); })
                    .then(function (res) {
                        if (! res || ! res.ok) {
                            unavailable(res && res.message);

                            return;
                        }

                        // x-model keeps the karat boxes and the 22K box in step with this
                        Object.keys(res.rates || {}).forEach(function (karat) {
                            self.rates[karat] = Number(res.rates[karat]);
                        });

                        var changed = res.changed || [];
                        var skipped = res.skipped || [];

                        var lines = changed.map(function (row) {
                            return escape(row.karat) + ': ' + Number(row.from).toFixed(2) + ' &rarr; ' + Number(row.to).toFixed(2);
                        });

                        if (! changed.length) {
                            lines.push('Every karat they quote already matched today&rsquo;s rate.');
                        }

                        if (res.updated) {
                            lines.push(escape(res.source + ' — ' + res.updated + '.'));
                        }

                        if (skipped.length) {
                            lines.push('They publish no rate for ' + escape(skipped.join(', ')) + ' — enter ' +
                                       (skipped.length === 1 ? 'it' : 'those') + ' manually.');
                        }

                        self.notify(
                            changed.length ? 'Karat rates synced' : 'Karat rates already current',
                            lines.join('<br>'),
                            skipped.length ? 'warning' : 'success',
                            skipped.length > 0
                        );
                    })
                    .catch(function () { unavailable(); })
                    .finally(function () { self.syncing = false; });
            },
        };
    };
</script>
