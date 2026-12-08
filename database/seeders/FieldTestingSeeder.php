<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Domain\CustomersRegions\Contracts\QrToken;
use App\Domain\CustomersRegions\Models\Dusun;
use App\Domain\CustomersRegions\Models\Rt;
use App\Domain\CustomersRegions\Models\Rw;
use App\Domain\CustomersRegions\Models\ServiceArea;
use App\Domain\CustomersRegions\Support\RegionMutationGuard;
use App\Domain\Groceries\Models\GroceryPackage;
use App\Domain\Identity\Enums\UserStatus;
use App\Domain\Identity\Models\CustomerProfile;
use App\Domain\Identity\Models\StaffProfile;
use App\Domain\Ledger\Models\LedgerAccount;
use App\Domain\Ledger\Models\LedgerEntry;
use App\Domain\Operations\Models\OperationalSetting;
use App\Domain\WasteMaster\Models\WasteCategory;
use App\Domain\WasteMaster\Models\WasteCondition;
use App\Domain\WasteMaster\Models\WastePrice;
use App\Domain\WasteMaster\Models\WasteType;
use App\Domain\WasteMaster\Models\WasteUnit;
use App\Domain\WasteMaster\Support\WasteMasterMutationGuard;
use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;

/**
 * Seeder khusus pengujian lapangan (20 warga simulasi + akun staf + master lengkap).
 * Tidak dipanggil oleh DatabaseSeeder; dijalankan eksplisit via app:install-field-test
 * atau `php artisan db:seed --class=FieldTestingSeeder`.
 */
final class FieldTestingSeeder extends Seeder
{
    public const DEFAULT_PASSWORD = 'banten123';

    public const OPENING_BALANCE = 150_000;

    public const CITIZEN_COUNT = 20;

    /** @var list<array{rw_code: string, code: string, name: string}> */
    private const RTS = [
        ['rw_code' => 'RW001', 'code' => 'RT001', 'name' => 'Kp. Kepuh — RT 001'],
        ['rw_code' => 'RW001', 'code' => 'RT002', 'name' => 'Kp. Kepuh — RT 002'],
        ['rw_code' => 'RW001', 'code' => 'RT003', 'name' => 'Kp. Benoa Lor — RT 003'],
        ['rw_code' => 'RW002', 'code' => 'RT004', 'name' => 'Kp. Jalupang Kulon — RT 004'],
        ['rw_code' => 'RW002', 'code' => 'RT005', 'name' => 'Kp. Jalupang Wetan — RT 005'],
        ['rw_code' => 'RW002', 'code' => 'RT006', 'name' => 'Kp. Beluwen — RT 006'],
        ['rw_code' => 'RW002', 'code' => 'RT007', 'name' => 'Kp. Benoa Kidul — RT 007'],
        ['rw_code' => 'RW003', 'code' => 'RT008', 'name' => 'Kp. Pasagi Pasir — RT 008'],
        ['rw_code' => 'RW003', 'code' => 'RT009', 'name' => 'Kp. Ciwatu — RT 009'],
        ['rw_code' => 'RW003', 'code' => 'RT010', 'name' => 'Kp. Serut — RT 010'],
        ['rw_code' => 'RW004', 'code' => 'RT011', 'name' => 'Kp. Pasagi Kembang — RT 011'],
        ['rw_code' => 'RW004', 'code' => 'RT012', 'name' => 'Kp. Pasagi Kembang — RT 012'],
        ['rw_code' => 'RW004', 'code' => 'RT013', 'name' => 'Kp. Sindangheula — RT 013'],
        ['rw_code' => 'RW004', 'code' => 'RT014', 'name' => 'Kp. Pasir Kedung — RT 014'],
        ['rw_code' => 'RW005', 'code' => 'RT015', 'name' => 'Kp. Patanjungan — RT 015'],
        ['rw_code' => 'RW005', 'code' => 'RT016', 'name' => 'Kp. Paleuh — RT 016'],
        ['rw_code' => 'RW005', 'code' => 'RT017', 'name' => 'Kp. Suka Sari — RT 017'],
        ['rw_code' => 'RW005', 'code' => 'RT018', 'name' => 'Perumahan Pesona Sindangheula — RT 018'],
        ['rw_code' => 'RW001', 'code' => 'RT019', 'name' => 'Kp. Benoa Lor — RT 019'],
    ];

    public function run(): void
    {
        $passwordHash = Hash::make(self::DEFAULT_PASSWORD);

        DB::transaction(function () use ($passwordHash): void {
            [$serviceArea, $rts] = RegionMutationGuard::run(fn (): array => $this->seedRegions());

            $admin = $this->seedStaffAndOwner($passwordHash, $serviceArea, $rts);
            $this->seedTestCitizens($passwordHash, $rts);
            $this->seedWasteMaster($admin);
            $this->seedGroceryPackages();
            $this->seedOperationalSettings($admin);
        });
    }

    /**
     * @return array{0: ServiceArea, 1: array<string, Rt>}
     */
    private function seedRegions(): array
    {
        $dusun = Dusun::query()->updateOrCreate(
            ['code' => 'DESA-SINDANGHEULA'],
            ['name' => 'Desa Sindangheula', 'is_active' => true],
        );

        /** @var array<string, Rw> $rws */
        $rws = [];
        foreach (range(1, 5) as $rwNumber) {
            $rwCode = sprintf('RW%03d', $rwNumber);
            $rws[$rwCode] = Rw::query()->updateOrCreate(
                ['dusun_id' => $dusun->id, 'code' => $rwCode],
                ['name' => sprintf('RW %03d', $rwNumber), 'is_active' => true],
            );
        }

        /** @var array<string, Rt> $rts */
        $rts = [];
        foreach (self::RTS as $rtDef) {
            $rts[$rtDef['code']] = Rt::query()->updateOrCreate(
                ['rw_id' => $rws[$rtDef['rw_code']]->id, 'code' => $rtDef['code']],
                ['name' => $rtDef['name'], 'is_active' => true],
            );
        }

        $serviceArea = ServiceArea::query()->updateOrCreate(
            ['name' => 'Seluruh Desa Sindangheula'],
            ['is_active' => true],
        );

        $serviceArea->rts()->syncWithoutDetaching(array_map(
            static fn (Rt $rt): int => $rt->id,
            array_values($rts),
        ));

        return [$serviceArea, $rts];
    }

    /**
     * @param  array<string, Rt>  $rts
     */
    private function seedStaffAndOwner(string $passwordHash, ServiceArea $serviceArea, array $rts): User
    {
        $now = now();
        $termsVersion = (string) config('app.terms_version', '2026-08-01');

        $admin = $this->upsertUser(
            username: 'admin',
            name: 'Admin',
            role: 'admin',
            passwordHash: $passwordHash,
            phone: null,
            termsVersion: $termsVersion,
        );

        $petugas = $this->upsertUser(
            username: 'petugas',
            name: 'Petugas',
            role: 'petugas',
            passwordHash: $passwordHash,
            phone: null,
            termsVersion: $termsVersion,
        );
        $this->ensureStaffProfile($petugas, 'STF-SH-001', $serviceArea);

        $bendahara = $this->upsertUser(
            username: 'bendahara',
            name: 'Bendahara',
            role: 'bendahara',
            passwordHash: $passwordHash,
            phone: null,
            termsVersion: $termsVersion,
        );
        $this->ensureStaffProfile($bendahara, 'STF-SH-002', $serviceArea);

        $faiz = $this->upsertUser(
            username: 'faizbintang',
            name: 'Faiz Bintang',
            role: 'warga',
            passwordHash: $passwordHash,
            phone: '6287871656326',
            termsVersion: $termsVersion,
        );
        $this->ensureCustomerProfile(
            user: $faiz,
            customerNumber: 'CST-59619968',
            rt: $rts['RT003'],
            address: 'Kp. Benoa Lor RT 003/RW 001, Desa Sindangheula',
            joinedAt: $now->toDateString(),
        );
        $this->ensureOpeningBalance($faiz, self::OPENING_BALANCE);

        return $admin;
    }

    /**
     * @param  array<string, Rt>  $rts
     */
    private function seedTestCitizens(string $passwordHash, array $rts): void
    {
        $rtList = array_values($rts);
        $rtCount = count($rtList);
        $joinedAt = now()->toDateString();
        $termsVersion = (string) config('app.terms_version', '2026-08-01');

        foreach (range(1, self::CITIZEN_COUNT) as $number) {
            $username = sprintf('w%02d', $number);
            $rt = $rtList[($number - 1) % $rtCount];
            $rtDef = self::RTS[($number - 1) % $rtCount];
            $rwLabel = str_replace('RW', 'RW ', $rtDef['rw_code']);

            $citizen = $this->upsertUser(
                username: $username,
                name: 'Warga '.$number,
                role: 'warga',
                passwordHash: $passwordHash,
                phone: null,
                termsVersion: $termsVersion,
            );

            $this->ensureCustomerProfile(
                user: $citizen,
                customerNumber: sprintf('CST-UJI-%04d', $number),
                rt: $rt,
                address: sprintf('%s, %s, Desa Sindangheula (Rumah Uji %02d)', $rtDef['name'], $rwLabel, $number),
                joinedAt: $joinedAt,
            );

            $this->ensureOpeningBalance($citizen, self::OPENING_BALANCE);
        }
    }

    private function upsertUser(
        string $username,
        string $name,
        string $role,
        string $passwordHash,
        ?string $phone,
        string $termsVersion,
    ): User {
        $now = now();

        /** @var User $user */
        $user = User::query()->where('username', $username)->first() ?? new User;
        $user->forceFill([
            'username' => $username,
            'name' => $name,
            'phone' => $phone,
            'email' => null,
            'email_verified_at' => $now,
            'password' => $passwordHash,
            'status' => UserStatus::Active,
            'role' => $role,
            'verified_at' => $now,
            'terms_version' => $termsVersion,
            'terms_accepted_at' => $now,
        ])->save();

        return $user;
    }

    private function ensureStaffProfile(User $user, string $staffNumber, ServiceArea $serviceArea): void
    {
        $activeFrom = now()->subYear()->toDateString();

        $profile = StaffProfile::query()->updateOrCreate(
            ['user_id' => $user->id],
            [
                'staff_number' => $staffNumber,
                'service_area_id' => $serviceArea->id,
                'active_from' => $activeFrom,
                'active_to' => null,
            ],
        );

        $profile->serviceAreas()->updateOrCreate(
            ['service_area_id' => $serviceArea->id],
            ['active_from' => $activeFrom, 'active_to' => null],
        );
    }

    private function ensureCustomerProfile(
        User $user,
        string $customerNumber,
        Rt $rt,
        string $address,
        string $joinedAt,
    ): void {
        /** @var CustomerProfile $profile */
        $profile = CustomerProfile::query()->updateOrCreate(
            ['user_id' => $user->id],
            [
                'customer_number' => $customerNumber,
                'rt_id' => $rt->id,
                'address' => $address,
                'joined_at' => $joinedAt,
            ],
        );

        if ($profile->qr_token_hash === null || $profile->qr_token_encrypted === null) {
            $token = QrToken::generate();
            $profile->forceFill([
                'qr_token_hash' => $token->hash(),
                'qr_token_encrypted' => $token->value(),
                'qr_rotated_at' => now(),
            ])->save();
        }
    }

    private function ensureOpeningBalance(User $user, int $amount): void
    {
        $account = LedgerAccount::query()->firstOrCreate(
            ['user_id' => $user->id],
            ['status' => 'aktif', 'currency' => 'IDR'],
        );

        $sourceKey = 'field-test-opening-balance:'.$user->username;
        if (LedgerEntry::query()->where('source_key', $sourceKey)->exists()) {
            return;
        }

        LedgerEntry::query()->create([
            'entry_number' => 'LED-UJI-'.strtoupper($user->username),
            'ledger_account_id' => $account->id,
            'direction' => LedgerEntry::DIRECTION_IN,
            'kind' => LedgerEntry::KIND_ADJUSTMENT,
            'amount' => $amount,
            'source_type' => User::class,
            'source_id' => $user->id,
            'source_key' => $sourceKey,
            'effective_at' => now(),
            'balance_after' => $account->availableBalance() + $amount,
        ]);
    }

    private function seedWasteMaster(User $admin): void
    {
        WasteMasterMutationGuard::run(function () use ($admin): void {
            $plastic = WasteCategory::query()->updateOrCreate(
                ['code' => 'PLASTIK'],
                ['name' => 'Plastik', 'sort_order' => 1, 'is_active' => true],
            );
            $paper = WasteCategory::query()->updateOrCreate(
                ['code' => 'KERTAS'],
                ['name' => 'Kertas', 'sort_order' => 2, 'is_active' => true],
            );
            $unit = WasteUnit::query()->updateOrCreate(
                ['code' => 'KG'],
                [
                    'name' => 'Kilogram',
                    'symbol' => 'kg',
                    'classification' => WasteUnit::CLASSIFICATION_WEIGHT,
                    'conversion_factor_to_kg' => '1.000000',
                    'is_active' => true,
                ],
            );
            $mixed = WasteCondition::query()->updateOrCreate(
                ['code' => 'CAMPURAN'],
                ['name' => 'Campuran', 'description' => 'Material campuran yang sudah kering.', 'sort_order' => 1, 'is_active' => true],
            );
            $clean = WasteCondition::query()->updateOrCreate(
                ['code' => 'BERSIH'],
                ['name' => 'Bersih dan Kering', 'description' => 'Material bersih, kosong, dan kering.', 'sort_order' => 2, 'is_active' => true],
            );

            $definitions = [
                ['code' => 'PLASTIK-CAMPURAN', 'name' => 'Plastik Campuran', 'category' => $plastic, 'condition' => $mixed, 'price' => 500],
                ['code' => 'AQUA-GELAS', 'name' => 'Aqua Gelas', 'category' => $plastic, 'condition' => $clean, 'price' => 1500],
                ['code' => 'AQUA-BOTOL', 'name' => 'Aqua Botol', 'category' => $plastic, 'condition' => $clean, 'price' => 1500],
                ['code' => 'KARDUS', 'name' => 'Kardus', 'category' => $paper, 'condition' => $clean, 'price' => 1500],
            ];

            foreach ($definitions as $index => $definition) {
                $type = WasteType::query()->updateOrCreate(
                    ['code' => $definition['code']],
                    [
                        'waste_category_id' => $definition['category']->id,
                        'waste_unit_id' => $unit->id,
                        'name' => $definition['name'],
                        'education_description' => 'Diterima dalam kondisi '.$definition['condition']->name.'.',
                        'sort_order' => $index + 1,
                        'is_plastic' => $definition['category']->is($plastic),
                        'is_active' => true,
                    ],
                );

                DB::table('waste_type_conditions')->upsert(
                    [['waste_type_id' => $type->id, 'waste_condition_id' => $definition['condition']->id]],
                    ['waste_type_id', 'waste_condition_id'],
                );

                WastePrice::query()->firstOrCreate(
                    [
                        'waste_type_id' => $type->id,
                        'waste_condition_id' => $definition['condition']->id,
                        'effective_from' => '2026-01-01 00:00:00',
                    ],
                    [
                        'price' => $definition['price'],
                        'effective_to' => null,
                        'created_by' => $admin->id,
                        'rounding_version' => 'half_up_v1',
                    ],
                );
            }
        });
    }

    private function seedGroceryPackages(): void
    {
        $packages = [
            [
                'code' => 'PKT-SEMBAKO-A',
                'name' => 'Paket Sembako Hemat',
                'contents' => 'Beras 2 kg dan minyak goreng 1 liter',
                'value' => 30_000,
                'status' => 'aktif',
            ],
            [
                'code' => 'PKT-SEMBAKO-B',
                'name' => 'Paket Sembako Dapur',
                'contents' => 'Gula pasir 1 kg, minyak goreng 1 liter, dan mie instan 5 bungkus',
                'value' => 30_000,
                'status' => 'aktif',
            ],
            [
                'code' => 'PKT-SEMBAKO-C',
                'name' => 'Paket Sembako Keluarga',
                'contents' => 'Beras 5 kg, minyak goreng 1 liter, dan gula pasir 1 kg',
                'value' => 75_000,
                'status' => 'aktif',
            ],
        ];

        foreach ($packages as $package) {
            GroceryPackage::query()->updateOrCreate(
                ['code' => $package['code']],
                [
                    'name' => $package['name'],
                    'contents' => $package['contents'],
                    'value' => $package['value'],
                    'status' => $package['status'],
                ],
            );
        }
    }

    private function seedOperationalSettings(User $admin): void
    {
        $defaults = [
            'withdrawal_minimum_amount' => '10000',
            'queue_backlog_threshold' => '25',
            'backup_max_age_hours' => '24',
        ];

        foreach ($defaults as $key => $value) {
            OperationalSetting::query()->updateOrCreate(
                ['key' => $key],
                [
                    'value' => $value,
                    'value_type' => 'integer',
                    'group' => 'operations',
                    'updated_by' => $admin->id,
                ],
            );
        }
    }
}
