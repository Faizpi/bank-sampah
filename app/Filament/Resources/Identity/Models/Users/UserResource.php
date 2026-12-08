<?php

declare(strict_types=1);

namespace App\Filament\Resources\Identity\Models\Users;

use App\Authorization\PermissionChecker;
use App\Domain\CustomersRegions\Models\ServiceArea;
use App\Domain\Identity\Actions\ChangeUserRole;
use App\Domain\Identity\Actions\ManageStaffProfile;
use App\Domain\Identity\Actions\ManageUsers;
use App\Domain\Identity\Enums\UserRole;
use App\Domain\Identity\Enums\UserStatus;
use App\Domain\Identity\Queries\VisibleUsers;
use App\Filament\Resources\Identity\Models\Users\Pages\ManageUsers as ManageUsersPage;
use App\Models\User;
use App\Support\Auth\PhoneNumber;
use App\Support\RegionOptions;
use App\Support\StatusLabel;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Actions\EditAction;
use Filament\Actions\ViewAction;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Resources\Pages\PageRegistration;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\Utilities\Set;
use Filament\Schemas\Schema;
use Filament\Support\Enums\Width;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use UnitEnum;

final class UserResource extends Resource
{
    protected static ?string $model = User::class;

    protected static bool $shouldRegisterNavigation = false;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedUserGroup;

    protected static string|UnitEnum|null $navigationGroup = 'Data Master';

    protected static ?int $navigationSort = 20;

    protected static ?string $navigationLabel = 'Pengguna';

    protected static ?string $modelLabel = 'pengguna';

    protected static ?string $pluralModelLabel = 'pengguna';

    protected static ?string $recordTitleAttribute = 'name';

    public static function canViewAny(): bool
    {
        $actor = auth()->user();

        return $actor instanceof User && app(PermissionChecker::class)->allows($actor, 'user.view');
    }

    public static function canCreate(): bool
    {
        $actor = auth()->user();

        return $actor instanceof User && app(PermissionChecker::class)->allows($actor, 'user.create');
    }

    public static function form(Schema $schema): Schema
    {
        return $schema->components([
            Section::make('Akun pengguna')->schema([
                TextInput::make('name')->label('Nama')->required()->minLength(2)->maxLength(120),
                TextInput::make('username')->label('Username')->required()->minLength(3)->maxLength(60)->regex('/^[a-z0-9._-]+$/')->unique(ignoreRecord: true),
                TextInput::make('phone')->label('Nomor telepon (opsional)')->helperText('Boleh menggunakan 08, 62, atau +62.')->nullable()->mutateStateForValidationUsing(fn (?string $state): string => PhoneNumber::normalize($state ?? ''))->dehydrateStateUsing(fn (?string $state): string => PhoneNumber::normalize($state ?? ''))->regex('/^62[0-9]{8,16}$/')->maxLength(20),
                TextInput::make('email')->label('Email')->email()->nullable(),
                TextInput::make('password')->label('Kata sandi')->visibleOn('create')->password()->revealable()->required(fn (string $operation): bool => $operation === 'create')->minLength(8)->dehydrated(fn (?string $state): bool => filled($state)),
                TextInput::make('password_confirmation')->label('Konfirmasi kata sandi')->visibleOn('create')->password()->revealable()->required(fn (string $operation): bool => $operation === 'create')->same('password')->dehydrated(fn (string $operation): bool => $operation === 'create'),
                Select::make('role')->label('Peran')->options(fn (): array => UserRole::options())->live()->afterStateUpdated(fn (Set $set): mixed => $set('service_areas', [self::defaultAssignment()]))->required(fn (string $operation): bool => $operation === 'create')->visibleOn('create')->dehydrated(fn (string $operation): bool => $operation === 'create'),
            ])->columns(['default' => 1, 'md' => 2]),
            Section::make('Domisili warga')->description('Warga yang didaftarkan Admin langsung aktif beserta nomor nasabah, kartu QR, dan rekening saldo.')->visible(fn (Get $get, ?User $record): bool => self::needsCustomerProfile($get, $record))->schema([
                Select::make('rt_id')->label('RT domisili')->options(fn (): array => RegionOptions::rts())->searchable()->preload()->required(),
                Textarea::make('address')->label('Alamat lengkap')->placeholder('Contoh: Kp. Sukamaju RT 01/RW 02, dekat masjid')->required()->minLength(5)->maxLength(500)->rows(3)->columnSpanFull(),
            ])->columns(['default' => 1, 'md' => 2]),
            Section::make('Area dan masa tugas')->visible(fn (Get $get, ?User $record): bool => self::needsAssignments($get, $record))->schema([
                Repeater::make('service_areas')->label('Penugasan')->default([self::defaultAssignment()])->minItems(1)->required()->schema([
                    Select::make('service_area_id')->label('Area layanan')->options(fn (): array => ServiceArea::where('is_active', true)->orderBy('name')->pluck('name', 'id')->all())->required()->distinct(),
                    DatePicker::make('active_from')->label('Mulai bertugas'),
                    DatePicker::make('active_to')->label('Akhir tugas')->afterOrEqual('active_from'),
                ])->columns(['default' => 1, 'md' => 3]),
            ]),
            Section::make('Perubahan peran')->visible(fn (?User $record): bool => $record !== null && app(PermissionChecker::class)->allows(self::actor(), 'role.manage'))->schema([
                Select::make('new_role')->label('Peran baru (opsional)')->placeholder('Tetap menggunakan peran saat ini')->options(fn (): array => UserRole::options())->live()->afterStateUpdated(fn (Set $set): mixed => $set('service_areas', [['service_area_id' => null, 'active_from' => null, 'active_to' => null]]))->helperText('Pilih wilayah tugas atau domisili sesuai peran baru. Penugasan lama tidak ikut dipindahkan.'),
                Textarea::make('role_reason')->label('Alasan perubahan peran')->minLength(10)->maxLength(1000)->requiredWith('new_role'),
            ]),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->recordTitleAttribute('name')
            ->columns([
                TextColumn::make('name')->label('Nama')->searchable()->sortable(),
                TextColumn::make('status')->label('Status')->badge(),
                TextColumn::make('customerProfile.customer_number')->label('Nomor nasabah')->placeholder('Belum terbit')->toggleable(),
                TextColumn::make('role')->label('Peran')->badge()->separator(','),
                TextColumn::make('readiness')->label('Kesiapan tugas')->state(function (User $record): string {
                    if (! $record->hasRole('petugas', 'bendahara')) {
                        return 'Tidak memerlukan tugas area';
                    }
                    if ($record->status !== UserStatus::Active) {
                        return 'Akun belum aktif';
                    }
                    $ready = $record->staffProfile?->serviceAreas->contains(fn ($assignment): bool => $assignment->serviceArea->is_active && ($assignment->active_from === null || $assignment->active_from->lessThanOrEqualTo(today())) && ($assignment->active_to === null || $assignment->active_to->greaterThanOrEqualTo(today())));

                    return $ready ? 'Siap bertugas' : 'Area tugas belum aktif';
                }),
            ])
            ->recordActions([
                ViewAction::make()->label('Lihat')->modalWidth(Width::FiveExtraLarge)->authorize('manageView')->schema([
                    Section::make('Detail pengguna')->schema([
                        TextInput::make('name')->label('Nama'),
                        TextInput::make('username')->label('Username'),
                        TextInput::make('status')->label('Status'),
                        TextInput::make('role_label')->label('Peran')->placeholder('Belum diatur'),
                        TextInput::make('phone')->label('Nomor telepon')->placeholder('Tidak tersedia'),
                        TextInput::make('email')->label('Email')->placeholder('Tidak tersedia'),
                        TextInput::make('customer_number')->label('Nomor nasabah')->placeholder('Belum terbit'),
                        TextInput::make('staff_number')->label('Nomor petugas')->placeholder('Belum dibuat'),
                        TextInput::make('service_area_names')->label('Wilayah / area layanan')->placeholder('Belum diatur'),
                        Textarea::make('address')->label('Alamat domisili')->placeholder('Tidak tersedia')->rows(2)->columnSpanFull(),
                    ])->columns(['default' => 1, 'md' => 2]),
                ])->fillForm(function (User $record): array {
                    $record->loadMissing(['customerProfile.rt.rw.dusun', 'staffProfile.serviceAreas.serviceArea']);

                    return [
                        'name' => $record->name,
                        'username' => $record->username,
                        'status' => StatusLabel::for($record->status),
                        'phone' => $record->phone,
                        'email' => $record->email,
                        'role_label' => ucfirst($record->role->value),
                        'customer_number' => $record->customerProfile?->customer_number,
                        'staff_number' => $record->staffProfile?->staff_number,
                        'service_area_names' => $record->customerProfile?->serviceRegion()
                            ?? $record->staffProfile?->serviceAreas
                                ->map(fn ($assignment): string => $assignment->serviceArea->name)
                                ->filter()
                                ->implode(', ') ?: null,
                        'address' => $record->customerProfile?->address,
                    ];
                }),
                EditAction::make()->label('Kelola akun dan tugas')->modalWidth(Width::SevenExtraLarge)->authorize('manageUpdate')
                    ->mutateRecordDataUsing(fn (array $data, User $record): array => [...$data, 'name' => $record->name, 'username' => $record->username, 'phone' => $record->phone, 'email' => $record->email, 'rt_id' => $record->customerProfile?->rt_id, 'address' => $record->customerProfile?->address, 'service_areas' => $record->staffProfile?->serviceAreas->map(fn ($assignment): array => [
                        'service_area_id' => $assignment->service_area_id, 'active_from' => $assignment->active_from?->toDateString(), 'active_to' => $assignment->active_to?->toDateString(),
                    ])->all() ?? [], 'new_role' => null])
                    ->using(function (User $record, array $data): User {
                        return DB::transaction(function () use ($record, $data): User {
                            $targetRole = ! empty($data['new_role']) ? (string) $data['new_role'] : $record->role->value;
                            if ($targetRole === UserRole::Citizen->value && (array_key_exists('rt_id', $data) || array_key_exists('address', $data))) {
                                app(ManageUsers::class)->ensureCustomerProfileForRole(self::actor(), $record, $data);
                                $record = $record->fresh('customerProfile');
                            }
                            $user = app(ManageUsers::class)->update(self::actor(), $record, $data);
                            if (! empty($data['new_role'])) {
                                $user = app(ChangeUserRole::class)->handle(self::actor(), $user, (string) $data['new_role'], (string) ($data['role_reason'] ?? ''));
                            }
                            if (array_key_exists('service_areas', $data) && $user->hasRole('petugas', 'bendahara')) {
                                $user = app(ManageStaffProfile::class)->save(self::actor(), $user, $data);
                            }

                            return $user;
                        });
                    }),
                Action::make('activate')->label('Aktifkan pengguna')->icon(Heroicon::OutlinedCheckCircle)->color('success')->authorize('activate')->visible(fn (User $record): bool => $record->status === UserStatus::Inactive)->requiresConfirmation()->modalHeading(fn (User $record): string => "Aktifkan pengguna {$record->name}?")->modalDescription('Pengguna dapat masuk kembali dan menggunakan izin yang masih dimilikinya.')->modalSubmitActionLabel('Aktifkan pengguna')->action(fn (User $record): User => app(ManageUsers::class)->activate(self::actor(), $record))->successNotificationTitle('Pengguna diaktifkan.'),
                Action::make('deactivate')->label('Nonaktifkan pengguna')->icon(Heroicon::OutlinedNoSymbol)->color('danger')->authorize('deactivate')->visible(fn (User $record): bool => $record->status === UserStatus::Active)->requiresConfirmation()->modalHeading(fn (User $record): string => "Nonaktifkan pengguna {$record->name}?")->modalDescription('Pengguna tidak dapat masuk atau menjalankan tugas baru. Riwayat dan data transaksi tetap tersimpan.')->modalSubmitActionLabel('Nonaktifkan pengguna')->schema([Textarea::make('reason')->label('Alasan')->required()->minLength(10)->maxLength(1000)->rows(3)])->action(fn (User $record, array $data): User => app(ManageUsers::class)->deactivate(self::actor(), $record, (string) $data['reason']))->successNotificationTitle('Pengguna dinonaktifkan.'),
            ]);
    }

    /** @return array<string, PageRegistration> */
    public static function getPages(): array
    {
        return ['index' => ManageUsersPage::route('/')];
    }

    /** @return Builder<User> */
    public static function getEloquentQuery(): Builder
    {
        $actor = auth()->user();
        if (! $actor instanceof User) {
            return User::query()->whereKey([]);
        }

        return app(VisibleUsers::class)->queryFor($actor, ...UserStatus::cases())
            ->with(['customerProfile.rt.rw.dusun', 'staffProfile.serviceArea', 'staffProfile.serviceAreas.serviceArea'])
            ->orderByRaw("CASE role WHEN 'admin' THEN 1 WHEN 'bendahara' THEN 2 WHEN 'petugas' THEN 3 ELSE 4 END")
            ->orderBy('name');
    }

    private static function actor(): User
    {
        /** @var User $actor */
        $actor = auth()->user();

        return $actor;
    }

    private static function needsAssignments(Get $get, ?User $record): bool
    {
        $role = $record === null ? $get('role') : ($get('new_role') ?: $record->role->value);

        return in_array($role, ['petugas', 'bendahara'], true);
    }

    private static function needsCustomerProfile(Get $get, ?User $record): bool
    {
        $role = $record === null ? $get('role') : ($get('new_role') ?: $record->role->value);

        return $role === UserRole::Citizen->value;
    }

    /** @return array{service_area_id: int|null, active_from: string|null, active_to: null} */
    private static function defaultAssignment(): array
    {
        $areas = ServiceArea::query()->where('is_active', true)->limit(2)->pluck('id');

        return ['service_area_id' => $areas->count() === 1 ? (int) $areas->first() : null, 'active_from' => today()->toDateString(), 'active_to' => null];
    }
}
