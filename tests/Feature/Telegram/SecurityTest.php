<?php

declare(strict_types=1);

use App\Domain\Deposits\Models\Deposit;
use App\Domain\Deposits\Services\DepositService;
use App\Domain\Ledger\Models\LedgerAccount;
use App\Domain\Ledger\Models\LedgerEntry;
use App\Domain\Pickups\Models\PickupRequest;
use App\Domain\Telegram\Models\TelegramChallenge;
use App\Domain\Telegram\Models\TelegramLink;
use App\Domain\Telegram\Services\TelegramAccess;
use App\Domain\Telegram\Services\TelegramLinkService;
use App\Domain\Telegram\Services\TelegramUi;
use App\Domain\WasteMaster\Models\WasteType;
use App\Filament\Pages\TelegramConnections;
use App\Livewire\Profile\TelegramSettings;
use App\Models\User;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Livewire\Features\SupportLockedProperties\CannotUpdateLockedPropertyException;
use Livewire\Livewire;
use Tests\Fixtures\WorkflowFixture;
use Tests\Support\TelegramHarness as Bot;

uses(RefreshDatabase::class);

beforeEach(function (): void {
    $this->seed(WorkflowFixture::class);
    Bot::configure();
    $this->citizen = User::where('username', 'warga')->firstOrFail();
    $this->officer = User::where('username', 'petugas')->firstOrFail();
    $this->admin = User::where('username', 'admin')->firstOrFail();
});

it('also enforces both one to one uniqueness constraints at database level', function (): void {
    $first = Bot::link($this->citizen, '10001');
    $other = User::where('username', 'bendahara')->firstOrFail();
    expect(fn () => TelegramLink::query()->create(['id' => (string) str()->uuid(), 'user_id' => $other->id, 'telegram_id' => '10001', 'chat_id' => '10001', 'account_fingerprint' => str_repeat('f', 64), 'generation' => (string) str()->uuid()]))->toThrow(UniqueConstraintViolationException::class);
    expect(fn () => TelegramLink::query()->create(['id' => (string) str()->uuid(), 'user_id' => $this->citizen->id, 'telegram_id' => '10002', 'chat_id' => '10002', 'account_fingerprint' => str_repeat('f', 64), 'generation' => (string) str()->uuid()]))->toThrow(UniqueConstraintViolationException::class);
    expect(TelegramLink::count())->toBe(1)->and($first->fresh()->user_id)->toBe($this->citizen->id);
});

it('does not trust the menu for role authorization', function (): void {
    $link = Bot::link($this->officer, '10002');
    Bot::text('10002', '/menu');
    app(TelegramUi::class)->reply('10002', $link, 'forged-menu-test', 'Menu sengaja salah untuk uji server', [['label' => 'Coba pembayaran', 'command' => 'service.queue', 'parameters' => ['kind' => 'cash']]]);
    Bot::click('10002', 'Coba pembayaran');
    expect(Bot::lastText('10002'))->toContain('Akses atau status sudah berubah');
    expect(LedgerEntry::count())->toBe(0);
});

it('lets a citizen request a pickup within the 7-day link window and after web renewal', function (): void {
    $link = Bot::link($this->citizen, '10001');
    $this->travel(8)->days();
    Bot::text('10001', '/menu');
    expect(Bot::lastText('10001'))->toContain('Masa berlaku tautan Telegram telah berakhir');
    app(TelegramLinkService::class)->renew($this->citizen, 'TelegramOnly#2026');
    Bot::text('10001', '/menu');
    Bot::click('10001', 'Jemput sampah');
    Bot::click('10001', 'Hari ini');
    Bot::click('10001', 'Gunakan alamat profil');
    Bot::click('10001', 'Aqua Botol');
    Bot::click('10001', 'Selesai pilih jenis');
    Bot::click('10001', 'Tinjau pengajuan');
    Bot::click('10001', 'Ya, kirim pengajuan');
    expect(PickupRequest::count())->toBe(1)->and(PickupRequest::firstOrFail()->customer_id)->toBe($this->citizen->id);
    expect($link->fresh()->generation)->toBe($link->generation);
    Bot::text('10001', '/menu');
    Bot::click('10001', 'Saldo');
    expect(Bot::lastText('10001'))->toContain('Saldo tersedia: Rp 0');
    expect(LedgerEntry::count())->toBe(0);
});

it('never re finalizes a draft that the web has already completed', function (): void {
    Bot::link($this->officer, '10002');
    Bot::text('10002', '/menu');
    Bot::click('10002', 'Catat setoran');
    $profile = $this->citizen->customerProfile;
    Bot::text('10002', $profile->customer_number);
    Bot::click('10002', $this->citizen->name.' · '.substr($profile->customer_number, 0, 4).'****'.substr($profile->customer_number, -2));
    Bot::click('10002', 'Aqua Botol');
    Bot::click('10002', 'Bersih dan Kering');
    Bot::text('10002', '1');
    $draft = Deposit::firstOrFail();
    $type = WasteType::where('code', 'AQUA-BOTOL')->firstOrFail();
    app(DepositService::class)->finalize($this->officer, $draft, (string) str()->uuid(), [['waste_type_id' => $type->id, 'condition_id' => $type->conditions()->firstOrFail()->id, 'weight_kg' => '2']]);
    Bot::click('10002', 'Data benar (catat setoran)');
    expect(LedgerEntry::count())->toBe(1)->and(LedgerAccount::firstOrFail()->availableBalance())->toBe(3000);
    expect(Bot::lastText('10002'))->toContain('3.000');
});

it('locks the web challenge identity and confirms only the current users pending candidate', function (): void {
    $this->citizen->forceFill(['password' => 'TelegramOnly#2026'])->save();
    $this->actingAs($this->citizen);
    $screen = Livewire::test(TelegramSettings::class)->set('password', 'TelegramOnly#2026')->call('begin')->assertHasNoErrors()->assertSet('password', '');
    $challenge = TelegramChallenge::firstOrFail();
    app(TelegramLinkService::class)->claim($challenge->token_hash, '10001', 'Telegram uji');
    $screen->call('approve')->assertHasNoErrors()->assertSee('Telegram sudah tertaut');
    expect(TelegramLink::where('user_id', $this->citizen->id)->value('telegram_id'))->toBe('10001');
    expect(fn () => $screen->set('challengeId', (string) str()->uuid()))->toThrow(CannotUpdateLockedPropertyException::class);
});

it('keeps the webhook outside cookie sessions without excluding other web routes from CSRF', function (): void {
    $webhook = app('router')->getRoutes()->getByName('telegram.webhook');
    expect($webhook->gatherMiddleware())->not->toContain('web');
    $settings = app('router')->getRoutes()->getByName('telegram.settings');
    expect($settings->gatherMiddleware())->toContain('web', 'auth', 'session.fresh:30');
    config()->set('telegram.enabled', false);
    $this->postJson('/telegram/webhook', ['update_id' => 1])->assertNotFound();
});

it('keeps all three roles usable within the 7-day link window and blocks expired links until renewed', function (): void {
    $staffLink = Bot::link($this->officer, '10002');
    $citizenLink = Bot::link($this->citizen, '10001');
    $treasurer = User::where('username', 'bendahara')->firstOrFail();
    $treasurerLink = Bot::link($treasurer, '10003');
    $this->travel(6)->days();
    expect(app(TelegramAccess::class)->actor($staffLink->fresh())->id)->toBe($this->officer->id);
    expect(app(TelegramAccess::class)->actor($citizenLink->fresh())->id)->toBe($this->citizen->id);
    expect(app(TelegramAccess::class)->actor($treasurerLink->fresh())->id)->toBe($treasurer->id);
    Bot::text('10002', '/menu');
    Bot::click('10002', 'Catat setoran');
    expect(Bot::lastText('10002'))->toContain('Ketik nama atau nomor nasabah');
    Bot::text('10003', '/menu');
    Bot::click('10003', 'Antrean pembayaran');
    expect(Bot::lastText('10003'))->toContain('Belum ada tugas pada pilihan ini');
    expect($staffLink->fresh()->generation)->toBe($staffLink->generation)
        ->and($treasurerLink->fresh()->generation)->toBe($treasurerLink->generation);
    $this->travel(2)->days();
    expect(fn () => app(TelegramAccess::class)->actor($staffLink->fresh()))->toThrow(AuthorizationException::class);
    expect(fn () => app(TelegramAccess::class)->actor($citizenLink->fresh()))->toThrow(AuthorizationException::class);
    expect(fn () => app(TelegramAccess::class)->actor($treasurerLink->fresh()))->toThrow(AuthorizationException::class);
});

it('lets only an authorized Admin revoke another users link with a password and audit reason', function (): void {
    Bot::link($this->citizen, '10001');
    $this->admin->forceFill(['password' => 'AdminTelegram#2026'])->save();
    $this->actingAs($this->officer);
    expect(TelegramConnections::canAccess())->toBeFalse();
    $this->actingAs($this->admin);
    expect(TelegramConnections::canAccess())->toBeTrue();
    app(TelegramLinkService::class)->revoke($this->admin, $this->citizen, 'AdminTelegram#2026', 'Pengguna melaporkan kehilangan akses Telegram.');
    expect(TelegramLink::count())->toBe(0);
    $this->assertDatabaseHas('audit_logs', ['action' => 'telegram.link.revoked', 'actor_id' => $this->admin->id]);
    Http::assertNothingSent();
});

it('records explicit announcement consent and old activate buttons cannot silently unsubscribe', function (): void {
    $link = Bot::link($this->citizen, '10001');
    Bot::text('10001', '/menu');
    Bot::click('10001', 'Notifikasi');
    $old = Bot::button('10001', 'Aktifkan Langganan pengumuman');
    Bot::click('10001', 'Aktifkan Langganan pengumuman');
    expect($link->fresh()->announcements)->toBeTrue();
    Bot::update('10001', ['callback' => $old, 'callback_id' => 'old-consent']);
    expect($link->fresh()->announcements)->toBeTrue();
    $this->assertDatabaseHas('audit_logs', ['action' => 'telegram.preferences.updated', 'actor_id' => $this->citizen->id]);
});

it('shows notification frequencies in Indonesian without silently enabling subscriptions', function (string $frequency, string $label): void {
    $link = Bot::link($this->citizen, '10001', ['summary_frequency' => $frequency]);
    Bot::text('10001', '/menu');
    Bot::click('10001', 'Notifikasi');

    expect(Bot::lastText('10001'))->toContain('Ringkasan tabungan: '.$label.'.', 'Pengingat maksimal sekali sehari.')
        ->not->toContain('weekly', 'daily', 'monthly')
        ->and($link->fresh()->announcements)->toBeFalse()
        ->and($link->fresh()->summaries)->toBeFalse()
        ->and($link->fresh()->summary_frequency)->toBe($frequency);
})->with([['daily', 'harian'], ['weekly', 'mingguan'], ['monthly', 'bulanan']]);
