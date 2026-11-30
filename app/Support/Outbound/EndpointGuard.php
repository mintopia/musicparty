<?php

namespace App\Support\Outbound;

class EndpointGuard
{
    public function __construct(protected HostResolver $resolver) {}

    protected function internalAddress(): UnsafeEndpointException
    {
        return new UnsafeEndpointException('Endpoint must not be an internal address');
    }

    /**
     * Validates the endpoint and returns the addresses its host resolved to (empty for literals or when internal endpoints are allowed).
     *
     * @return list<string>
     */
    public function assertSafe(string $endpoint, bool $allowInternal = false): array
    {
        $parts = parse_url($endpoint);
        $host = is_array($parts) ? strtolower(trim((string) ($parts['host'] ?? ''), '[]')) : '';
        if (! in_array($parts['scheme'] ?? null, ['http', 'https'], true) || $host === '') {
            throw new UnsafeEndpointException('Endpoint must be an http or https URL');
        }
        if ($allowInternal) {
            return [];
        }

        $internalName = $host === 'localhost' || str_ends_with($host, '.localhost') || str_ends_with($host, '.internal') || str_ends_with($host, '.local');
        if ($internalName) {
            throw $this->internalAddress();
        }
        if (filter_var($host, FILTER_VALIDATE_IP) !== false) {
            if ($this->isInternal($host)) {
                throw $this->internalAddress();
            }

            return [];
        }

        $addresses = $this->resolver->resolve($host);
        if ($addresses === []) {
            throw new UnsafeEndpointException('Endpoint hostname did not resolve');
        }
        foreach ($addresses as $address) {
            if ($this->isInternal($address)) {
                throw new UnsafeEndpointException('Endpoint must not resolve to an internal address');
            }
        }

        return $addresses;
    }

    /**
     * @param  list<string>  $addresses
     * @return array<string, mixed>
     */
    public function pinnedOptions(string $endpoint, array $addresses): array
    {
        $parts = parse_url($endpoint);
        if (! is_array($parts) || ! isset($parts['host'])) {
            return ['allow_redirects' => false];
        }
        if ($addresses === []) {
            return ['allow_redirects' => false];
        }
        $port = $parts['port'] ?? (($parts['scheme'] ?? 'https') === 'http' ? 80 : 443);
        $ip = str_contains($addresses[0], ':') ? "[{$addresses[0]}]" : $addresses[0];

        return ['allow_redirects' => false, 'curl' => [CURLOPT_RESOLVE => ["{$parts['host']}:{$port}:{$ip}"]]];
    }

    protected const DENIED_RANGES = [
        '100.64.0.0/10',
        '192.0.0.0/24',
        '198.18.0.0/15',
        '64:ff9b::/96',
        '64:ff9b:1::/48',
        '2002::/16',
    ];

    protected function isInternal(string $ip): bool
    {
        $packed = inet_pton($ip);
        if ($packed === false) {
            return true;
        }
        if (strlen($packed) === 16 && str_starts_with($packed, str_repeat("\0", 10)."\xff\xff")) {
            $mapped = inet_ntop(substr($packed, 12));

            return $mapped === false || $this->isInternal($mapped);
        }

        return filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE) === false
            || $this->isLinkLocal($ip)
            || $this->inDeniedRange($packed);
    }

    protected function inDeniedRange(string $packed): bool
    {
        foreach (self::DENIED_RANGES as $range) {
            [$network, $bits] = explode('/', $range);
            $networkPacked = (string) inet_pton($network);
            if (strlen($networkPacked) !== strlen($packed)) {
                continue;
            }
            $bits = (int) $bits;
            $bytes = intdiv($bits, 8);
            $remainder = $bits % 8;
            if (substr($packed, 0, $bytes) !== substr($networkPacked, 0, $bytes)) {
                continue;
            }
            if ($remainder === 0) {
                return true;
            }
            $mask = (0xFF << (8 - $remainder)) & 0xFF;
            if ((ord($packed[$bytes]) & $mask) === (ord($networkPacked[$bytes]) & $mask)) {
                return true;
            }
        }

        return false;
    }

    protected function isLinkLocal(string $ip): bool
    {
        $packed = inet_pton($ip);
        if ($packed === false) {
            return true;
        }
        if (strlen($packed) === 4) {
            return ord($packed[0]) === 169 && ord($packed[1]) === 254;
        }

        return (ord($packed[0]) === 0xFE && (ord($packed[1]) & 0xC0) === 0x80) || (ord($packed[0]) & 0xFE) === 0xFC;
    }
}
