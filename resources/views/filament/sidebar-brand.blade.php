{{--
  Brand at the top of the Filament sidebar (PanelsRenderHook::SIDEBAR_START), Quickbook style: the
  company's logo in a white rounded tile, the company name and the software's name under it. The
  icon rail shows only the tile. Same name and logo as the panel's brandName() / brandLogo(): the
  square "Logo" of General Settings, else the wide logo, else the company's initials.
  Styles: public/css/ej-filament-layout.css (.ej-sb-brand).
--}}
@php
    $siteConfig = app(\App\Services\SiteConfig::class);
    $brandName = (string) $siteConfig->get('company_name', 'Easy Jewelry');
    $brandLogo = null;

    foreach (['logopicid', 'widelogopicid'] as $logoKey) {
        $logoId = (string) $siteConfig->get($logoKey);

        if ($logoId !== '' && is_file(public_path('assets/logo/'.$logoId.'.png'))) {
            $brandLogo = asset('assets/logo/'.$logoId.'.png');

            break;
        }
    }

    $initials = mb_strtoupper(mb_substr(trim(preg_replace('/[^\pL\pN ]+/u', '', $brandName)) ?: 'EJ', 0, 2));
@endphp

<div class="ej-sb-brand-ctn">
    <a
        href="{{ filament()->getHomeUrl() ?? url('/admin') }}"
        class="ej-sb-brand"
        aria-label="{{ $brandName }} – home"
        x-data="{}"
        x-tooltip="$store.sidebar.isOpen ? false : { content: @js($brandName), placement: document.dir === 'rtl' ? 'left' : 'right', theme: $store.theme }"
    >
        <span class="ej-sb-brand-tile" aria-hidden="true">
            @if ($brandLogo)
                <img src="{{ $brandLogo }}" alt="" width="36" height="36" />
            @else
                <span class="ej-sb-brand-initials">{{ $initials }}</span>
            @endif
        </span>

        <span class="ej-sb-brand-text" x-show="$store.sidebar.isOpen">
            <span class="ej-sb-brand-name">{{ $brandName }}</span>
            <span class="ej-sb-brand-sub">{{ \App\Support\SoftwareIdentity::name() }}</span>
        </span>
    </a>
</div>
