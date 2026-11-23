<?php

declare(strict_types=1);

namespace App\Livewire\Officer;

use App\Authorization\PermissionChecker;
use App\Domain\Deposits\Data\DepositItemInput;
use App\Domain\Deposits\Models\Deposit;
use App\Domain\Deposits\Models\DepositItem;
use App\Domain\Deposits\Services\DepositService;
use App\Domain\Identity\Queries\VisibleUsers;
use App\Domain\MobileServices\Enums\MobileServiceStatus;
use App\Domain\MobileServices\Models\MobileService;
use App\Domain\WasteMaster\Models\WasteCondition;
use App\Domain\WasteMaster\Models\WasteType;
use App\Domain\WasteMaster\Services\ResolveWastePrice;
use App\Livewire\Concerns\InteractsWithMediaPicker;
use App\Models\User;
use App\Support\LocalInput;
use Illuminate\Contracts\View\View;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Collection;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Locked;
use Livewire\Component;
use Livewire\WithFileUploads;
use Throwable;

#[Layout('layouts.officer')]
final class DepositForm extends Component
{
    use InteractsWithMediaPicker;
    use WithFileUploads;

    #[Locked]
    public int $depositCustomerId;

    #[Locked]
    public ?int $mobileServiceId = null;

    #[Locked]
    public ?Deposit $draft = null;

    /** @var list<array{waste_type_id: int|string, condition_id: int|string, weight_kg: string}> */
    public array $items = [];

    #[Locked]
    public string $idempotencyKey = '';

    public ?UploadedFile $evidence = null;

    public bool $finalizationReviewOpen = false;

    public function mount(int|string $customerId, PermissionChecker $permissions): void
    {
        /** @var User|null $actor */
        $actor = auth()->user();
        abort_unless($actor instanceof User && $permissions->allows($actor, 'deposit.create'), 403);

        $customerId = (string) $customerId;
        $visibleCustomers = app(VisibleUsers::class)->queryFor($actor)->where('role', 'warga');
        $customerNumbers = [$customerId];
        if (preg_match('/^CST-([0-9]{8})$/', $customerId, $matches) === 1 && (int) $matches[1] > 0) {
            $numeric = (int) $matches[1];
            $customerNumbers[] = 'CST-UJI-'.str_pad((string) $numeric, 4, '0', STR_PAD_LEFT);
            $customerNumbers[] = 'SH-'.$numeric;
            $customerNumbers[] = 'SH-'.str_pad((string) $numeric, 4, '0', STR_PAD_LEFT);
        }
        $customer = ctype_digit($customerId)
            ? $visibleCustomers->whereKey((int) $customerId)->first()
            : $visibleCustomers->whereHas('customerProfile', static fn ($profile) => $profile->whereIn('customer_number', array_values(array_unique($customerNumbers))))->first();
        abort_unless($customer instanceof User, 404);
        $resolvedCustomerId = (int) $customer->id;

        $draftNumber = request()->query('draftNumber');
        $legacyDraftId = request()->query('draftId');
        if ($draftNumber !== null || $legacyDraftId !== null) {
            $draftQuery = Deposit::query()
                ->with('items')
                ->where('staff_id', $actor->id)
                ->where('customer_id', $resolvedCustomerId)
                ->where('status', Deposit::STATUS_DRAFT);
            if (is_string($draftNumber) && $draftNumber !== '') {
                $draft = $draftQuery->where('deposit_number', $draftNumber)->first();
            } else {
                $draftIdValue = filter_var($legacyDraftId, FILTER_VALIDATE_INT);
                abort_unless(is_int($draftIdValue) && $draftIdValue > 0, 404);
                $draft = $draftQuery->whereKey($draftIdValue)->first();
            }
            abort_unless($draft instanceof Deposit, 404);

            $this->draft = $draft;
            $this->depositCustomerId = $draft->customer_id;
            $this->mobileServiceId = $draft->mobile_service_id;
            $this->items = $draft->items->map(static fn (DepositItem $item): array => [
                'waste_type_id' => $item->waste_type_id,
                'condition_id' => $item->waste_condition_id,
                'weight_kg' => (string) $item->weight_kg,
            ])->values()->all();
            $this->idempotencyKey = (string) str()->uuid();

            return;
        }

        $this->depositCustomerId = $resolvedCustomerId;
        $requestedMobileServiceNumber = request()->query('mobileServiceNumber');
        $requestedMobileServiceId = request()->integer('mobileServiceId') ?: null;
        if (is_string($requestedMobileServiceNumber) && $requestedMobileServiceNumber !== '') {
            $requestedService = MobileService::query()->where('service_number', $requestedMobileServiceNumber)
                ->whereHas('staff', static fn ($staff) => $staff->whereKey($actor->id))->first();
            abort_unless($requestedService instanceof MobileService, 404);
            $requestedMobileServiceId = (int) $requestedService->id;
        }
        if ($requestedMobileServiceId !== null) {
            abort_unless($permissions->allows($actor, 'mobile-service.operate'), 404);
            $this->mobileServiceId = $this->activeAssignedMobileService($actor, $requestedMobileServiceId)->id;
        }
        $this->idempotencyKey = (string) str()->uuid();
    }

    public function startNewDeposit(): void
    {
        if (! $this->draft?->isFinal()) {
            return;
        }

        $this->draft = null;
        $this->items = [];
        $this->evidence = null;
        $this->finalizationReviewOpen = false;
        $this->idempotencyKey = (string) str()->uuid();
        $this->resetValidation();
        session()->forget('success');
    }

    public function addItem(): void
    {
        $this->items[] = ['waste_type_id' => '', 'condition_id' => '', 'weight_kg' => ''];
    }

    public function removeItem(int $index): void
    {
        unset($this->items[$index]);
        $this->items = array_values($this->items);
        $this->resetValidation('items');
    }

    public function updatedItems(mixed $value, ?string $key): void
    {
        if ($key === null) {
            return;
        }

        if (preg_match('/^(\d+)\.weight_kg$/', $key, $matches) === 1 && isset($this->items[(int) $matches[1]]) && is_string($value)) {
            $this->items[(int) $matches[1]]['weight_kg'] = LocalInput::decimal($value);
        }

        if (preg_match('/^(\d+)\.waste_type_id$/', $key, $matches) === 1) {
            $index = (int) $matches[1];
            if (isset($this->items[$index])) {
                $this->items[$index]['condition_id'] = '';
                $this->resetValidation('items.'.$index.'.condition_id');
            }
        }

        $field = 'items.'.$key;
        $rules = $this->itemRules();
        $ruleKey = preg_replace('/\.\d+\./', '.*.', $field);

        if (is_string($ruleKey) && isset($rules[$ruleKey])) {
            $this->validateOnly($field, [$field => $rules[$ruleKey]], $this->itemMessages());
        }
    }

    public function clearEvidence(): void
    {
        $this->clearMediaPickerUpload('evidence');
    }

    /** @return list<array{name: string, size: int, mimeType: string, previewUrl: string}> */
    public function confirmEvidenceUpload(): array
    {
        return $this->confirmMediaPickerUpload(
            'evidence',
            ['nullable', 'file', 'max:5120', 'mimes:jpg,jpeg,png,webp,pdf'],
            ['evidence.required' => 'Unggah bukti transaksi sebelum melanjutkan.'],
        );
    }

    public function saveDraft(DepositService $service): void
    {
        $this->validateItems();
        /** @var User $actor */
        $actor = auth()->user();
        /** @var User $customer */
        $customer = User::query()->findOrFail($this->depositCustomerId);
        $this->draft ??= $service->createDraft($actor, $customer, $this->mobileServiceId === null ? 'langsung' : 'keliling', null, $this->mobileServiceId === null ? null : MobileService::query()->findOrFail($this->mobileServiceId));
        $service->replaceDraftItems($actor, $this->draft, array_map(static fn (array $item): DepositItemInput => DepositItemInput::fromArray($item), $this->items));
        $this->draft = $this->draft->fresh('items');
        session()->flash('success', 'Draf setoran tersimpan.');
    }

    public function reviewFinalization(): void
    {
        $this->validateItems();
        $this->validate([
            'evidence' => ['nullable', 'file', 'max:5120', 'mimes:jpg,jpeg,png,webp,pdf'],
        ]);
        $this->finalizationReviewOpen = true;
    }

    public function cancelFinalizationReview(): void
    {
        $this->finalizationReviewOpen = false;
    }

    public function finalize(DepositService $service): void
    {
        if ($this->draft !== null && ! $this->draft->isDraft()) {
            return;
        }

        $this->validateItems();
        $this->validate([
            'evidence' => ['nullable', 'file', 'max:5120', 'mimes:jpg,jpeg,png,webp,pdf'],
        ]);
        /** @var User $actor */
        $actor = auth()->user();
        /** @var User $customer */
        $customer = User::query()->findOrFail($this->depositCustomerId);
        $this->draft ??= $service->createDraft($actor, $customer, $this->mobileServiceId === null ? 'langsung' : 'keliling', null, $this->mobileServiceId === null ? null : MobileService::query()->findOrFail($this->mobileServiceId));
        $mobileService = $this->mobileServiceId === null ? null : MobileService::query()->findOrFail($this->mobileServiceId);
        $draftId = $this->draft->id;

        try {
            $this->draft = $service->finalize($actor, $this->draft, $this->idempotencyKey, $this->items, $this->evidence, $mobileService);
        } catch (Throwable $exception) {
            $durableDraft = Deposit::query()->find($draftId);
            if (! $durableDraft instanceof Deposit || $durableDraft->isDraft()) {
                throw $exception;
            }

            $this->draft = $durableDraft->fresh('items');
            $this->evidence = null;
            $this->finalizationReviewOpen = false;
            session()->flash('success', 'Setoran berhasil dicatat.');

            return;
        }

        $this->evidence = null;
        $this->finalizationReviewOpen = false;
        session()->flash('success', 'Setoran berhasil dicatat.');
    }

    /** @return array<string, list<string|\Closure>> */
    private function itemRules(): array
    {
        return [
            'items' => ['required', 'array', 'min:1'],
            'items.*.waste_type_id' => ['required', 'integer', 'min:1'],
            'items.*.condition_id' => [
                'required',
                'integer',
                'min:1',
                function (string $attribute, mixed $value, \Closure $fail): void {
                    $index = (int) explode('.', $attribute)[1];
                    $typeId = $this->items[$index]['waste_type_id'] ?? null;
                    $valid = WasteType::query()
                        ->whereKey($typeId)
                        ->where('is_active', true)
                        ->whereHas('conditions', static fn ($query) => $query->whereKey($value)->where('is_active', true))
                        ->exists();

                    if (! $valid) {
                        $fail('Kondisi sampah tidak tersedia untuk jenis yang dipilih.');
                    }
                },
            ],
            'items.*.weight_kg' => ['required', 'numeric', 'gt:0', 'max:'.(string) config('app.deposit_max_item_weight_kg'), 'regex:/^\\d+(?:\\.\\d{1,3})?$/'],
        ];
    }

    /** @return array<string, string> */
    private function itemMessages(): array
    {
        return [
            'items.required' => 'Tambahkan minimal satu item setoran.',
            'items.min' => 'Tambahkan minimal satu item setoran.',
            'items.*.waste_type_id.required' => 'Jenis sampah wajib dipilih.',
            'items.*.condition_id.required' => 'Kondisi sampah wajib dipilih.',
            'items.*.weight_kg.required' => 'Berat wajib diisi.',
            'items.*.weight_kg.numeric' => 'Berat harus berupa angka.',
            'items.*.weight_kg.gt' => 'Berat harus lebih dari 0 kg.',
            'items.*.weight_kg.regex' => 'Berat maksimal tiga angka desimal.',
        ];
    }

    private function validateItems(): void
    {
        foreach ($this->items as &$item) {
            LocalInput::field($item, 'weight_kg', 'decimal');
        }
        unset($item);
        $this->validate($this->itemRules(), $this->itemMessages());
    }

    public function render(): View
    {
        /** @var User $scopeActor */
        $scopeActor = auth()->user();
        $customer = app(VisibleUsers::class)->queryFor($scopeActor)->where('role', 'warga')->with('customerProfile')->findOrFail($this->depositCustomerId);
        /** @var User $actor */
        $actor = auth()->user();
        $mobileService = $this->mobileServiceId === null
            ? null
            : ($this->draft instanceof Deposit
                ? $this->ownedDraftMobileService($actor, $this->mobileServiceId)
                : $this->activeAssignedMobileService($actor, $this->mobileServiceId));
        $mobileService?->loadMissing('wasteTypes');
        $types = $mobileService === null
            ? WasteType::query()->with(['conditions' => static fn ($query) => $query->where('is_active', true)->orderBy('sort_order')])->where('is_active', true)->whereHas('category', static fn ($query) => $query->where('is_active', true))->orderBy('name')->get()
            : $mobileService->wasteTypes->filter(static fn (WasteType $type): bool => $type->is_active && $type->category()->where('is_active', true)->exists())->load(['conditions' => static fn ($query) => $query->where('is_active', true)->orderBy('sort_order')])->sortBy('name')->values();
        $conditions = $types->flatMap(
            static fn (WasteType $type) => $type->conditions,
        )->unique('id')->values();
        $conditionsByType = $types->mapWithKeys(static fn (WasteType $type): array => [
            $type->id => $type->conditions,
        ]);

        return view('livewire.officer.deposit-form', [
            'customer' => $customer,
            'mobileService' => $mobileService,
            'types' => $types,
            'conditionsByType' => $conditionsByType,
            'pricePreview' => $this->pricePreview($types, $conditions),
        ]);
    }

    private function activeAssignedMobileService(User $actor, int $serviceId): MobileService
    {
        $service = MobileService::query()
            ->whereKey($serviceId)
            ->whereHas('staff', static fn ($staff) => $staff->whereKey($actor->id))
            ->where('status', MobileServiceStatus::Open)
            ->where('starts_at', '<=', now())
            ->where('ends_at', '>=', now())
            ->first();

        abort_unless($service instanceof MobileService, 404);

        return $service;
    }

    private function ownedDraftMobileService(User $actor, int $serviceId): MobileService
    {
        abort_unless($this->draft?->staff_id === $actor->id && $this->draft->mobile_service_id === $serviceId, 404);
        $service = MobileService::query()->whereKey($serviceId)->first();
        abort_unless($service instanceof MobileService, 404);

        return $service;
    }

    /**
     * @param  Collection<int, WasteType>  $types
     * @param  Collection<int, WasteCondition>  $conditions
     * @return array{lines: list<array{name: string, condition: string, weight: string, subtotal: int}>, total: int, complete: bool}
     */
    private function pricePreview(Collection $types, Collection $conditions): array
    {
        $lines = [];
        $total = 0;
        $complete = $this->items !== [];

        foreach ($this->items as $item) {
            $type = $types->firstWhere('id', (int) $item['waste_type_id']);
            $condition = $conditions->firstWhere('id', (int) $item['condition_id']);
            $weight = $item['weight_kg'];
            if ($type === null || $condition === null || $weight === '') {
                $complete = false;

                continue;
            }

            try {
                $price = app(ResolveWastePrice::class)->resolve($type, (int) $condition->id, $this->draft->occurred_at ?? now('Asia/Jakarta'));
                $snapshot = $price->snapshot()->withWeight($weight);
            } catch (Throwable) {
                $complete = false;

                continue;
            }

            $subtotal = (int) $snapshot->subtotal;
            $total += $subtotal;
            $lines[] = [
                'name' => $type->name,
                'condition' => $condition->name,
                'weight' => (string) $snapshot->weightKg,
                'subtotal' => $subtotal,
            ];
        }

        return ['lines' => $lines, 'total' => $total, 'complete' => $complete && $lines !== []];
    }
}
