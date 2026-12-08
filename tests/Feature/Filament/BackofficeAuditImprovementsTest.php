<?php

declare(strict_types=1);

use App\Domain\Deposits\Services\DepositService;
use App\Domain\WasteMaster\Models\WasteType;
use App\Domain\Withdrawals\Services\WithdrawalService;
use App\Filament\Pages\Directory;
use App\Filament\Pages\OperationsDashboard;
use App\Filament\Pages\Regions;
use App\Filament\Pages\WasteCatalog;
use App\Filament\Resources\Identity\Models\Customers\CustomerResource;
use App\Filament\Resources\Identity\Models\Customers\Pages\ManageCustomers;
use App\Filament\Resources\Identity\Models\Users\Pages\ManageUsers;
use App\Models\User;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\Fixtures\WorkflowFixture;

uses(RefreshDatabase::class);

beforeEach(function (): void {
    $this->seed(WorkflowFixture::class);
    $this->admin = User::where('username', 'admin')->firstOrFail();
    $this->officer = User::where('username', 'petugas')->firstOrFail();
    $this->citizen = User::where('username', 'warga')->firstOrFail();
    $this->type = WasteType::where('code', 'AQUA-BOTOL')->firstOrFail();
    Filament::setCurrentPanel(Filament::getPanel('backoffice'));
});

it('creates an active citizen account with customer number, qr token, and ledger account from Pengguna', function (): void {
    $this->actingAs($this->admin);

    Livewire::test(ManageUsers::class)
        ->callAction('create', data: [
            'name' => 'Budi Santoso',
            'username' => 'budi.santoso',
            'phone' => '081233445566',
            'email' => 'budi@example.test',
            'password' => 'PasswordOnly#2026',
            'password_confirmation' => 'PasswordOnly#2026',
            'role' => 'warga',
            'rt_id' => $this->citizen->customerProfile->rt_id,
            'address' => 'Kp. Sindangheula RT 01/RW 01 No. 25',
        ])
        ->assertHasNoErrors();

    $created = User::query()->where('username', 'budi.santoso')->with(['customerProfile', 'ledgerAccount'])->firstOrFail();

    expect($created->role->value)->toBe('warga')
        ->and($created->status->value)->toBe('aktif')
        ->and($created->verified_by)->toBe($this->admin->id)
        ->and($created->customerProfile)->not->toBeNull()
        ->and($created->customerProfile->customer_number)->toStartWith('CST-')
        ->and($created->customerProfile->qr_token_hash)->not->toBeNull()
        ->and($created->customerProfile->qr_token_encrypted)->not->toBeNull()
        ->and($created->customerProfile->joined_at)->not->toBeNull()
        ->and($created->ledgerAccount)->not->toBeNull();
});

it('displays available balance, held balance, total incoming, and total outgoing in Nasabah table and detail view', function (): void {
    $items = [[
        'waste_type_id' => $this->type->id,
        'condition_id' => $this->type->conditions()->firstOrFail()->id,
        'weight_kg' => '10.000',
    ]];
    $deposits = app(DepositService::class);
    $deposit = $deposits->finalize($this->officer, $deposits->createDraft($this->officer, $this->citizen), (string) str()->uuid(), $items);
    $depositValue = $deposit->effectiveTotalValue();

    app(WithdrawalService::class)->request($this->citizen, [
        'amount' => 10000,
        'pickup_location' => 'Loket Desa',
        'pickup_date' => today()->toDateString(),
    ], (string) str()->uuid());

    $this->actingAs($this->admin);

    $available = $depositValue - 10000;
    $rupiah = static fn (int $amount): string => 'Rp '.number_format($amount, 0, ',', '.');

    Livewire::test(ManageCustomers::class)
        ->assertOk()
        ->assertCanSeeTableRecords([$this->citizen])
        ->assertSee(number_format($available, 0, ',', '.'))
        ->assertSee('10.000')
        ->mountTableAction('view', $this->citizen)
        ->assertTableActionDataSet([
            'available_balance_label' => $rupiah($available),
            'held_balance_label' => $rupiah(10000),
            'incoming_balance_label' => $rupiah($depositValue),
            'outgoing_balance_label' => $rupiah(0),
        ]);
});

it('points consolidated hub sidebar links directly to their first permitted working page', function (): void {
    $this->actingAs($this->admin);

    expect(Directory::getNavigationUrl())->toBe(CustomerResource::getUrl('index'))
        ->and(Regions::getNavigationUrl())->toContain('/backoffice/customers-regions/models/service-areas')
        ->and(WasteCatalog::getNavigationUrl())->toContain('/backoffice/waste-master/models/waste-categories')
        ->and(OperationsDashboard::getNavigationUrl())->toContain('/backoffice/technical-health-page');
});
