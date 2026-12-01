@props(['currentUser'])
<header class="vt-topbar">
    <div class="vt-topbar__heading">
        <button class="vt-icon-button vt-menu-toggle" type="button" aria-label="Open navigation" aria-expanded="false" aria-controls="vt-sidebar">
            <i data-lucide="menu" aria-hidden="true"></i>
        </button>
        <div>
            <div class="vt-topbar__title">{{ $slot }}</div>
            <div class="vt-topbar__subtitle">{{ $currentUser->healthStation?->name ?? ($currentUser->barangay ? 'Barangay ' . $currentUser->barangay : 'City Health Office') }}</div>
        </div>
    </div>
    <div class="vt-topbar__actions">
        {{-- This view has no unread-count value; do not show a fabricated notification badge. --}}
        @if ($currentUser->isBhw())
            <a class="vt-icon-button" href="{{ route('sms.index') }}" aria-label="Notifications and SMS monitoring">
                <i data-lucide="bell" aria-hidden="true"></i>
            </a>
        @endif
        <button class="vt-icon-button" type="button" data-theme-toggle aria-label="Switch color theme" title="Switch color theme">
            <i data-lucide="moon" aria-hidden="true" data-theme-icon></i>
        </button>
        <details class="vt-user-menu">
            <summary aria-label="Open account menu">
                <span class="vt-avatar" aria-hidden="true">{{ \Illuminate\Support\Str::upper(\Illuminate\Support\Str::substr($currentUser->name, 0, 1)) }}</span>
                <span class="vt-user-menu__name">{{ $currentUser->name }}</span>
                <i data-lucide="chevron-down" aria-hidden="true"></i>
            </summary>
            <div class="vt-user-menu__panel">
                <strong>{{ $currentUser->name }}</strong>
                <span>{{ $currentUser->role }}</span>
                <a href="{{ route('settings.edit') }}"><i data-lucide="settings-2" aria-hidden="true"></i>Account settings</a>
                <form method="POST" action="{{ route('logout') }}">
                    @csrf
                    <button type="submit"><i data-lucide="log-out" aria-hidden="true"></i>Logout</button>
                </form>
            </div>
        </details>
    </div>
</header>
