<?php

use App\Support\Outbound\EndpointGuard;
use App\Support\Outbound\HostResolver;
use App\Support\Outbound\UnsafeEndpointException;

function guardWith(array $map = []): EndpointGuard
{
    return new EndpointGuard(new class($map) extends HostResolver
    {
        public function __construct(protected array $map) {}

        public function resolve(string $host): array
        {
            return $this->map[$host] ?? [];
        }
    });
}

it('refuses internal addresses', function (string $endpoint) {
    expect(fn () => guardWith()->assertSafe($endpoint))->toThrow(UnsafeEndpointException::class);
})->with([
    'loopback' => 'https://127.0.0.1/x',
    'loopback v6' => 'https://[::1]/x',
    'private 10' => 'https://10.0.0.5/x',
    'private 192.168' => 'https://192.168.1.1/x',
    'link-local' => 'https://169.254.10.1/x',
    'cloud metadata' => 'https://169.254.169.254/latest/meta-data',
    'metadata v6' => 'https://[fd00:ec2::254]/x',
    'localhost' => 'https://localhost/x',
    'internal suffix' => 'https://db.internal/x',
    'ftp scheme' => 'ftp://example.com/x',
]);

it('refuses hostnames that resolve to an internal address or not at all', function (array $map) {
    expect(fn () => guardWith($map)->assertSafe('https://hook.example.com/x'))->toThrow(UnsafeEndpointException::class);
})->with([
    'private' => [['hook.example.com' => ['93.184.216.34', '10.0.0.5']]],
    'metadata' => [['hook.example.com' => ['169.254.169.254']]],
    'unresolved' => [[]],
]);

it('allows internal endpoints only when asked', function () {
    expect(guardWith()->assertSafe('https://10.0.0.5/x', true))->toBe([]);
});

it('returns the resolved addresses and pins the first for the request without following redirects', function () {
    $guard = guardWith(['hook.example.com' => ['93.184.216.34']]);
    $addresses = $guard->assertSafe('https://hook.example.com/x');

    expect($addresses)->toBe(['93.184.216.34'])
        ->and($guard->pinnedOptions('https://hook.example.com/x', $addresses))->toBe([
            'allow_redirects' => false,
            'curl' => [CURLOPT_RESOLVE => ['hook.example.com:443:93.184.216.34']],
        ]);
});

it('pins ipv6 addresses in brackets on the explicit port', function () {
    expect(guardWith()->pinnedOptions('http://hook.example.com:8080/x', ['2001:db8::1']))
        ->toBe(['allow_redirects' => false, 'curl' => [CURLOPT_RESOLVE => ['hook.example.com:8080:[2001:db8::1]']]]);
});

it('never follows redirects even when there is nothing to pin', function () {
    expect(guardWith()->pinnedOptions('https://93.184.216.34/x', []))->toBe(['allow_redirects' => false]);
});

dataset('reservedRangeAddresses', [
    'cgnat' => '100.64.0.1',
    'alibaba metadata' => '100.100.100.200',
    'cgnat top' => '100.127.255.254',
    'ietf protocol' => '192.0.0.8',
    'benchmarking' => '198.19.0.1',
    'nat64 loopback' => '64:ff9b::7f00:1',
    'nat64 public' => '64:ff9b::5db8:d822',
    'nat64 local-use' => '64:ff9b:1::1',
    '6to4 loopback' => '2002:7f00:1::1',
    '6to4 link-local' => '2002:a9fe:a9fe::1',
    '6to4 public' => '2002:5db8:d822::1',
    'mapped loopback' => '::ffff:127.0.0.1',
    'mapped cgnat' => '::ffff:100.64.0.1',
]);

it('refuses reserved ranges that the php filter flags miss', function (string $ip) {
    $literal = str_contains($ip, ':') ? "[{$ip}]" : $ip;

    expect(fn () => guardWith()->assertSafe("https://{$literal}/x"))->toThrow(UnsafeEndpointException::class)
        ->and(fn () => guardWith(['hook.example.com' => [$ip]])->assertSafe('https://hook.example.com/x'))->toThrow(UnsafeEndpointException::class);
})->with('reservedRangeAddresses');

it('still allows public addresses next to the denied ranges', function (string $ip) {
    $literal = str_contains($ip, ':') ? "[{$ip}]" : $ip;

    expect(guardWith()->assertSafe("https://{$literal}/x"))->toBe([])
        ->and(guardWith(['hook.example.com' => [$ip]])->assertSafe('https://hook.example.com/x'))->toBe([$ip]);
})->with(['93.184.216.34', '100.63.255.255', '100.128.0.1', '198.20.0.1', '2001:4860:4860::8888', '2003::1']);
