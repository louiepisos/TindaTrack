<?php

namespace App\Support;

use App\Models\User;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Validation\ValidationException;

// checks a pin and limits wrong tries. a 4 digit pin is easy to guess,
// so the limit is per staff account (an IP address can be faked)
class PinGuard
{
    const TRIES = 5;         // then wait 15 minutes
    const TRIES_PER_DAY = 20;

    public static function check(User $user, string $pin): void
    {
        self::stopIfLocked($user);

        // count first, so many tries at the same moment are limited too
        $tries = RateLimiter::hit(self::key($user), 15 * 60);
        $today = RateLimiter::hit(self::dayKey($user), 24 * 60 * 60);
        if ($tries > self::TRIES || $today > self::TRIES_PER_DAY) {
            self::stopIfLocked($user);
        }

        if (!$user->pin || !Hash::check($pin, $user->pin)) {
            throw ValidationException::withMessages(['pin' => 'Wrong PIN. Try again.']);
        }

        RateLimiter::clear(self::key($user));
        RateLimiter::decrement(self::dayKey($user), 24 * 60 * 60); // a correct pin is not a wrong try
    }

    // the owner set a new pin, so let her try again
    public static function unlock(User $user): void
    {
        RateLimiter::clear(self::key($user));
        RateLimiter::clear(self::dayKey($user));
    }

    private static function stopIfLocked(User $user): void
    {
        foreach ([self::key($user) => self::TRIES, self::dayKey($user) => self::TRIES_PER_DAY] as $key => $max) {
            if (RateLimiter::tooManyAttempts($key, $max)) {
                $minutes = max(1, (int) ceil(RateLimiter::availableIn($key) / 60));
                throw ValidationException::withMessages([
                    'pin' => "Too many wrong PINs. Wait {$minutes} min or ask the owner for a new PIN.",
                ]);
            }
        }
    }

    private static function key(User $user): string
    {
        return 'pin:' . $user->id;
    }

    private static function dayKey(User $user): string
    {
        return 'pin-day:' . $user->id;
    }
}
