<?php

use InvalidArgumentException;
use Slimani\MediaManager\Services\RemoteUrlGuard;

it('accepts public HTTP and HTTPS URLs', function (string $url) {
    expect(fn () => app(RemoteUrlGuard::class)->assertSafe($url))->not->toThrow(InvalidArgumentException::class);
})->with([
    'https hostname' => 'https://cdn.example.com/image.jpg',
    'http hostname' => 'http://example.com/document.pdf',
    'public IP' => 'https://8.8.8.8/image.png',
]);

it('rejects unsafe URL targets', function (string $url) {
    expect(fn () => app(RemoteUrlGuard::class)->assertSafe($url))->toThrow(InvalidArgumentException::class);
})->with([
    'file scheme' => 'file:///tmp/private.pdf',
    'localhost' => 'http://localhost/private.pdf',
    'loopback IP' => 'http://127.0.0.1/private.pdf',
    'loopback IPv6' => 'http://[::1]/private.pdf',
    'private IPv4' => 'http://10.0.0.1/private.pdf',
    'credentials' => 'https://user:password@example.com/private.pdf',
]);
