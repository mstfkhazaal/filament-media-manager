<?php

namespace Slimani\MediaManager\Services;

use InvalidArgumentException;

class RemoteUrlGuard
{
    public function assertSafe(string $url, bool $resolveDns = false): void
    {
        $parts = parse_url($url);

        if (
            $parts === false
            || ! isset($parts['scheme'], $parts['host'])
            || ! in_array(strtolower($parts['scheme']), ['http', 'https'], true)
        ) {
            throw new InvalidArgumentException('Only valid HTTP and HTTPS URLs are supported.');
        }

        if (isset($parts['user']) || isset($parts['pass'])) {
            throw new InvalidArgumentException('URLs containing credentials are not supported.');
        }

        $host = strtolower(rtrim($parts['host'], '.'));
        $host = trim($host, '[]');

        if (
            $host === 'localhost'
            || str_ends_with($host, '.localhost')
            || str_ends_with($host, '.local')
            || str_ends_with($host, '.internal')
        ) {
            throw new InvalidArgumentException('Local and internal URLs are not allowed.');
        }

        if (filter_var($host, FILTER_VALIDATE_IP)) {
            $this->assertPublicIp($host);

            return;
        }

        if (! $resolveDns) {
            return;
        }

        $records = dns_get_record($host, DNS_A | DNS_AAAA);

        if ($records === false || $records === []) {
            throw new InvalidArgumentException('The remote URL host could not be resolved.');
        }

        $resolvedAddress = false;

        foreach ($records as $record) {
            $ip = $record['ip'] ?? $record['ipv6'] ?? null;

            if ($ip !== null) {
                $resolvedAddress = true;
                $this->assertPublicIp($ip);
            }
        }

        if (! $resolvedAddress) {
            throw new InvalidArgumentException('The remote URL host did not resolve to a public address.');
        }
    }

    protected function assertPublicIp(string $ip): void
    {
        if (
            filter_var(
                $ip,
                FILTER_VALIDATE_IP,
                FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE,
            ) === false
        ) {
            throw new InvalidArgumentException('Private and reserved network addresses are not allowed.');
        }
    }
}
