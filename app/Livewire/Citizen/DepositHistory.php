<?php

declare(strict_types=1);

namespace App\Livewire\Citizen;

use App\Authorization\PermissionChecker;
use App\Domain\Corrections\Models\TransactionCorrection;
use App\Domain\Deposits\Models\Deposit;
use App\Models\User;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\In;
use Livewire\Attributes\Layout;
use Livewire\Component;
use Livewire\WithPagination;

#[Layout('layouts.citizen')]
final class DepositHistory extends Component
{
    use WithPagination;

    public string $transactionNumber = '';

    public string $status = '';

    public string $method = '';

    public string $dateFrom = '';

    public string $dateUntil = '';

    /** @var list<string> */
    public array $statuses = [
        Deposit::STATUS_FINAL,
        Deposit::STATUS_CORRECTED,
        Deposit::STATUS_REVERSED,
    ];

    /** @var array<string, string> */
    public array $methods = [
        'langsung' => 'Setor langsung',
        'penjemputan' => 'Penjemputan',
        'keliling' => 'Bank Sampah Keliling',
    ];

    public function mount(PermissionChecker $permissions): void
    {
        /** @var User|null $actor */
        $actor = auth()->user();
        abort_unless($actor instanceof User && $permissions->allows($actor, 'deposit.view'), 403);
    }

    /** @return array<string, list<string|In>> */
    protected function rules(): array
    {
        $dateUntilRules = ['nullable', 'date'];
        if (filled($this->dateFrom)) {
            $dateUntilRules[] = 'after_or_equal:dateFrom';
        }

        return [
            'transactionNumber' => ['nullable', 'string', 'max:100'],
            'status' => ['nullable', 'string', Rule::in($this->statuses)],
            'method' => ['nullable', 'string', Rule::in(array_keys($this->methods))],
            'dateFrom' => ['nullable', 'date'],
            'dateUntil' => $dateUntilRules,
        ];
    }

    public function updated(string $property): void
    {
        $this->resetPage();
    }

    public function render(): View
    {
        abort_unless(app(PermissionChecker::class)->allows(auth()->user(), 'deposit.view'), 403);

        $validator = Validator::make([
            'transactionNumber' => $this->transactionNumber,
            'status' => $this->status,
            'method' => $this->method,
            'dateFrom' => $this->dateFrom,
            'dateUntil' => $this->dateUntil,
        ], $this->rules());

        if ($validator->fails()) {
            $this->setErrorBag($validator->errors());
            $filters = [
                'transactionNumber' => $validator->errors()->has('transactionNumber') ? null : ($this->transactionNumber !== '' ? $this->transactionNumber : null),
                'status' => $validator->errors()->has('status') ? null : ($this->status !== '' ? $this->status : null),
                'method' => $validator->errors()->has('method') ? null : ($this->method !== '' ? $this->method : null),
                'dateFrom' => $validator->errors()->has('dateFrom') ? null : ($this->dateFrom !== '' ? $this->dateFrom : null),
                'dateUntil' => $validator->errors()->has('dateUntil') ? null : ($this->dateUntil !== '' ? $this->dateUntil : null),
            ];
        } else {
            $this->resetErrorBag();
            $filters = $validator->validated();
        }

        /** @var User $actor */
        $actor = auth()->user();
        $deposits = Deposit::query()
            ->with(['items', 'correction'])
            ->where('customer_id', $actor->id)
            ->whereIn('status', [Deposit::STATUS_FINAL, Deposit::STATUS_CORRECTED, Deposit::STATUS_REVERSED])
            ->when($filters['transactionNumber'] ?? null, static fn (Builder $query, string $number) => $query->where('deposit_number', 'like', "%{$number}%"))
            ->when($filters['status'] ?? null, static fn (Builder $query, string $status) => $query->where('status', $status))
            ->when($filters['method'] ?? null, static fn (Builder $query, string $method) => $query->where('method', $method))
            ->when($filters['dateFrom'] ?? null, static fn (Builder $query, string $date) => $query->whereDate('occurred_at', '>=', $date))
            ->when($filters['dateUntil'] ?? null, static fn (Builder $query, string $date) => $query->whereDate('occurred_at', '<=', $date))
            ->latest('occurred_at')
            ->paginate(10);
        $corrections = TransactionCorrection::query()->whereHas('deposit', static fn ($query) => $query->where('customer_id', $actor->id))->latest('finalized_at')->paginate(10, ['*'], 'corrections');

        return view('livewire.citizen.deposit-history', compact('deposits', 'corrections'));
    }
}
