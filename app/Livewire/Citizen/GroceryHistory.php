<?php

declare(strict_types=1);

namespace App\Livewire\Citizen;

use App\Authorization\PermissionChecker;
use App\Domain\Groceries\Enums\GroceryStatus;
use App\Domain\Groceries\Models\GroceryRedemption;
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
final class GroceryHistory extends Component
{
    use WithPagination;

    public string $requestNumber = '';

    public string $status = '';

    public string $dateFrom = '';

    public string $dateUntil = '';

    /** @var list<string> */
    public array $statuses = [];

    public function mount(PermissionChecker $permissions): void
    {
        /** @var User|null $actor */
        $actor = auth()->user();
        abort_unless($actor instanceof User && $permissions->allows($actor, 'grocery.view'), 403);

        $this->statuses = array_map(
            static fn (GroceryStatus $status): string => $status->value,
            GroceryStatus::cases(),
        );
    }

    /** @return array<string, list<string|In>> */
    protected function rules(): array
    {
        $dateUntilRules = ['nullable', 'date'];
        if (filled($this->dateFrom)) {
            $dateUntilRules[] = 'after_or_equal:dateFrom';
        }

        return [
            'requestNumber' => ['nullable', 'string', 'max:100'],
            'status' => ['nullable', 'string', Rule::in($this->statuses)],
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
        $validator = Validator::make([
            'requestNumber' => $this->requestNumber,
            'status' => $this->status,
            'dateFrom' => $this->dateFrom,
            'dateUntil' => $this->dateUntil,
        ], $this->rules());

        if ($validator->fails()) {
            $this->setErrorBag($validator->errors());
            $filters = [
                'requestNumber' => $validator->errors()->has('requestNumber') ? null : ($this->requestNumber !== '' ? $this->requestNumber : null),
                'status' => $validator->errors()->has('status') ? null : ($this->status !== '' ? $this->status : null),
                'dateFrom' => $validator->errors()->has('dateFrom') ? null : ($this->dateFrom !== '' ? $this->dateFrom : null),
                'dateUntil' => $validator->errors()->has('dateUntil') ? null : ($this->dateUntil !== '' ? $this->dateUntil : null),
            ];
        } else {
            $this->resetErrorBag();
            $filters = $validator->validated();
        }

        /** @var User $actor */
        $actor = auth()->user();
        $redemptions = GroceryRedemption::query()
            ->where('customer_id', $actor->id)
            ->when($filters['requestNumber'] ?? null, static fn (Builder $query, string $number) => $query->where('request_number', 'like', "%{$number}%"))
            ->when($filters['status'] ?? null, static fn (Builder $query, string $status) => $query->where('status', $status))
            ->when($filters['dateFrom'] ?? null, static fn (Builder $query, string $date) => $query->whereDate('created_at', '>=', $date))
            ->when($filters['dateUntil'] ?? null, static fn (Builder $query, string $date) => $query->whereDate('created_at', '<=', $date))
            ->latest()
            ->paginate(10);

        return view('livewire.citizen.grocery-history', compact('redemptions'));
    }
}
