<?php

declare(strict_types=1);

namespace FlipbookKit\Leads;

use Closure;
use RuntimeException;

/**
 * Keeps webhooks from reaching what only this server can reach, such as other
 * programs on it or the network of the host. Publishers choose the address, and
 * they may not be administrators.
 */
final class PublicAddress
{
    /** @param Closure(string): list<string>|null $resolve gives the IP addresses of a name */
    public function __construct(private readonly bool $allowPrivate, private readonly ?Closure $resolve = null) {}

    /**
     * Options for curl that lead to the IP address which was checked here, as a
     * name may lead elsewhere a moment later.
     *
     * @return array<int, mixed>
     */
    public function pinned(string $url): array
    {
        $parts = parse_url($url);
        $scheme = strtolower($parts['scheme'] ?? '');
        $host = trim($parts['host'] ?? '', '[]');
        if (! in_array($scheme, ['http', 'https'], true) || $host === '' || isset($parts['user'])) {
            throw new RuntimeException('This is not an address that can be used.');
        }
        $port = $parts['port'] ?? ($scheme === 'https' ? 443 : 80);
        $found = filter_var($host, FILTER_VALIDATE_IP) !== false ? [$host] : ($this->resolve ?? self::resolve(...))($host);
        if ($found === []) {
            throw new RuntimeException("The name $host was not found.");
        }
        foreach ($found as $ip) {
            if (! $this->allowPrivate && ! self::isPublic($ip)) {
                throw new RuntimeException("$host leads to a private address. See \"leads.private_webhooks\" in config/flipbook.php.");
            }
        }
        $ip = str_contains($found[0], ':') ? "[{$found[0]}]" : $found[0];

        return [CURLOPT_RESOLVE => ["$host:$port:$ip"], CURLOPT_PROTOCOLS => CURLPROTO_HTTP | CURLPROTO_HTTPS];
    }

    public static function isPublic(string $ip): bool
    {
        $bytes = @inet_pton($ip);
        if ($bytes === false) {
            return false;
        }
        if (strlen($bytes) === 16) {
            // IPv4 addresses in the clothes of IPv6: mapped, compatible, NAT64 and 6to4.
            foreach ([["\0\0\0\0\0\0\0\0\0\0\xFF\xFF", 12], [str_repeat("\0", 12), 12], ["\0\x64\xFF\x9B\0\0\0\0\0\0\0\0", 12], ["\x20\x02", 2]] as [$prefix, $at]) {
                if (str_starts_with($bytes, $prefix)) {
                    return self::isPublic((string) inet_ntop(substr($bytes, $at, 4)));
                }
            }
        }

        return filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE | FILTER_FLAG_GLOBAL_RANGE) !== false
            // Multicast, which PHP does not count.
            && ! (strlen($bytes) === 4 ? ord($bytes[0]) >= 224 : ord($bytes[0]) === 0xFF);
    }

    /** @return list<string> */
    private static function resolve(string $host): array
    {
        $six = @dns_get_record($host, DNS_AAAA) ?: [];

        // The older kind first, which every server can reach.
        return [...(@gethostbynamel($host) ?: []), ...array_column($six, 'ipv6')];
    }
}
