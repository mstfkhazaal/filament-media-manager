<?php

namespace Slimani\MediaManager\Tests;

use Slimani\MediaManager\Models\File;
use Slimani\MediaManager\Services\RemoteMediaImporter;
use Slimani\MediaManager\Services\RemoteUrlGuard;

uses(TestCase::class);

function makeRemoteMediaImporter(): RemoteMediaImporter
{
    $guard = new class extends RemoteUrlGuard
    {
        public function assertSafe(string $url, bool $resolveDns = false): void
        {
            parent::assertSafe($url);
        }
    };

    return new RemoteMediaImporter($guard);
}

it('imports multiple remote urls without storing their contents', function () {
    $result = makeRemoteMediaImporter()->import([
        'https://cdn.example.com/images/photo.jpg',
        'https://cdn.example.com/documents/guide.pdf',
    ]);

    expect($result)->toBe([
        'imported' => 2,
        'skipped' => 0,
        'failed' => 0,
    ])->and(File::query()->count())->toBe(2);

    $image = File::query()->where('extension', 'jpg')->firstOrFail();
    $document = File::query()->where('extension', 'pdf')->firstOrFail();

    expect($image->getUrl())->toBe('https://cdn.example.com/images/photo.jpg')
        ->and($image->mime_type)->toBe('image/jpeg')
        ->and($image->hasMedia('default'))->toBeFalse()
        ->and($document->getUrl())->toBe('https://cdn.example.com/documents/guide.pdf')
        ->and($document->mime_type)->toBe('application/pdf')
        ->and($document->hasMedia('default'))->toBeFalse();
});

it('skips duplicate remote urls in the current tenant scope', function () {
    $url = 'https://cdn.example.com/images/photo.jpg';

    makeRemoteMediaImporter()->import([$url]);
    $result = makeRemoteMediaImporter()->import([$url]);

    expect($result)->toBe([
        'imported' => 0,
        'skipped' => 1,
        'failed' => 0,
    ])->and(File::query()->count())->toBe(1);
});

it('rejects local and unsupported urls', function () {
    $result = makeRemoteMediaImporter()->import([
        'file:///tmp/private.pdf',
        'http://127.0.0.1/internal.pdf',
        'https://cdn.example.com/public.pdf',
    ]);

    expect($result)->toBe([
        'imported' => 1,
        'skipped' => 0,
        'failed' => 2,
    ])->and(File::query()->count())->toBe(1);
});
