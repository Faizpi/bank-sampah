<?php

declare(strict_types=1);

use App\Domain\Identity\Enums\UserStatus;
use App\Domain\Telegram\Models\TelegramLink;
use App\Domain\Telegram\Services\TelegramAccess;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabaseState;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Tests\Support\TelegramHarness as Bot;

it('upgrades legacy null authorized_until links to 7-day expiry without changing ownership or consent', function (): void {
    Artisan::call('migrate:fresh', ['--force' => true]);
    RefreshDatabaseState::$migrated = false;
    Bot::configure();
    $actor = User::factory()->create(['role' => 'warga', 'status' => UserStatus::Active]);
    $link = Bot::link($actor, '10001', ['transaction_notifications' => true, 'announcements' => true]);
    DB::table('telegram_links')->where('id', $link->id)->update(['authorized_until' => null, 'last_activity_at' => null]);
    $before = DB::table('telegram_links')->where('id', $link->id)->first();

    $migration = require database_path('migrations/2026_12_17_110000_enforce_telegram_link_expiry.php');
    $migration->up();

    $after = TelegramLink::findOrFail($link->id);
    expect($before)->not->toBeNull()
        ->and($after->user_id)->toBe($before->user_id)
        ->and($after->telegram_id)->toBe($before->telegram_id)
        ->and($after->generation)->toBe($before->generation)
        ->and($after->transaction_notifications)->toBeTrue()
        ->and($after->announcements)->toBeTrue()
        ->and($after->authorized_until)->not->toBeNull()
        ->and($after->isExpired())->toBeFalse();
    expect(app(TelegramAccess::class)->actor($after)->id)->toBe($actor->id);
});
