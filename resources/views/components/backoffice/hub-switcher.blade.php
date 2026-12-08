@php
    $routeName = request()->route()?->getName() ?? '';
@endphp

@if (str_starts_with($routeName, 'filament.backoffice.resources.identity.models.customers.')
    || str_starts_with($routeName, 'filament.backoffice.resources.identity.models.users.')
    || str_starts_with($routeName, 'filament.backoffice.resources.identity.models.citizen-verifications.'))
    <x-backoffice.section-navigation label="Bagian direktori" class="!mt-0 mb-6">
        @if (\App\Filament\Resources\Identity\Models\Customers\CustomerResource::canViewAny())
            <x-backoffice.section-link
                :href="\App\Filament\Resources\Identity\Models\Customers\CustomerResource::getUrl('index')"
                :active="request()->routeIs('filament.backoffice.resources.identity.models.customers.*')"
                icon="heroicon-o-users"
            >
                Nasabah
            </x-backoffice.section-link>
        @endif
        @if (\App\Filament\Resources\Identity\Models\Users\UserResource::canViewAny())
            <x-backoffice.section-link
                :href="\App\Filament\Resources\Identity\Models\Users\UserResource::getUrl('index')"
                :active="request()->routeIs('filament.backoffice.resources.identity.models.users.*')"
                icon="heroicon-o-user-circle"
            >
                Pengguna &amp; peran
            </x-backoffice.section-link>
        @endif
        @if (\App\Filament\Resources\Identity\Models\CitizenVerifications\CitizenVerificationResource::canViewAny())
            <x-backoffice.section-link
                :href="\App\Filament\Resources\Identity\Models\CitizenVerifications\CitizenVerificationResource::getUrl('index')"
                :active="request()->routeIs('filament.backoffice.resources.identity.models.citizen-verifications.*')"
                icon="heroicon-o-check-badge"
            >
                Verifikasi warga
            </x-backoffice.section-link>
        @endif
    </x-backoffice.section-navigation>
@elseif (str_starts_with($routeName, 'filament.backoffice.resources.customers-regions.models.'))
    <x-backoffice.section-navigation label="Bagian wilayah" class="!mt-0 mb-6">
        @if (\App\Filament\Resources\CustomersRegions\Models\ServiceAreas\ServiceAreaResource::canViewAny())
            <x-backoffice.section-link
                :href="\App\Filament\Resources\CustomersRegions\Models\ServiceAreas\ServiceAreaResource::getUrl('index')"
                :active="request()->routeIs('filament.backoffice.resources.customers-regions.models.service-areas.*')"
                icon="heroicon-o-map"
            >
                Area pelayanan
            </x-backoffice.section-link>
        @endif
        @if (\App\Filament\Resources\CustomersRegions\Models\Dusuns\DusunResource::canViewAny())
            <x-backoffice.section-link
                :href="\App\Filament\Resources\CustomersRegions\Models\Dusuns\DusunResource::getUrl('index')"
                :active="request()->routeIs('filament.backoffice.resources.customers-regions.models.dusuns.*')"
                icon="heroicon-o-home-modern"
            >
                Dusun
            </x-backoffice.section-link>
        @endif
        @if (\App\Filament\Resources\CustomersRegions\Models\Rws\RwResource::canViewAny())
            <x-backoffice.section-link
                :href="\App\Filament\Resources\CustomersRegions\Models\Rws\RwResource::getUrl('index')"
                :active="request()->routeIs('filament.backoffice.resources.customers-regions.models.rws.*')"
                icon="heroicon-o-building-office-2"
            >
                RW
            </x-backoffice.section-link>
        @endif
        @if (\App\Filament\Resources\CustomersRegions\Models\Rts\RtResource::canViewAny())
            <x-backoffice.section-link
                :href="\App\Filament\Resources\CustomersRegions\Models\Rts\RtResource::getUrl('index')"
                :active="request()->routeIs('filament.backoffice.resources.customers-regions.models.rts.*')"
                icon="heroicon-o-map-pin"
            >
                RT
            </x-backoffice.section-link>
        @endif
    </x-backoffice.section-navigation>
@elseif (str_starts_with($routeName, 'filament.backoffice.resources.waste-master.models.'))
    <x-backoffice.section-navigation label="Bagian katalog sampah" class="!mt-0 mb-6">
        @if (\App\Filament\Resources\WasteMaster\Models\WasteCategories\WasteCategoryResource::canViewAny())
            <x-backoffice.section-link
                :href="\App\Filament\Resources\WasteMaster\Models\WasteCategories\WasteCategoryResource::getUrl('index')"
                :active="request()->routeIs('filament.backoffice.resources.waste-master.models.waste-categories.*')"
                icon="heroicon-o-squares-2x2"
            >
                Kategori
            </x-backoffice.section-link>
        @endif
        @if (\App\Filament\Resources\WasteMaster\Models\WasteTypes\WasteTypeResource::canViewAny())
            <x-backoffice.section-link
                :href="\App\Filament\Resources\WasteMaster\Models\WasteTypes\WasteTypeResource::getUrl('index')"
                :active="request()->routeIs('filament.backoffice.resources.waste-master.models.waste-types.*')"
                icon="heroicon-o-tag"
            >
                Jenis
            </x-backoffice.section-link>
        @endif
        @if (\App\Filament\Resources\WasteMaster\Models\WasteConditions\WasteConditionResource::canViewAny())
            <x-backoffice.section-link
                :href="\App\Filament\Resources\WasteMaster\Models\WasteConditions\WasteConditionResource::getUrl('index')"
                :active="request()->routeIs('filament.backoffice.resources.waste-master.models.waste-conditions.*')"
                icon="heroicon-o-clipboard-document-check"
            >
                Kondisi
            </x-backoffice.section-link>
        @endif
        @if (\App\Filament\Resources\WasteMaster\Models\WastePrices\WastePriceResource::canViewAny())
            <x-backoffice.section-link
                :href="\App\Filament\Resources\WasteMaster\Models\WastePrices\WastePriceResource::getUrl('index')"
                :active="request()->routeIs('filament.backoffice.resources.waste-master.models.waste-prices.*')"
                icon="heroicon-o-banknotes"
            >
                Harga
            </x-backoffice.section-link>
        @endif
        @if (\App\Filament\Resources\WasteMaster\Models\WasteUnits\WasteUnitResource::canViewAny())
            <x-backoffice.section-link
                :href="\App\Filament\Resources\WasteMaster\Models\WasteUnits\WasteUnitResource::getUrl('index')"
                :active="request()->routeIs('filament.backoffice.resources.waste-master.models.waste-units.*')"
                icon="heroicon-o-scale"
            >
                Satuan
            </x-backoffice.section-link>
        @endif
    </x-backoffice.section-navigation>
@elseif (in_array($routeName, [
    'filament.backoffice.pages.technical-health-page',
    'filament.backoffice.pages.technical-settings-page',
    'filament.backoffice.pages.technical-maintenance-page',
    'filament.backoffice.pages.technical-backups-page',
    'filament.backoffice.pages.technical-audit-retention-page',
    'filament.backoffice.pages.technical-media-retention-page',
], true))
    <x-backoffice.section-navigation label="Administrasi sistem" class="!mt-0 mb-6">
        @if (\App\Filament\Pages\TechnicalHealthPage::canAccess())
            <x-backoffice.section-link
                :href="\App\Filament\Pages\TechnicalHealthPage::getUrl()"
                :active="request()->routeIs('filament.backoffice.pages.technical-health-page')"
                icon="heroicon-o-heart"
            >
                Kondisi sistem
            </x-backoffice.section-link>
        @endif
        @if (\App\Filament\Pages\TechnicalSettingsPage::canAccess())
            <x-backoffice.section-link
                :href="\App\Filament\Pages\TechnicalSettingsPage::getUrl()"
                :active="request()->routeIs('filament.backoffice.pages.technical-settings-page')"
                icon="heroicon-o-cog-6-tooth"
            >
                Pengaturan
            </x-backoffice.section-link>
        @endif
        @if (\App\Filament\Pages\TechnicalMaintenancePage::canAccess())
            <x-backoffice.section-link
                :href="\App\Filament\Pages\TechnicalMaintenancePage::getUrl()"
                :active="request()->routeIs('filament.backoffice.pages.technical-maintenance-page')"
                icon="heroicon-o-power"
            >
                Pemeliharaan
            </x-backoffice.section-link>
        @endif
        @if (\App\Filament\Pages\TechnicalBackupsPage::canAccess())
            <x-backoffice.section-link
                :href="\App\Filament\Pages\TechnicalBackupsPage::getUrl()"
                :active="request()->routeIs('filament.backoffice.pages.technical-backups-page')"
                icon="heroicon-o-archive-box"
            >
                Cadangan
            </x-backoffice.section-link>
        @endif
        @if (\App\Filament\Pages\TechnicalAuditRetentionPage::canAccess())
            <x-backoffice.section-link
                :href="\App\Filament\Pages\TechnicalAuditRetentionPage::getUrl()"
                :active="request()->routeIs('filament.backoffice.pages.technical-audit-retention-page')"
                icon="heroicon-o-clock"
            >
                Retensi audit
            </x-backoffice.section-link>
        @endif
        @if (\App\Filament\Pages\TechnicalMediaRetentionPage::canAccess())
            <x-backoffice.section-link
                :href="\App\Filament\Pages\TechnicalMediaRetentionPage::getUrl()"
                :active="request()->routeIs('filament.backoffice.pages.technical-media-retention-page')"
                icon="heroicon-o-photo"
            >
                Retensi foto
            </x-backoffice.section-link>
        @endif
    </x-backoffice.section-navigation>
@endif
