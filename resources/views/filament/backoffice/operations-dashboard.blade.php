<x-filament-panels::page>
    <section class="backoffice-page-intro" aria-labelledby="technical-overview-title">
        <div class="flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
            <div>
        <p class="text-sm font-semibold text-forest-700">Administrasi sistem</p>
        <h2 id="technical-overview-title" class="mt-1 text-2xl font-bold text-deep-green">Kondisi aplikasi</h2>
        <p class="mt-2 max-w-2xl text-sm leading-6 text-text-secondary">Periksa kondisi aplikasi dan layanan yang terhubung.</p>
            </div>
            <img src="{{ asset('images/landing/mascot-10.png') }}" alt="Maskot badak memeriksa kesehatan dan keamanan sistem" class="h-24 w-24 self-end object-contain sm:h-28 sm:w-28 sm:self-auto">
        </div>
    </section>

    <x-backoffice.section-navigation label="Administrasi sistem">
        @if ($canManageMaintenance)
            <x-backoffice.section-link :href="\App\Filament\Pages\TechnicalHealthPage::getUrl()" :active="request()->routeIs('filament.backoffice.pages.technical-health-page')" icon="heroicon-o-heart">
                Kondisi sistem
            </x-backoffice.section-link>
        @endif
        @if ($canManageSettings)
            <x-backoffice.section-link :href="\App\Filament\Pages\TechnicalSettingsPage::getUrl()" :active="request()->routeIs('filament.backoffice.pages.technical-settings-page')" icon="heroicon-o-cog-6-tooth">
                Pengaturan
            </x-backoffice.section-link>
        @endif
        @if ($canManageMaintenance)
            <x-backoffice.section-link :href="\App\Filament\Pages\TechnicalMaintenancePage::getUrl()" :active="request()->routeIs('filament.backoffice.pages.technical-maintenance-page')" icon="heroicon-o-power">
                Pemeliharaan
            </x-backoffice.section-link>
        @endif
        @if ($canViewBackups || $canRunBackup || $canRestoreBackup)
            <x-backoffice.section-link :href="\App\Filament\Pages\TechnicalBackupsPage::getUrl()" :active="request()->routeIs('filament.backoffice.pages.technical-backups-page')" icon="heroicon-o-archive-box">
                Cadangan
            </x-backoffice.section-link>
        @endif
        @if ($canExecuteRetention)
            <x-backoffice.section-link :href="\App\Filament\Pages\TechnicalAuditRetentionPage::getUrl()" :active="request()->routeIs('filament.backoffice.pages.technical-audit-retention-page')" icon="heroicon-o-clock">
                Retensi audit
            </x-backoffice.section-link>
        @endif
        @if ($canExecuteMediaRetention)
            <x-backoffice.section-link :href="\App\Filament\Pages\TechnicalMediaRetentionPage::getUrl()" :active="request()->routeIs('filament.backoffice.pages.technical-media-retention-page')" icon="heroicon-o-photo">
                Retensi foto
            </x-backoffice.section-link>
        @endif
    </x-backoffice.section-navigation>


</x-filament-panels::page>
