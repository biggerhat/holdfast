<?php

namespace App\Services\Admin;

use App\Models\Setting;
use Illuminate\Support\Facades\Cache;

/** A banner every visitor sees (planned downtime, a known problem), set from the admin section. */
class Announcement
{
    private const KEY = 'announcement';

    private const CACHE = 'holdfast.announcement';

    /** @return ?array{message: string, level: string} what to show now, or null */
    public static function current(): ?array
    {
        $a = self::settings();

        return $a['enabled'] && $a['message'] !== '' ? ['message' => $a['message'], 'level' => $a['level']] : null;
    }

    /** @return array{message: string, level: string, enabled: bool} */
    public static function settings(): array
    {
        $raw = Cache::remember(self::CACHE, 60, function (): array {
            $row = Setting::query()->whereKey(self::KEY)->first();

            return $row instanceof Setting && is_array($row->value) ? $row->value : [];
        });
        $level = in_array($raw['level'] ?? null, ['info', 'warning'], true) ? $raw['level'] : 'info';

        return ['message' => (string) ($raw['message'] ?? ''), 'level' => $level, 'enabled' => (bool) ($raw['enabled'] ?? false)];
    }

    public static function set(string $message, string $level, bool $enabled): void
    {
        Setting::query()->updateOrCreate(['key' => self::KEY], ['value' => ['message' => $message, 'level' => $level, 'enabled' => $enabled]]);
        Cache::forget(self::CACHE);
    }
}
