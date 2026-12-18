<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('telegram_links') || ! Schema::hasColumn('telegram_links', 'authorized_until')) {
            return;
        }

        $days = max(1, (int) config('telegram.link_expiry_days', 7));

        DB::table('telegram_links')
            ->whereNull('authorized_until')
            ->update([
                'authorized_until' => now()->addDays($days),
                'last_activity_at' => now(),
            ]);
    }

    public function down(): void
    {
        // Non-destructive: retain authorized_until timestamps on rollback.
    }
};
