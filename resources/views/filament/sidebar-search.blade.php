{{--
  Menu search at the top of the Filament sidebar (PanelsRenderHook::SIDEBAR_NAV_START).

  Filters the sidebar's own links as you type — a page is matched by its label, its group and its
  center, so "sales return" finds every link of Sales Return Credit Notes and "vat center" every VAT page. Enter opens the first
  match, the down arrow moves into the results, Escape clears, "/" anywhere jumps here.
  The filtering lives in public/assets/js/ej-sidebar-sections.js ($store.ejNavSections).
  It looks through the links only; the topbar search still finds records.
--}}
<div class="ej-nav-search" x-data>
    <div class="ej-nav-search-row" x-show="$store.sidebar.isOpen">
        <div class="ej-nav-search-field">
            <svg class="ej-nav-search-icon" viewBox="0 0 20 20" fill="currentColor" aria-hidden="true">
                <path fill-rule="evenodd" d="M9 3.5a5.5 5.5 0 1 0 0 11 5.5 5.5 0 0 0 0-11ZM2 9a7 7 0 1 1 12.452 4.391l3.328 3.329a.75.75 0 1 1-1.06 1.06l-3.329-3.328A7 7 0 0 1 2 9Z" clip-rule="evenodd" />
            </svg>

            <input
                type="search"
                id="ej-nav-search-input"
                class="ej-nav-search-input"
                placeholder="Search menu"
                aria-label="Search the menu"
                aria-controls="fi-main-sidebar"
                autocomplete="off"
                spellcheck="false"
                x-model="$store.ejNavSections.query"
                x-on:keydown.enter.prevent="$store.ejNavSections.openFirst()"
                x-on:keydown.down.prevent="$store.ejNavSections.focusFirst()"
                x-on:keydown.escape="$store.ejNavSections.query ? $store.ejNavSections.query = '' : $el.blur()"
            />

            <kbd class="ej-nav-search-kbd" x-show="! $store.ejNavSections.query" aria-hidden="true">/</kbd>
        </div>

        {{-- Collapse all: folds every center and every group, through Filament's own sidebar store
             ($store.sidebar.collapseGroup), so it is remembered the usual way (ej-sidebar-sections.js). --}}
        <button
            type="button"
            id="ej-nav-collapse-all"
            class="ej-nav-collapse-all"
            x-on:click="$store.ejNavSections.collapseAll()"
            aria-label="Collapse all menu groups"
            aria-controls="fi-main-sidebar"
            x-tooltip="{ content: 'Collapse all', placement: 'bottom', theme: $store.theme }"
        >
            <svg viewBox="0 0 20 20" fill="currentColor" aria-hidden="true">
                <path fill-rule="evenodd" d="M9.47 4.72a.75.75 0 0 1 1.06 0l3.75 3.75a.75.75 0 0 1-1.06 1.06L10 6.31 6.78 9.53a.75.75 0 0 1-1.06-1.06l3.75-3.75Zm-3.75 9.75 3.75-3.75a.75.75 0 0 1 1.06 0l3.75 3.75a.75.75 0 1 1-1.06 1.06L10 12.31l-3.22 3.22a.75.75 0 0 1-1.06-1.06Z" clip-rule="evenodd" />
            </svg>
        </button>
    </div>

    {{-- The icon rail has no room for a field: the button expands the sidebar and focuses it. --}}
    <button
        type="button"
        class="ej-nav-search-rail-btn"
        x-show="! $store.sidebar.isOpen"
        x-on:click="$store.ejNavSections.focusSearch()"
        aria-label="Search the menu"
        x-tooltip="{ content: 'Search menu', placement: document.dir === 'rtl' ? 'left' : 'right', theme: $store.theme }"
    >
        <svg viewBox="0 0 20 20" fill="currentColor" aria-hidden="true">
            <path fill-rule="evenodd" d="M9 3.5a5.5 5.5 0 1 0 0 11 5.5 5.5 0 0 0 0-11ZM2 9a7 7 0 1 1 12.452 4.391l3.328 3.329a.75.75 0 1 1-1.06 1.06l-3.329-3.328A7 7 0 0 1 2 9Z" clip-rule="evenodd" />
        </svg>
    </button>

    {{-- The icon of each center (AdminPanelProvider::CENTERS), cloned into its heading by ej-sidebar-sections.js. --}}
    <template id="ej-center-icons">
        @foreach (\App\Providers\Filament\AdminPanelProvider::CENTERS as $centerKey => $center)
            <span class="ej-nav-section-icon" data-ej-center-icon="{{ $centerKey }}" aria-hidden="true">{{ \Filament\Support\generate_icon_html($center['icon']) }}</span>
        @endforeach
    </template>

    <p
        class="ej-nav-search-empty"
        role="status"
        x-show="$store.sidebar.isOpen && $store.ejNavSections.query.trim() !== '' && $store.ejNavSections.matches === 0"
    >
        No menu links match.
    </p>
</div>
