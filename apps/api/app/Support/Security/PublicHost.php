<?php

declare(strict_types=1);

namespace App\Support\Security;

/**
 * Checks a host a customer typed (their own mail server, for example) before
 * the API connects to it, so a form can't be used to reach our private
 * network: the name must resolve, and only to public addresses, and the port
 * must be one the service really uses.
 */
final class PublicHost
{
    /** @var (callable(string): list<string>)|null replaced in tests */
    private static $resolver = null;

    /**
     * @param  list<int>  $allowedPorts
     * @return string|null a plain-language problem, or null when the host is fine
     */
    public static function problem(string $host, int $port, array $allowedPorts): ?string
    {
        if (! in_array($port, $allowedPorts, true)) {
            return 'Use port '.implode(', ', array_slice($allowedPorts, 0, -1)).' or '.end($allowedPorts).'.';
        }
        $host = strtolower(trim($host));
        if ($host === '' || strlen($host) > 253 || preg_match('/^[a-z0-9]([a-z0-9-]*[a-z0-9])?(\.[a-z0-9]([a-z0-9-]*[a-z0-9])?)+$/', $host) !== 1) {
            return 'That doesn’t look like a server name. It usually looks like mail.yourcompany.co.za.';
        }
        $addresses = (self::$resolver ?? self::resolve(...))($host);
        if ($addresses === []) {
            return "We couldn’t find {$host}. Check the spelling.";
        }
        foreach ($addresses as $ip) {
            if (filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE) === false) {
                return "{$host} points to a private address, so we can’t connect to it.";
            }
        }

        return null;
    }

    /**
     * Guzzle options that pin a checked URL to the public address we checked
     * (Sprint 54D, ADR-0154). Without this, a name could resolve to a public
     * address when we check and to a private one a moment later when we
     * connect (DNS rebinding). With it, the connection goes to the address
     * that passed, and TLS still checks the certificate for the name.
     *
     * @param  list<int>  $allowedPorts
     * @return array{curl: array<int, list<string>>}|null null when the URL mustn't be called
     */
    public static function pinned(string $url, array $allowedPorts): ?array
    {
        $parts = parse_url($url);
        if (! is_array($parts) || ! isset($parts['host']) || ! in_array($parts['scheme'] ?? '', ['https', 'http'], true)) {
            return null;
        }
        $host = strtolower($parts['host']);
        $port = (int) ($parts['port'] ?? (($parts['scheme'] ?? '') === 'https' ? 443 : 80));
        if (self::problem($host, $port, $allowedPorts) !== null) {
            return null;
        }
        $ip = (self::$resolver ?? self::resolve(...))($host)[0] ?? null;
        if ($ip === null || filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE) === false) {
            return null;
        }
        $address = str_contains($ip, ':') ? "[{$ip}]" : $ip;

        return ['curl' => [CURLOPT_RESOLVE => ["{$host}:{$port}:{$address}"]]];
    }

    /** @param (callable(string): list<string>)|null $resolver */
    public static function resolveWith(?callable $resolver): void
    {
        self::$resolver = $resolver;
    }

    /** @return list<string> */
    private static function resolve(string $host): array
    {
        $records = @dns_get_record($host, DNS_A | DNS_AAAA);
        $ips = [];
        foreach (is_array($records) ? $records : [] as $record) {
            $ip = $record['ip'] ?? $record['ipv6'] ?? null;
            if (is_string($ip)) {
                $ips[] = $ip;
            }
        }

        return $ips;
    }
}
