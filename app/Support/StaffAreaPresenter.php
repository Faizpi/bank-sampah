<?php

declare(strict_types=1);

namespace App\Support;

use App\Domain\Identity\Models\StaffServiceArea;
use App\Models\User;

final class StaffAreaPresenter
{
    /** @return list<array{id: int, name: string, rt_count: int}> */
    public static function activeAreasFor(User $actor): array
    {
        $today = today()->toDateString();

        return StaffServiceArea::query()
            ->with(['serviceArea' => fn ($query) => $query->withCount(['rts' => fn ($rts) => $rts->where('is_active', true)])])
            ->where('staff_profile_user_id', $actor->id)
            ->where(static fn ($q) => $q->whereNull('active_from')->orWhereDate('active_from', '<=', $today))
            ->where(static fn ($q) => $q->whereNull('active_to')->orWhereDate('active_to', '>=', $today))
            ->whereHas('serviceArea', static fn ($q) => $q->where('is_active', true))
            ->get()
            ->map(static fn (StaffServiceArea $assignment): ?array => $assignment->serviceArea === null ? null : [
                'id' => (int) $assignment->serviceArea->id,
                'name' => (string) $assignment->serviceArea->name,
                'rt_count' => (int) $assignment->serviceArea->getAttribute('rts_count'),
            ])
            ->filter()
            ->unique('id')
            ->values()
            ->all();
    }

    public static function summaryLine(User $actor): string
    {
        $areas = self::activeAreasFor($actor);
        if ($areas === []) {
            return 'Belum ada wilayah tugas aktif';
        }

        return implode(', ', array_map(
            static fn (array $area): string => $area['name'].' ('.$area['rt_count'].' RT)',
            $areas,
        ));
    }
}
