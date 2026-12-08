<?php

declare(strict_types=1);

use App\Domain\Groceries\Models\GroceryPackage;
use App\Domain\Identity\Models\CustomerProfile;
use App\Domain\Ledger\Models\LedgerAccount;
use App\Models\User;
use Database\Seeders\FieldTestingSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;

uses(RefreshDatabase::class);

it('seeds 20 test citizens with Rp150.000 balance, faizbintang, staff roles, waste master, grocery packages, and settings', function (): void {
    $this->seed(FieldTestingSeeder::class);

    expect(User::count())->toBe(24)
        ->and(User::where('role', 'warga')->count())->toBe(21)
        ->and(User::where('role', 'petugas')->count())->toBe(1)
        ->and(User::where('role', 'bendahara')->count())->toBe(1)
        ->and(User::where('role', 'admin')->count())->toBe(1)
        ->and(DB::table('dusun')->count())->toBe(1)
        ->and(DB::table('rw')->count())->toBe(5)
        ->and(DB::table('rt')->count())->toBe(19)
        ->and(DB::table('service_areas')->count())->toBe(1)
        ->and(DB::table('service_area_rt')->count())->toBe(19)
        ->and(DB::table('waste_types')->count())->toBe(4)
        ->and(DB::table('waste_prices')->count())->toBe(4)
        ->and(GroceryPackage::where('status', 'aktif')->count())->toBe(3)
        ->and(DB::table('settings')->where('key', 'withdrawal_minimum_amount')->value('value'))->toBe('10000');

    foreach (['admin', 'petugas', 'bendahara', 'faizbintang', 'w01', 'w10', 'w20'] as $username) {
        $user = User::where('username', $username)->first();
        expect($user)->not->toBeNull()
            ->and(Hash::check('banten123', $user->password))->toBeTrue();
    }

    $faiz = User::where('username', 'faizbintang')->firstOrFail();
    expect($faiz->name)->toBe('Faiz Bintang')
        ->and($faiz->phone)->toBe('6287871656326')
        ->and(LedgerAccount::where('user_id', $faiz->id)->firstOrFail()->availableBalance())->toBe(150_000);

    foreach (range(1, 20) as $n) {
        $citizen = User::where('username', sprintf('w%02d', $n))->firstOrFail();
        $profile = CustomerProfile::where('user_id', $citizen->id)->firstOrFail();
        $account = LedgerAccount::where('user_id', $citizen->id)->firstOrFail();

        expect($citizen->name)->toBe('Warga '.$n)
            ->and($profile->address)->not->toBeEmpty()
            ->and($profile->qr_token_hash)->not->toBeNull()
            ->and($profile->qr_token_encrypted)->not->toBeNull()
            ->and($account->availableBalance())->toBe(150_000);
    }
});

it('is idempotent when re-run without duplicating opening balances', function (): void {
    $this->seed(FieldTestingSeeder::class);
    $this->seed(FieldTestingSeeder::class);

    $citizen = User::where('username', 'w01')->firstOrFail();
    expect(LedgerAccount::where('user_id', $citizen->id)->firstOrFail()->availableBalance())->toBe(150_000)
        ->and(User::count())->toBe(24);
});
