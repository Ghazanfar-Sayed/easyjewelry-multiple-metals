{{--
  User card at the foot of the Filament sidebar (PanelsRenderHook::SIDEBAR_FOOTER), Quickbook style:
  the profile picture (the same one the topbar user menu shows, User::getFilamentAvatarUrl()), the
  name, the role and a sign-out button. The topbar user menu stays as it is; in the icon rail only
  the picture shows, as a link to the profile page. Styles: public/css/ej-filament-layout.css (.ej-sb-user).
--}}
@php
    $user = filament()->auth()->user();
@endphp

@if ($user)
    @php
        $userName = filament()->getUserName($user);
        $roleName = (string) ($user->role()->value('name') ?? '');
        $profileUrl = filament()->hasProfile() ? filament()->getProfileUrl() : null;
    @endphp

    <div class="ej-sb-user-ctn">
        <div class="ej-sb-user">
            <a
                @if ($profileUrl) href="{{ $profileUrl }}" @endif
                class="ej-sb-user-avatar-link"
                aria-label="{{ $userName }} – profile"
                x-data="{}"
                x-tooltip="$store.sidebar.isOpen ? false : { content: @js($userName), placement: document.dir === 'rtl' ? 'left' : 'right', theme: $store.theme }"
            >
                <img
                    src="{{ filament()->getUserAvatarUrl($user) }}"
                    alt=""
                    width="32"
                    height="32"
                    class="ej-sb-user-avatar"
                    loading="lazy"
                />
            </a>

            <div class="ej-sb-user-text" x-show="$store.sidebar.isOpen">
                <p class="ej-sb-user-name">{{ $userName }}</p>

                @if ($roleName !== '')
                    <p class="ej-sb-user-role">{{ $roleName }}</p>
                @endif
            </div>

            <form
                method="post"
                action="{{ filament()->getLogoutUrl() }}"
                class="ej-sb-user-logout-form"
                x-show="$store.sidebar.isOpen"
            >
                @csrf

                <button type="submit" class="ej-sb-user-logout" aria-label="Sign out" title="Sign out">
                    <svg viewBox="0 0 20 20" fill="currentColor" aria-hidden="true">
                        <path fill-rule="evenodd" d="M3 4.25A2.25 2.25 0 0 1 5.25 2h5.5A2.25 2.25 0 0 1 13 4.25v2a.75.75 0 0 1-1.5 0v-2a.75.75 0 0 0-.75-.75h-5.5a.75.75 0 0 0-.75.75v11.5c0 .414.336.75.75.75h5.5a.75.75 0 0 0 .75-.75v-2a.75.75 0 0 1 1.5 0v2A2.25 2.25 0 0 1 10.75 18h-5.5A2.25 2.25 0 0 1 3 15.75V4.25Z" clip-rule="evenodd" />
                        <path fill-rule="evenodd" d="M19 10a.75.75 0 0 0-.75-.75H8.704l1.048-.943a.75.75 0 1 0-1.004-1.114l-2.5 2.25a.75.75 0 0 0 0 1.114l2.5 2.25a.75.75 0 1 0 1.004-1.114l-1.048-.943h9.546A.75.75 0 0 0 19 10Z" clip-rule="evenodd" />
                    </svg>
                </button>
            </form>
        </div>
    </div>
@endif
