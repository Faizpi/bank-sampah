<?php

declare(strict_types=1);

namespace App\Filament\Resources\Identity\Models\Customers;

use App\Authorization\PermissionChecker;
use App\Domain\CustomersRegions\Actions\ManageCustomerIdentity;
use App\Domain\Identity\Actions\ManageUsers;
use App\Domain\Identity\Enums\UserStatus;
use App\Domain\Identity\Queries\VisibleUsers;
use App\Domain\Ledger\Models\BalanceHold;
use App\Domain\Ledger\Models\LedgerEntry;
use App\Filament\Resources\Identity\Models\Customers\Pages\ManageCustomers;
use App\Models\User;
use App\Support\Auth\PhoneNumber;
use App\Support\RegionOptions;
use App\Support\StatusLabel;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Actions\EditAction;
use Filament\Actions\ViewAction;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Resources\Pages\PageRegistration;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Support\Enums\Width;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use UnitEnum;

final class CustomerResource extends Resource
{
    protected static ?string $model = User::class;

    protected static bool $shouldRegisterNavigation = false;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedIdentification;

    protected static string|UnitEnum|null $navigationGroup = 'Data Master';

    protected static ?int $navigationSort = 10;

    protected static ?string $navigationLabel = 'Nasabah';

    protected static ?string $modelLabel = 'nasabah';

    protected static ?string $pluralModelLabel = 'nasabah';

    protected static ?string $recordTitleAttribute = 'name';

    public static function canViewAny(): bool
    {
        $actor = auth()->user();

        return $actor instanceof User
            && app(PermissionChecker::class)->allows($actor, 'customer.view')
            && (app(PermissionChecker::class)->allows($actor, 'customer.update')
                || app(PermissionChecker::class)->allows($actor, 'customer.card.issue')
                || app(PermissionChecker::class)->allows($actor, 'customer.qr.rotate'));
    }

    public static function canCreate(): bool
    {
        return false;
    }

    public static function form(Schema $schema): Schema
    {
        return $schema->components([
            Section::make('Profil nasabah')->schema([
                TextInput::make('name')->label('Nama')->required()->minLength(2)->maxLength(120),
                TextInput::make('username')->label('Username')->required()->minLength(3)->maxLength(60)->regex('/^[a-z0-9._-]+$/')->unique(table: 'users', column: 'username', ignoreRecord: true),
                TextInput::make('phone')->label('Nomor telepon (opsional)')->nullable()->mutateStateForValidationUsing(fn (?string $state): string => PhoneNumber::normalize($state ?? ''))->dehydrateStateUsing(fn (?string $state): string => PhoneNumber::normalize($state ?? ''))->helperText('Boleh menggunakan 08, 62, atau +62.')->regex('/^62[0-9]{8,16}$/')->maxLength(20),
                TextInput::make('email')->label('Email')->email()->nullable(),
                Select::make('rt_id')->label('RT')->options(fn (): array => RegionOptions::rts())->searchable()->preload()->required(),
                Textarea::make('address')->label('Alamat')->required()->minLength(5)->maxLength(500)->rows(3),
            ])->columns(2),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->recordTitleAttribute('name')
            ->defaultSort('created_at', 'desc')
            ->columns([
                TextColumn::make('name')->label('Nama')->searchable()->sortable(),
                TextColumn::make('customerProfile.customer_number')->label('Nomor nasabah')->placeholder('Belum terbit')->searchable(),
                TextColumn::make('customerProfile.rt.name')->label('RT')->searchable(),
                TextColumn::make('available_balance')
                    ->label('Saldo tersedia')
                    ->state(fn (User $record): int => self::balanceSummary($record)['available'])
                    ->money('IDR')
                    ->alignEnd(),
                TextColumn::make('held_balance')
                    ->label('Saldo ditahan')
                    ->state(fn (User $record): int => self::balanceSummary($record)['held'])
                    ->money('IDR')
                    ->alignEnd(),
                TextColumn::make('total_in_balance')
                    ->label('Total masuk')
                    ->state(fn (User $record): int => self::balanceSummary($record)['incoming'])
                    ->money('IDR')
                    ->alignEnd()
                    ->toggleable(isToggledHiddenByDefault: true),
                TextColumn::make('total_out_balance')
                    ->label('Total keluar')
                    ->state(fn (User $record): int => self::balanceSummary($record)['outgoing'])
                    ->money('IDR')
                    ->alignEnd()
                    ->toggleable(isToggledHiddenByDefault: true),
                TextColumn::make('status')->label('Status')->formatStateUsing(fn ($state): string => StatusLabel::for($state))->badge(),
            ])
            ->recordActions([
                ViewAction::make()->label('Lihat')->modalWidth(Width::FiveExtraLarge)->authorize('manageView')->schema([
                    Section::make('Ringkasan saldo nasabah')->schema([
                        TextInput::make('available_balance_label')->label('Saldo tersedia'),
                        TextInput::make('held_balance_label')->label('Saldo ditahan (pengajuan aktif)'),
                        TextInput::make('incoming_balance_label')->label('Total saldo masuk'),
                        TextInput::make('outgoing_balance_label')->label('Total saldo keluar'),
                    ])->columns(['default' => 1, 'sm' => 2, 'lg' => 4]),
                    Section::make('Identitas dan domisili nasabah')->schema([
                        TextInput::make('name')->label('Nama'),
                        TextInput::make('username')->label('Username'),
                        TextInput::make('customer_number')->label('Nomor nasabah')->placeholder('Belum terbit'),
                        TextInput::make('status')->label('Status akun'),
                        TextInput::make('phone')->label('Nomor telepon')->placeholder('Tidak tersedia'),
                        TextInput::make('email')->label('Email')->placeholder('Tidak tersedia'),
                        TextInput::make('service_region')->label('Wilayah layanan')->placeholder('Belum diatur'),
                        TextInput::make('joined_at')->label('Terdaftar sejak')->placeholder('Belum tercatat'),
                        Textarea::make('address')->label('Alamat domisili')->placeholder('Belum diatur')->rows(2)->columnSpanFull(),
                    ])->columns(['default' => 1, 'sm' => 2]),
                ])->fillForm(function (User $record): array {
                    $record->loadMissing(['customerProfile.rt.rw.dusun', 'ledgerAccount']);
                    $balances = self::balanceSummary($record);
                    $rupiah = static fn (int $value): string => 'Rp '.number_format($value, 0, ',', '.');

                    return [
                        'available_balance_label' => $rupiah($balances['available']),
                        'held_balance_label' => $rupiah($balances['held']),
                        'incoming_balance_label' => $rupiah($balances['incoming']),
                        'outgoing_balance_label' => $rupiah($balances['outgoing']),
                        'name' => $record->name,
                        'username' => $record->username,
                        'status' => StatusLabel::for($record->status),
                        'phone' => $record->phone,
                        'email' => $record->email,
                        'customer_number' => $record->customerProfile?->customer_number,
                        'service_region' => $record->customerProfile?->serviceRegion(),
                        'joined_at' => $record->customerProfile?->joined_at?->translatedFormat('d F Y'),
                        'address' => $record->customerProfile?->address,
                    ];
                }),
                EditAction::make()->label('Ubah')->authorize('updateCustomer')
                    ->fillForm(fn (User $record): array => ['name' => $record->name, 'username' => $record->username, 'phone' => $record->phone, 'email' => $record->email, 'rt_id' => $record->customerProfile?->rt_id, 'address' => $record->customerProfile?->address])
                    ->using(fn (User $record, array $data): User => app(ManageUsers::class)->updateCustomer(self::actor(), $record, [
                        'name' => $data['name'],
                        'username' => $data['username'],
                        'phone' => $data['phone'],
                        'email' => $data['email'] ?? null,
                        'rt_id' => (int) $data['rt_id'],
                        'address' => $data['address'],
                    ])),
                Action::make('issueIdentity')->label('Lengkapi kartu dan QR')->icon(Heroicon::OutlinedQrCode)->color('success')->authorize(fn (User $record): bool => auth()->user() instanceof User && auth()->user()->can('manageView', $record) && app(PermissionChecker::class)->allows(auth()->user(), 'customer.card.issue'))->visible(fn (User $record): bool => $record->customerProfile !== null && (! $record->customerProfile->customer_number || ! $record->customerProfile->qr_token_hash || ! $record->customerProfile->qr_token_encrypted || $record->customerProfile->joined_at === null))->requiresConfirmation()->modalHeading('Terbitkan kartu dan QR?')->modalDescription('Lengkapi identitas yang belum tersedia. Nomor dan QR yang masih sah dipertahankan. QR tidak ditampilkan di panel ini.')->modalSubmitActionLabel('Terbitkan kartu dan QR')->action(function (User $record): void {
                    app(ManageCustomerIdentity::class)->repair(self::actor(), $record);
                })->successNotificationTitle('Kartu dan QR nasabah diterbitkan.'),
                Action::make('rotateQr')->label('Rotasi QR')->icon(Heroicon::OutlinedArrowPath)->color('warning')->authorize(fn (User $record): bool => auth()->user() instanceof User && auth()->user()->can('manageView', $record) && app(PermissionChecker::class)->allows(auth()->user(), 'customer.qr.rotate'))->visible(fn (User $record): bool => $record->customerProfile?->customer_number !== null)->requiresConfirmation()->modalHeading(fn (User $record): string => "Rotasi QR nasabah {$record->name}?")->modalDescription('QR lama langsung tidak aktif. Terbitkan QR baru hanya jika ada alasan pemeriksaan yang jelas.')->modalSubmitActionLabel('Rotasi QR')->schema([Textarea::make('reason')->label('Alasan rotasi')->required()->minLength(10)->maxLength(1000)->rows(3)])->action(function (User $record, array $data): void {
                    app(ManageCustomerIdentity::class)->rotateQr(self::actor(), $record, (string) $data['reason']);
                })->successNotificationTitle('QR nasabah dirotasi dan QR lama dinonaktifkan.'),
                Action::make('activate')->label('Aktifkan nasabah')->icon(Heroicon::OutlinedCheckCircle)->color('success')->authorize('activate')->visible(fn (User $record): bool => $record->status === UserStatus::Inactive)->requiresConfirmation()->modalHeading(fn (User $record): string => "Aktifkan nasabah {$record->name}?")->modalDescription('Nasabah dapat masuk kembali dan menggunakan layanan sesuai izin akunnya.')->modalSubmitActionLabel('Aktifkan nasabah')->action(fn (User $record): User => app(ManageUsers::class)->activate(self::actor(), $record))->successNotificationTitle('Nasabah diaktifkan.'),
                Action::make('deactivate')->label('Nonaktifkan nasabah')->icon(Heroicon::OutlinedNoSymbol)->color('danger')->authorize('deactivate')->visible(fn (User $record): bool => $record->status === UserStatus::Active)->requiresConfirmation()->modalHeading(fn (User $record): string => "Nonaktifkan nasabah {$record->name}?")->modalDescription('Nasabah tidak dapat masuk atau membuat transaksi baru. Riwayat dan saldo tetap tersimpan.')->modalSubmitActionLabel('Nonaktifkan nasabah')->schema([Textarea::make('reason')->label('Alasan')->required()->minLength(10)->maxLength(1000)->rows(3)])->action(fn (User $record, array $data): User => app(ManageUsers::class)->deactivate(self::actor(), $record, (string) $data['reason']))->successNotificationTitle('Nasabah dinonaktifkan.'),
            ]);
    }

    /** @return array<string, PageRegistration> */
    public static function getPages(): array
    {
        return ['index' => ManageCustomers::route('/')];
    }

    /** @return Builder<User> */
    public static function getEloquentQuery(): Builder
    {
        $actor = auth()->user();
        if (! $actor instanceof User) {
            return User::query()->whereKey([]);
        }

        $incomingSubquery = LedgerEntry::query()
            ->selectRaw('COALESCE(SUM(ledger_entries.amount), 0)')
            ->join('ledger_accounts', 'ledger_accounts.id', '=', 'ledger_entries.ledger_account_id')
            ->whereColumn('ledger_accounts.user_id', 'users.id')
            ->where('ledger_entries.direction', LedgerEntry::DIRECTION_IN);

        $outgoingSubquery = LedgerEntry::query()
            ->selectRaw('COALESCE(SUM(ledger_entries.amount), 0)')
            ->join('ledger_accounts', 'ledger_accounts.id', '=', 'ledger_entries.ledger_account_id')
            ->whereColumn('ledger_accounts.user_id', 'users.id')
            ->where('ledger_entries.direction', LedgerEntry::DIRECTION_OUT);

        $heldSubquery = BalanceHold::query()
            ->selectRaw('COALESCE(SUM(balance_holds.amount), 0)')
            ->join('ledger_accounts', 'ledger_accounts.id', '=', 'balance_holds.ledger_account_id')
            ->whereColumn('ledger_accounts.user_id', 'users.id')
            ->where('balance_holds.status', BalanceHold::STATUS_ACTIVE);

        return app(VisibleUsers::class)
            ->queryFor($actor, ...UserStatus::cases())
            ->whereHas('customerProfile')
            ->select('users.*')
            ->selectSub($incomingSubquery, 'ledger_in_total')
            ->selectSub($outgoingSubquery, 'ledger_out_total')
            ->selectSub($heldSubquery, 'ledger_held_total')
            ->with(['customerProfile.rt.rw.dusun']);
    }

    /** @return array{available: int, held: int, incoming: int, outgoing: int} */
    private static function balanceSummary(User $record): array
    {
        $attributes = $record->getAttributes();

        if (array_key_exists('ledger_in_total', $attributes)
            && array_key_exists('ledger_out_total', $attributes)
            && array_key_exists('ledger_held_total', $attributes)) {
            $incoming = (int) ($attributes['ledger_in_total'] ?? 0);
            $outgoing = (int) ($attributes['ledger_out_total'] ?? 0);
            $held = (int) ($attributes['ledger_held_total'] ?? 0);

            return [
                'available' => $incoming - $outgoing - $held,
                'held' => $held,
                'incoming' => $incoming,
                'outgoing' => $outgoing,
            ];
        }

        $account = $record->ledgerAccount;
        if ($account === null) {
            return ['available' => 0, 'held' => 0, 'incoming' => 0, 'outgoing' => 0];
        }

        $incoming = (int) $account->entries()->where('direction', LedgerEntry::DIRECTION_IN)->sum('amount');
        $outgoing = (int) $account->entries()->where('direction', LedgerEntry::DIRECTION_OUT)->sum('amount');
        $held = (int) $account->holds()->where('status', BalanceHold::STATUS_ACTIVE)->sum('amount');

        return [
            'available' => $incoming - $outgoing - $held,
            'held' => $held,
            'incoming' => $incoming,
            'outgoing' => $outgoing,
        ];
    }

    private static function actor(): User
    {
        /** @var User $actor */
        $actor = auth()->user();

        return $actor;
    }
}
