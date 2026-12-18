<?php

declare(strict_types=1);

namespace App\Domain\Telegram\Services;

use App\Domain\Identity\Enums\UserStatus;
use App\Domain\Telegram\Models\TelegramLink;
use App\Models\User;
use Illuminate\Auth\Access\AuthorizationException;

final class TelegramAccess
{
    public static function fingerprint(User $user): string
    {
        return hash('sha256', implode('|', [$user->id, $user->role->value, $user->status->value, $user->getAuthPassword()]));
    }

    public function eligible(User $user): void
    {
        if ($user->status !== UserStatus::Active || ! $user->hasRole('warga', 'petugas', 'bendahara')) {
            throw new AuthorizationException('Akun aktif Warga, Petugas, atau Bendahara diperlukan.');
        }
    }

    public function actor(TelegramLink $link): User
    {
        $current = TelegramLink::query()->whereKey($link->id)->where('user_id', $link->user_id)->where('telegram_id', $link->telegram_id)->where('generation', $link->generation)->first();
        if ($current === null) {
            throw new AuthorizationException('Tautan Telegram sudah dicabut atau diganti.');
        }
        if ($current->isExpired()) {
            throw new AuthorizationException('Masa berlaku tautan Telegram telah berakhir. Perpanjang melalui Profil → Telegram di website.');
        }
        $actor = User::query()->find($current->user_id);
        if ($actor === null) {
            throw new AuthorizationException('Akses Telegram tidak lagi berlaku.');
        }
        $this->eligible($actor);
        if (! hash_equals($current->account_fingerprint, self::fingerprint($actor))) {
            throw new AuthorizationException('Akun berubah. Perbarui penautan melalui website.');
        }

        return $actor;
    }

    public static function configured(): bool
    {
        return (bool) config('telegram.enabled')
            && preg_match('/^[A-Za-z][A-Za-z0-9_]{4,31}$/', (string) config('telegram.bot_username')) === 1
            && (string) config('telegram.bot_token') !== ''
            && preg_match('/^[A-Za-z0-9_-]{32,256}$/', (string) config('telegram.webhook_secret')) === 1;
    }
}
