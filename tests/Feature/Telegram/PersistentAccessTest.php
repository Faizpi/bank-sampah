<?php

declare(strict_types=1);

use App\Domain\Deposits\Models\Deposit;
use App\Domain\Identity\Enums\UserStatus;
use App\Domain\Identity\Models\StaffServiceArea;
use App\Domain\Ledger\Models\LedgerEntry;
use App\Domain\Pickups\Models\PickupRequest;
use App\Domain\Telegram\Models\TelegramLink;
use App\Domain\Telegram\Models\TelegramOutbox;
use App\Domain\Telegram\Services\SendTelegramOutbox;
use App\Domain\Telegram\Services\TelegramAccess;
use App\Domain\Telegram\Services\TelegramLinkService;
use App\Domain\Telegram\Services\TelegramUi;
use App\Livewire\Profile\TelegramSettings;
use App\Models\User;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;
use Tests\Fixtures\WorkflowFixture;
use Tests\Support\TelegramHarness as Bot;

uses(RefreshDatabase::class);

beforeEach(function (): void {
    $this->seed(WorkflowFixture::class);
    Bot::configure();
    $this->citizen = User::where('username', 'warga')->firstOrFail();
    $this->officer = User::where('username', 'petugas')->firstOrFail();
    $this->link = Bot::link($this->citizen, '10001');
});

it('grants a 7-day renewable link and rejects access once expired', function (): void {
    expect($this->link->authorized_until)->not->toBeNull();
    expect($this->link->isExpired())->toBeFalse();

    $this->travel(6)->days();
    Bot::text('10001', '/menu');
    expect(Bot::lastText('10001'))->toContain($this->citizen->name);

    $this->travel(2)->days();
    expect($this->link->fresh()->isExpired())->toBeTrue();
    expect(fn () => app(TelegramAccess::class)->actor($this->link))->toThrow(AuthorizationException::class);

    Bot::text('10001', '/menu');
    expect(Bot::lastText('10001'))->toContain('Masa berlaku tautan Telegram telah berakhir');
});

it('cancels queued private outbox messages when a link expires', function (): void {
    $msg = app(TelegramUi::class)->queue('10001', $this->link, 'test-expiry-outbox', ['kind' => 'text', 'text' => 'Rahasia'], 'transaction_notifications');
    $this->travel(8)->days();

    app(SendTelegramOutbox::class)->send(5, '10001');

    expect($msg->fresh()->status)->toBe('cancelled');
});

it('allows renewing an active or expired link for 7 more days from web without unlinking', function (): void {
    $this->travel(8)->days();
    expect($this->link->fresh()->isExpired())->toBeTrue();

    $this->actingAs($this->citizen);
    Livewire::test(TelegramSettings::class)
        ->assertSee('Masa berlaku tautan 7 hari telah berakhir')
        ->assertSee('Perpanjang 7 hari')
        ->set('password', 'TelegramOnly#2026')
        ->call('renew')
        ->assertHasNoErrors();

    $fresh = $this->link->fresh();
    expect($fresh->isExpired())->toBeFalse()
        ->and($fresh->id)->toBe($this->link->id)
        ->and($fresh->telegram_id)->toBe('10001');

    Bot::text('10001', '/menu');
    expect(Bot::lastText('10001'))->toContain($this->citizen->name);
});

it('allows expired conversation buttons to be replaced through the bot within the 7-day link window', function (): void {
    Bot::text('10001', '/menu');
    Bot::click('10001', 'Jemput sampah');
    $old = Bot::button('10001', 'Hari ini');
    $this->travel(20)->minutes();

    Bot::update('10001', ['callback' => $old, 'callback_id' => 'expired-button']);
    expect(PickupRequest::count())->toBe(0);
    Bot::text('10001', '/menu');
    Bot::click('10001', 'Jemput sampah');
    Bot::click('10001', 'Hari ini');
    expect(Bot::lastText('10001'))->toContain('alamat');
    expect(TelegramLink::whereKey($this->link->id)->exists())->toBeTrue();
});

it('explains unlinking for keluar while showing link validity deadline', function (): void {
    $generation = $this->link->generation;
    Bot::text('10001', '/keluar');
    expect(Bot::lastText('10001'))->toContain('Putuskan Telegram', 'WIB');
    Bot::text('10001', '/menu');
    Bot::click('10001', 'Jemput sampah');
    expect(Bot::lastText('10001'))->toContain('Pilih tanggal');
    expect($this->link->fresh()->generation)->toBe($generation);
});

it('rejects revoked links even when a stale link model is supplied', function (): void {
    app(TelegramLinkService::class)->revoke($this->citizen, $this->citizen, 'TelegramOnly#2026');
    expect(fn () => app(TelegramAccess::class)->actor($this->link))->toThrow(AuthorizationException::class);
    Bot::text('10001', '/menu');
    expect(Bot::lastText('10001'))->not->toContain($this->citizen->name);
});

it('rejects a stale link generation after an explicit account verification', function (): void {
    $old = $this->link;
    $next = Bot::link($this->citizen, '10001');
    expect(fn () => app(TelegramAccess::class)->actor($old))->toThrow(AuthorizationException::class);
    expect(app(TelegramAccess::class)->actor($next)->id)->toBe($this->citizen->id);
});

it('does not let an active link bypass an inactive account', function (): void {
    $this->citizen->forceFill(['status' => UserStatus::Inactive])->save();
    expect(fn () => app(TelegramAccess::class)->actor($this->link))->toThrow(AuthorizationException::class);
    Bot::text('10001', '/menu');
    expect(Bot::lastText('10001'))->not->toContain($this->citizen->name);
});

it('does not let a linked officer use an expired service area assignment', function (): void {
    Bot::link($this->officer, '10002');
    $this->travel(2)->days();
    Bot::text('10002', '/menu');
    expect(Bot::lastText('10002'))->toContain('Wilayah:');
    Bot::click('10002', 'Catat setoran');
    Bot::text('10002', $this->citizen->customerProfile->customer_number);
    $button = Bot::button('10002', $this->citizen->name.' · '.substr($this->citizen->customerProfile->customer_number, 0, 4).'****'.substr($this->citizen->customerProfile->customer_number, -2));
    StaffServiceArea::where('staff_profile_user_id', $this->officer->id)->update(['active_to' => today()->subDay()->toDateString()]);
    Bot::update('10002', ['callback' => $button, 'callback_id' => 'revoked-area']);
    expect(Deposit::count())->toBe(0)->and(LedgerEntry::count())->toBe(0);
    expect(Bot::lastText('10002'))->toContain('Akses atau status sudah berubah');
});

it('shows 7-day validity deadline and renewal button on profile', function (): void {
    $this->actingAs($this->citizen);
    Livewire::test(TelegramSettings::class)
        ->assertSee('maksimal 7 hari')
        ->assertSee('Perpanjang 7 hari')
        ->assertDontSee('Terhubung tanpa batas waktu')
        ->assertDontSee('Verifikasi ulang akun');

    $this->citizen->forceFill(['password' => 'ChangedOnly#2026'])->save();
    Livewire::test(TelegramSettings::class)
        ->assertSee('Data keamanan akun berubah')
        ->assertSee('Verifikasi ulang akun');
});
