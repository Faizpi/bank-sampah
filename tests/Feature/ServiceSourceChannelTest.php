<?php

declare(strict_types=1);

use App\Domain\Groceries\Models\GroceryPackage;
use App\Domain\Groceries\Models\GroceryRedemption;
use App\Domain\Groceries\Services\GroceryService;
use App\Domain\Ledger\Models\LedgerAccount;
use App\Domain\Ledger\Models\LedgerEntry;
use App\Domain\Payouts\Models\SandboxPayout;
use App\Domain\Payouts\Services\PayoutService;
use App\Domain\Pickups\Models\PickupRequest;
use App\Domain\Pickups\Services\PickupService;
use App\Domain\Reports\Enums\ReportType;
use App\Domain\Reports\Services\ReportExportService;
use App\Domain\WasteMaster\Models\WasteType;
use App\Domain\Withdrawals\Models\WithdrawalRequest;
use App\Domain\Withdrawals\Services\WithdrawalService;
use App\Livewire\Citizen\GroceryRequestForm;
use App\Livewire\Citizen\PayoutForm;
use App\Livewire\Citizen\PickupRequestForm;
use App\Livewire\Citizen\WithdrawalRequestForm;
use App\Models\User;
use App\Support\SourceChannel;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Livewire\Livewire;
use Tests\Fixtures\WorkflowFixture;
use Tests\Support\TelegramHarness as Bot;

uses(RefreshDatabase::class);

beforeEach(function (): void {
    $this->seed(WorkflowFixture::class);
    Bot::configure();
    config()->set('payouts.enabled', true);
    config()->set('payouts.preview_only', false);
    config()->set('payouts.database', ':memory:');
    config()->set('payouts.secret_key', 'xnd_development_test_secret_key_12345');
    config()->set('payouts.webhook_token', 'webhook-token-test-1234567890');
    config()->set('payouts.routing.dana', 'ID_DANA');
    config()->set('payouts.test_recipient_address', [
        'country' => 'ID', 'street_line_1' => 'Jl. Uji No. 1', 'city' => 'Serang',
        'province_state' => 'Banten', 'postal_code' => '42163',
    ]);

    $this->citizen = User::where('username', 'warga')->firstOrFail();
    $this->admin = User::where('username', 'admin')->firstOrFail();
    $this->treasurer = User::where('username', 'bendahara')->firstOrFail();

    $account = LedgerAccount::query()->firstOrCreate(
        ['user_id' => $this->citizen->id],
        ['status' => 'aktif', 'currency' => 'IDR'],
    );
    LedgerEntry::query()->create([
        'entry_number' => 'LED-TEST-'.Str::upper(Str::random(8)),
        'ledger_account_id' => $account->id,
        'direction' => LedgerEntry::DIRECTION_IN,
        'kind' => LedgerEntry::KIND_DEPOSIT,
        'amount' => 500_000,
        'source_type' => User::class,
        'source_id' => $this->citizen->id,
        'source_key' => 'seed-channel-test:'.Str::uuid(),
        'effective_at' => now(),
        'balance_after' => 500_000,
    ]);
});

it('records web source_channel for all four citizen request types submitted via website', function (): void {
    $this->actingAs($this->citizen);
    $areaId = (string) app(WithdrawalService::class)->availableAreasFor($this->citizen)->firstOrFail()->id;
    $typeId = (string) WasteType::query()->where('is_active', true)->firstOrFail()->id;
    $packageId = (string) app(GroceryService::class)->activePackages($this->citizen)->firstOrFail()->id;

    Livewire::test(WithdrawalRequestForm::class)
        ->call('chooseCash')
        ->set('amount', '25000')
        ->set('pickupLocation', 'Balai Desa Sindangheula')
        ->set('pickupDate', today()->addDay()->toDateString())
        ->set('serviceAreaId', $areaId)
        ->call('submit')
        ->assertHasNoErrors();

    Livewire::test(PayoutForm::class)
        ->set('channel', 'dana')
        ->set('recipientName', 'Siti Aminah')
        ->set('accountNumber', '081234567890')
        ->set('amount', '20000')
        ->set('serviceAreaId', $areaId)
        ->call('review')
        ->call('submit')
        ->assertHasNoErrors();

    Livewire::test(PickupRequestForm::class)
        ->set('serviceAreaId', $areaId)
        ->set('selectedDate', today()->addDay()->toDateString())
        ->set('address', 'Kp. Benoa RT 001 Sindangheula')
        ->set('items', [['waste_type_id' => $typeId, 'estimated_weight_kg' => '2', 'estimated_quantity' => '1']])
        ->call('submit')
        ->assertHasNoErrors();

    Livewire::test(GroceryRequestForm::class)
        ->set('packageId', $packageId)
        ->set('serviceAreaId', $areaId)
        ->call('submit')
        ->assertHasNoErrors();

    expect(WithdrawalRequest::latest('id')->firstOrFail()->source_channel)->toBe(SourceChannel::WEB)
        ->and(SandboxPayout::latest('id')->firstOrFail()->source_channel)->toBe(SourceChannel::WEB)
        ->and(PickupRequest::latest('id')->firstOrFail()->source_channel)->toBe(SourceChannel::WEB)
        ->and(GroceryRedemption::latest('id')->firstOrFail()->source_channel)->toBe(SourceChannel::WEB);
});

it('records telegram source_channel for requests submitted via Telegram bot and exports it', function (): void {
    Bot::link($this->citizen, '10099');

    // Cash withdrawal via Telegram
    Bot::text('10099', '/menu');
    Bot::click('10099', 'Cairkan saldo');
    Bot::click('10099', 'Tunai');
    Bot::text('10099', '15000');
    Bot::click('10099', 'Besok');
    Bot::text('10099', 'Balai Desa Sindangheula');
    Bot::click('10099', 'Ya, kirim pengajuan');

    // Digital payout via Telegram
    Bot::text('10099', '/menu');
    Bot::click('10099', 'Cairkan saldo');
    Bot::click('10099', 'Digital (simulasi)');
    Bot::click('10099', 'DANA (simulasi)');
    Bot::text('10099', 'Budi Santoso');
    Bot::text('10099', '081234567891');
    Bot::text('10099', '15000');
    Bot::click('10099', 'Konfirmasi pencairan simulasi');

    // Grocery redemption via Telegram
    Bot::text('10099', '/menu');
    Bot::click('10099', 'Tukar sembako');
    $pkg = app(GroceryService::class)->activePackages($this->citizen)->firstOrFail();
    Bot::click('10099', $pkg->name.' · '.\App\Domain\Telegram\Services\BotInput::rupiah($pkg->value));
    Bot::click('10099', 'Ya, kirim pengajuan');

    $withdrawal = WithdrawalRequest::latest('id')->firstOrFail();
    $payout = SandboxPayout::latest('id')->firstOrFail();
    $grocery = GroceryRedemption::latest('id')->firstOrFail();

    expect($withdrawal->source_channel)->toBe(SourceChannel::TELEGRAM)
        ->and($payout->source_channel)->toBe(SourceChannel::TELEGRAM)
        ->and($grocery->source_channel)->toBe(SourceChannel::TELEGRAM);

    // Immutability check on source_channel
    expect(fn () => $withdrawal->forceFill(['source_channel' => SourceChannel::WEB])->save())->toThrow(LogicException::class);
    expect(fn () => $payout->forceFill(['source_channel' => SourceChannel::WEB])->save())->toThrow(LogicException::class);

    // CSV export includes Asal kanal
    $response = $this->actingAs($this->admin)->get(route('payout.report', [
        'start' => today()->subDay()->toDateString(),
        'end' => today()->toDateString(),
    ]));
    $response->assertOk();
    $csv = $response->streamedContent();
    expect($csv)->toContain('Asal kanal', 'Bot Telegram');

    // ReportExportService includes Asal Kanal
    $export = app(ReportExportService::class)->export(
        $this->admin,
        ReportType::DigitalPayouts->value,
        ['start' => today()->subDay()->toDateString(), 'end' => today()->addDay()->toDateString()],
        'csv',
    );
    $content = \Illuminate\Support\Facades\Storage::disk('media_private')->get((string) $export->path);
    expect($content)->toContain('Asal Kanal', 'Bot Telegram');
});
