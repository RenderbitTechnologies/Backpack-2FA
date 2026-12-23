<?php

namespace Renderbit\Backpack2fa;

use Illuminate\Support\Facades\Lang;
use Illuminate\Support\Facades\RateLimiter;

/** Finds the package's text in the language of the app. */
class Text
{
    private const FILE = 'backpack-2fa::messages.';

    public static function get(string $key): string
    {
        $text = Lang::get(self::FILE.$key, [], self::locale($key));

        // The package used to look up some English sentences themselves, so apps
        // may translate those in their JSON files. This is an array if the text
        // is also the name of a language file of the app.
        $translated = Lang::has($text) ? Lang::get($text) : null;

        return is_string($translated) ? $translated : $text;
    }

    public static function choice(string $key, int $number): string
    {
        return Lang::choice(self::FILE.$key, $number, [], self::locale($key));
    }

    /** The message for a user who has no attempts left on a rate limiter. */
    public static function lockedFor(string $limiterKey): string
    {
        return self::choice('errors.locked', (int) ceil(RateLimiter::availableIn($limiterKey) / 60));
    }

    /**
     * English for text without a translation, or null for the app's language.
     * Laravel shows the bare key if the fallback language has no text either,
     * and older versions apply the app's plural rules to the English text.
     */
    private static function locale(string $key): ?string
    {
        $key = self::FILE.$key;

        return Lang::has($key) && Lang::get($key) !== Lang::get($key, [], 'en') ? null : 'en';
    }
}
