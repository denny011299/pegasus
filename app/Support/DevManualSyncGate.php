<?php

namespace App\Support;

use Illuminate\Support\Facades\Session;

class DevManualSyncGate
{
    public const SESSION_KEY = 'dev_manual_sync_unlocked';

    /** 404 di live/production, atau jika flag/password belum diisi. */
    public static function available(): bool
    {
        if (app()->environment('production')) {
            return false;
        }

        if (! config('dev_manual_sync.enabled')) {
            return false;
        }

        return trim((string) config('dev_manual_sync.password')) !== '';
    }

    public static function unlocked(): bool
    {
        return (bool) Session::get(self::SESSION_KEY);
    }

    public static function unlock(string $password): bool
    {
        $expected = (string) config('dev_manual_sync.password');
        if ($expected === '' || ! hash_equals($expected, $password)) {
            return false;
        }

        Session::put(self::SESSION_KEY, true);

        return true;
    }

    public static function lock(): void
    {
        Session::forget(self::SESSION_KEY);
    }
}
