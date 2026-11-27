@props([
    'title',
    'context' => null,
    'unreadNotificationsCount' => 0,
])

<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="theme-color" content="#123D32">
    <link rel="manifest" href="{{ asset('manifest.webmanifest') }}">
    <link rel="icon" href="{{ asset('icons/icon-192x192.png') }}" sizes="192x192" type="image/png">
    <title>{{ $title }} — Bank Sampah Sindangheula</title>
    @vite(['resources/css/app.css', 'resources/js/app.js'])
    @livewireStyles
</head>
<body class="min-h-dvh overflow-x-clip bg-warm-canvas text-body text-text-primary antialiased">
    <a href="#konten-utama" class="fixed left-4 top-4 z-toast -translate-y-24 rounded-md bg-deep-green px-4 py-3 font-semibold text-white transition-transform duration-180 focus:translate-y-0">
        Lewati ke konten utama
    </a>

    <x-public.offline-status />

    @php
        $citizenRoute = request()->route()?->getName() ?? '';
        $citizenHistoryRoutes = [
            'citizen.deposit-history',
            'citizen.withdrawal-history',
            'citizen.grocery-history',
            'citizen.payout.history',
        ];
        $citizenActiveNav = match(true) {
            $citizenRoute === 'citizen.dashboard' => 'Beranda',
            str_contains($citizenRoute, 'customer-card') => 'Kartu Nasabah',
            $citizenRoute === 'citizen.services' => 'Layanan',
            str_starts_with($citizenRoute, 'citizen.payout.') && $citizenRoute !== 'citizen.payout.history' => 'Layanan',
            str_contains($citizenRoute, 'deposit-receipt') || in_array($citizenRoute, $citizenHistoryRoutes, true) => 'Riwayat',
            str_contains($citizenRoute, 'pickup') || str_contains($citizenRoute, 'grocery') || str_contains($citizenRoute, 'withdrawal') || str_contains($citizenRoute, 'estimate') => 'Layanan',
            default => 'Akun',
        };

        // Navigation component requires relative internal paths (/path)
        $navPath = static fn (string $routeName, ...$params): string =>
            parse_url(route($routeName, ...$params), PHP_URL_PATH)
            . (parse_url(route($routeName, ...$params), PHP_URL_QUERY) ? '?' . parse_url(route($routeName, ...$params), PHP_URL_QUERY) : '');

        $isNotificationsRoute = $citizenRoute === 'notifications.index';
        $notificationsHref = $navPath('notifications.index');
        $unreadCount = max(0, (int) $unreadNotificationsCount);
        $unreadBadgeLabel = $unreadCount > 99 ? '99+' : (string) $unreadCount;
        $notificationsAriaLabel = $unreadCount > 0
            ? "Notifikasi, {$unreadCount} belum dibaca"
            : 'Notifikasi';
    @endphp

    {{-- App Header --}}
    <header class="sticky top-0 z-sticky border-b border-border bg-surface shadow-xs">
        <div class="mx-auto flex min-h-16 max-w-citizen items-center gap-3 px-4 sm:px-5">
            <div class="min-w-0 flex-1">
                <p data-shell-title class="truncate text-title font-bold text-deep-green">{{ $title }}</p>
                @if ($context)
                    <p class="truncate text-caption text-text-secondary">{{ $context }}</p>
                @endif
            </div>
            <div class="flex min-h-touch shrink-0 items-center gap-2">
                @isset($headerActions){{ $headerActions }}@endisset
                {{-- Notification center --}}
                <a href="{{ $notificationsHref }}"
                    data-citizen-notification-bell
                    x-data="{ unreadCount: {{ $unreadCount }} }"
                    x-on:notifications-unread-updated.window="unreadCount = Math.max(0, Number($event.detail.count ?? 0))"
                    @if ($isNotificationsRoute) aria-current="page" @endif
                    aria-label="{{ $notificationsAriaLabel }}"
                    x-bind:aria-label="unreadCount > 0 ? `Notifikasi, ${unreadCount} belum dibaca` : 'Notifikasi'"
                    @class([
                        'relative inline-flex min-h-touch min-w-touch items-center justify-center rounded-xl transition duration-180 active:translate-y-px motion-reduce:transform-none',
                        'bg-success-bg text-forest-700 ring-1 ring-inset ring-forest-600' => $isNotificationsRoute,
                        'text-text-secondary hover:bg-success-bg hover:text-forest-700' => ! $isNotificationsRoute,
                    ])>
                    <svg data-lucide="bell" viewBox="0 0 24 24" class="size-5" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                        <path d="M6 8a6 6 0 0 1 12 0c0 7 3 9 3 9H3s3-2 3-9M10.3 21a1.94 1.94 0 0 0 3.4 0"/>
                    </svg>
                    <span data-notification-count
                        x-show="unreadCount > 0"
                        x-text="unreadCount > 99 ? '99+' : unreadCount"
                        @if ($unreadCount === 0) x-cloak style="display: none;" @endif
                        aria-hidden="true"
                        class="amount-tabular pointer-events-none absolute right-1 top-1 inline-flex min-h-5 min-w-5 items-center justify-center rounded-full bg-forest-600 px-1 text-caption font-bold leading-none text-white ring-2 ring-surface">{{ $unreadCount > 0 ? $unreadBadgeLabel : '' }}</span>
                </a>
                {{-- Logout confirmation --}}
                <form id="citizen-logout-form" method="POST" action="{{ route('logout') }}" x-data>
                    @csrf
                    <button type="button"
                        aria-label="Keluar dari akun"
                        x-on:click.prevent="$dispatch('open-dialog', { id: 'citizen-logout-confirmation', invoker: $el })"
                        class="inline-flex min-h-touch min-w-touch items-center justify-center rounded-xl text-text-secondary transition hover:bg-danger-bg hover:text-terracotta">
                        <svg viewBox="0 0 24 24" class="size-5" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                            <path d="m16 17 5-5-5-5M21 12H9M9 21H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h4"/>
                        </svg>
                    </button>
                </form>
            </div>
        </div>
    </header>

    <x-ui.dialog id="citizen-logout-confirmation" name="citizen-logout" title="Keluar dari akun" description="Sesi Anda akan diakhiri pada perangkat ini.">
        <p>Anda yakin ingin keluar?</p>
        <x-slot:actions>
            <button type="button" x-on:click="closeModal()" class="inline-flex min-h-touch items-center justify-center rounded-md border border-border bg-surface px-5 text-label text-deep-green transition hover:bg-warm-canvas">Batal</button>
            <button type="submit" form="citizen-logout-form" class="inline-flex min-h-touch items-center justify-center rounded-md bg-terracotta px-5 text-label text-white transition hover:opacity-90">Keluar</button>
        </x-slot:actions>
    </x-ui.dialog>

    {{-- Main Content --}}
    <main id="konten-utama" tabindex="-1"
        class="mx-auto grid min-h-[calc(100dvh-4rem)] w-full max-w-citizen grid-cols-1 content-start gap-6 px-4 pb-[calc(5.75rem+env(safe-area-inset-bottom))] pt-6 sm:px-5 md:pb-24 md:pt-8">
        @isset($balance)<section class="min-w-0" data-slot-balance>{{ $balance }}</section>@endisset
        @isset($quickActions)<section class="min-w-0" data-slot-quick-actions>{{ $quickActions }}</section>@endisset
        @isset($activeRequests)<section class="min-w-0" data-slot-active-requests>{{ $activeRequests }}</section>@endisset
        @isset($recentHistory)<section class="min-w-0" data-slot-recent-history>{{ $recentHistory }}</section>@endisset
        @isset($contextualInformation)<section class="min-w-0" data-slot-contextual-information>{{ $contextualInformation }}</section>@endisset
        {{ $slot }}
    </main>

    {{-- Bottom Navigation --}}
    <x-citizen.navigation
        :destinations="[
            'Beranda'        => $navPath('citizen.dashboard'),
            'Kartu Nasabah' => $navPath('citizen.customer-card'),
            'Layanan'        => $navPath('citizen.services'),
            'Riwayat'        => $navPath('citizen.deposit-history'),
            'Akun'           => $navPath('profile.password'),
        ]"
        :active="$citizenActiveNav"
    />

    @livewireScripts
</body>
</html>
