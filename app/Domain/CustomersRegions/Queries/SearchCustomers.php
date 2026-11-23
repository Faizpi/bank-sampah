<?php

declare(strict_types=1);

namespace App\Domain\CustomersRegions\Queries;

use App\Authorization\PermissionChecker;
use App\Domain\CustomersRegions\Contracts\CustomerSummary;
use App\Domain\Identity\Enums\UserStatus;
use App\Domain\Identity\Queries\VisibleUsers;
use App\Domain\MobileServices\Models\MobileService;
use App\Domain\Shared\InvalidValue;
use App\Models\User;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

final readonly class SearchCustomers
{
    public function __construct(
        private PermissionChecker $permissions,
        private VisibleUsers $visibleUsers,
    ) {}

    /** @return list<CustomerSummary> */
    public function search(User $actor, string $term, int $limit = 10, ?MobileService $mobileService = null): array
    {
        $this->ensureAllowed($actor);
        $normalized = $this->normalize($term);

        if ($normalized === '') {
            return [];
        }

        $legacyVariants = $this->legacyNumberVariants($normalized);

        $customers = $this->scopedQuery($actor, $mobileService)
            ->where(function (Builder $query) use ($normalized, $legacyVariants): void {
                $query->whereHas('customerProfile', static function (Builder $profile) use ($normalized, $legacyVariants): void {
                    $profile->where('customer_number', 'like', $normalized.'%');
                    foreach ($legacyVariants as $variant) {
                        $profile->orWhere('customer_number', $variant);
                    }
                })->orWhere('name', 'like', $normalized.'%');
            })
            ->with('customerProfile')
            ->limit(max(1, min($limit, 25)))
            ->get();

        $results = [];
        foreach ($customers as $user) {
            if ($user->customerProfile === null) {
                continue;
            }

            try {
                $number = $user->customerProfile->customerNumber();
            } catch (InvalidValue) {
                continue;
            }

            $results[] = new CustomerSummary($user->getKey(), $user->name, $number);
        }

        return $results;
    }

    /** @return list<string> */
    private function legacyNumberVariants(string $normalized): array
    {
        if (preg_match('/^CST-([0-9]{8})$/', $normalized, $matches) !== 1) {
            return [];
        }

        $numeric = (int) $matches[1];
        if ($numeric < 1) {
            return [];
        }

        return array_values(array_unique([
            'CST-UJI-'.str_pad((string) $numeric, 4, '0', STR_PAD_LEFT),
            'SH-'.$numeric,
            'SH-'.str_pad((string) $numeric, 4, '0', STR_PAD_LEFT),
        ]));
    }

    private function ensureAllowed(User $actor): void
    {
        if (! $this->permissions->allows($actor, 'customer.view')) {
            throw new AuthorizationException('Anda tidak memiliki akses untuk melihat nasabah.');
        }
    }

    /** @return Builder<User> */
    private function scopedQuery(User $actor, ?MobileService $mobileService): Builder
    {
        $query = $mobileService === null
            ? $this->visibleUsers->queryFor($actor, UserStatus::Active)
            : $this->visibleUsers->queryForMobileService($actor, $mobileService, UserStatus::Active);

        return $query->whereHas('customerProfile');
    }

    private function normalize(string $term): string
    {
        $value = preg_replace('/\s+/u', ' ', trim($term)) ?? trim($term);

        if ($value === '' || preg_match('/[\x00-\x1F\x7F]/', $value) === 1 || Str::length($value) > 120) {
            throw ValidationException::withMessages(['search' => 'Pencarian nasabah tidak valid.']);
        }

        return $value;
    }
}
