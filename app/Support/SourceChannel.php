<?php

declare(strict_types=1);

namespace App\Support;

use Illuminate\Validation\ValidationException;

final class SourceChannel
{
    public const WEB = 'web';

    public const TELEGRAM = 'telegram';

    public static function normalize(mixed $value): string
    {
        if ($value === null || $value === '') {
            return self::WEB;
        }
        if (! is_string($value) || ! in_array($value, [self::WEB, self::TELEGRAM], true)) {
            throw ValidationException::withMessages(['source_channel' => 'Asal kanal pengajuan tidak valid.']);
        }

        return $value;
    }

    public static function label(?string $channel): string
    {
        return match ($channel) {
            self::WEB => 'Website',
            self::TELEGRAM => 'Bot Telegram',
            default => 'Tidak tercatat',
        };
    }

    /** @return array<string, string> */
    public static function options(): array
    {
        return [
            self::WEB => 'Website',
            self::TELEGRAM => 'Bot Telegram',
        ];
    }
}
