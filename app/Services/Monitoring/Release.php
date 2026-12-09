<?php

namespace App\Services\Monitoring;

/**
 * The app version a tracked page says it runs, from data-release on the
 * snippet ("1.4.2", "2026.12.09", a commit SHA…).
 */
final class Release
{
    public static function normalize(mixed $value): ?string
    {
        if (! is_scalar($value)) {
            return null;
        }

        $release = mb_substr(trim(preg_replace('/[\x00-\x1F\x7F]+/u', '', (string) $value) ?? ''), 0, 64);

        return $release !== '' ? $release : null;
    }
}
