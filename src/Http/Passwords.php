<?php

declare(strict_types=1);

namespace FlipbookKit\Http;

use FlipbookKit\Models\Publication;
use Illuminate\Cache\RateLimiter;
use Illuminate\Http\Request;
use SensitiveParameter;

/** Remembers in the session which passwords a reader knows, and slows down guessing. */
final class Passwords
{
    /** For one publication from one IP address, each minute. */
    public const ATTEMPTS = 5;

    public function __construct(private readonly RateLimiter $limiter) {}

    public function known(Request $request, Publication $publication): bool
    {
        return $publication->password_hash !== null && $request->hasSession()
            && hash_equals($this->proof($publication), (string) $request->session()->get($this->key($publication)));
    }

    /** True when it is right, false when it is wrong, or the seconds to wait. */
    public function try(Request $request, Publication $publication, #[SensitiveParameter] string $password): bool|int
    {
        $counter = 'flipbook-password:'.sha1("{$publication->id}|{$request->ip()}");
        // Counted before the password is looked at, so that guesses sent at the same time count too.
        if ($this->limiter->hit($counter) > self::ATTEMPTS) {
            return max(1, $this->limiter->availableIn($counter));
        }
        if (! $publication->hasPassword($password)) {
            return false;
        }
        $this->limiter->clear($counter);
        // A new name for the session, in case somebody else knows the old one.
        $request->session()->regenerate();
        $request->session()->put($this->key($publication), $this->proof($publication));

        return true;
    }

    private function key(Publication $publication): string
    {
        return "flipbook.passwords.{$publication->id}";
    }

    /** Another one after each change, so that the old password opens nothing any more. */
    private function proof(Publication $publication): string
    {
        return hash('sha256', (string) $publication->password_hash);
    }
}
