<?php

declare(strict_types=1);

namespace FlipbookKit\Http;

use FlipbookKit\Models\Lead;
use FlipbookKit\Models\Publication;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Cookie;

/**
 * Proves that a reader sent the form of a publication. Kept in a cookie and,
 * for browsers that keep no cookies of embedded pages, named in the addresses.
 */
final class Passes
{
    public const DAYS = 30;

    /** Beside the cookie: a header for the page, and a part of the addresses in it. */
    public const HEADER = 'X-Flipbook-Pass';

    public const QUERY = 'pass';

    public function make(Lead $lead): string
    {
        $until = now()->getTimestamp() + self::DAYS * 86400;

        return "$lead->id.$until.".$this->sign($lead->publication_id, $lead->id, $until);
    }

    public function cookie(Request $request, Lead $lead, string $pass): Cookie
    {
        $secure = $request->isSecure();

        // Embedded pages need "None", which browsers take only with "Secure".
        return Cookie::create($this->name($lead->publication_id), $pass, now()->getTimestamp() + self::DAYS * 86400, '/', null, $secure, true, false, $secure ? 'none' : 'lax')
            ->withPartitioned($secure);
    }

    /** The number of the lead, or null when this person has no pass for the publication. */
    public function lead(Request $request, Publication $publication): ?int
    {
        foreach ([$this->given($request), $request->cookie($this->name($publication->id))] as $pass) {
            if (is_string($pass) && preg_match('~^(\d{1,18})\.(\d{1,12})\.([0-9a-f]{64})$~D', $pass, $m) === 1
                && (int) $m[2] > now()->getTimestamp() && hash_equals($this->sign($publication->id, (int) $m[1], (int) $m[2]), $m[3])) {
                return (int) $m[1];
            }
        }

        return null;
    }

    /**
     * What the addresses for this reader have to hold.
     *
     * @return array{pass?: string}
     */
    public function forAddresses(Request $request): array
    {
        $pass = $this->given($request);

        return $pass === null ? [] : [self::QUERY => $pass];
    }

    private function given(Request $request): ?string
    {
        $pass = $request->headers->get(self::HEADER) ?? $request->query(self::QUERY);

        return is_string($pass) && preg_match('~^[0-9a-f.]{1,100}$~D', $pass) === 1 ? $pass : null;
    }

    private function name(int $publication): string
    {
        return "flipbook_pass_$publication";
    }

    private function sign(int $publication, int $lead, int $until): string
    {
        return hash_hmac('sha256', "flipbook-pass|$publication|$lead|$until", (string) config('app.key'));
    }
}
