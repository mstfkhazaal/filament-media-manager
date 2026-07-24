<?php

namespace Slimani\MediaManager\Services;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use RuntimeException;
use Slimani\MediaManager\MediaManagerPlugin;

class RemoteMediaDownloader
{
    public function __construct(protected RemoteUrlGuard $urlGuard) {}

    public function store(Model $file): Model
    {
        if (blank($file->source_url)) {
            throw new RuntimeException('This media record does not have a remote source URL.');
        }

        if ($file->hasMedia('default')) {
            return $file;
        }

        /** @var MediaManagerPlugin $plugin */
        $plugin = filament('media-manager');
        $maxBytes = $plugin->getMaxRemoteFileSizeInBytes();
        $this->urlGuard->assertSafe($file->source_url, resolveDns: true);
        $temporaryPath = tempnam(sys_get_temp_dir(), 'media-manager-remote-');

        if ($temporaryPath === false) {
            throw new RuntimeException('Unable to create a temporary file.');
        }

        try {
            $response = Http::connectTimeout(10)
                ->timeout(120)
                ->withOptions([
                    'allow_redirects' => [
                        'max' => 5,
                        'strict' => true,
                        'referer' => false,
                        'on_redirect' => function ($request, $response, $uri): void {
                            $this->urlGuard->assertSafe((string) $uri, resolveDns: true);
                        },
                    ],
                    'sink' => $temporaryPath,
                    'progress' => static function (
                        $downloadTotal,
                        $downloadedBytes,
                        $uploadTotal,
                        $uploadedBytes,
                    ) use ($maxBytes): void {
                        if ($downloadTotal > $maxBytes || $downloadedBytes > $maxBytes) {
                            throw new RuntimeException('The remote file exceeds the configured size limit.');
                        }
                    },
                ])
                ->get($file->source_url)
                ->throw();

            $size = filesize($temporaryPath);

            if ($size === false || $size > $maxBytes) {
                throw new RuntimeException('The remote file exceeds the configured size limit.');
            }

            $mimeType = mime_content_type($temporaryPath) ?: $response->header('Content-Type') ?: 'application/octet-stream';
            $mimeType = Str::before($mimeType, ';');

            if (! $this->mimeTypeIsAllowed($mimeType, $plugin->getAllowedRemoteMimeTypes())) {
                throw new RuntimeException("The remote MIME type [{$mimeType}] is not allowed.");
            }

            $extension = $this->extensionFromMimeType($mimeType) ?? $file->extension;
            $filename = Str::limit(Str::slug($file->name), 200, '') ?: 'remote-file';
            $filename .= $extension ? ".{$extension}" : '';

            $media = $file->addMedia($temporaryPath)
                ->preservingOriginal()
                ->usingFileName($filename)
                ->toMediaCollection('default', $plugin->getDisk());

            $file->update([
                'size' => $media->size,
                'mime_type' => $media->mime_type,
                'extension' => $media->extension,
                'width' => $media->getCustomProperty('width'),
                'height' => $media->getCustomProperty('height'),
            ]);

            return $file->refresh();
        } finally {
            if (is_file($temporaryPath)) {
                unlink($temporaryPath);
            }
        }
    }

    protected function mimeTypeIsAllowed(string $mimeType, array $allowedMimeTypes): bool
    {
        return collect($allowedMimeTypes)
            ->contains(fn (string $allowedMimeType) => Str::is($allowedMimeType, $mimeType));
    }

    protected function extensionFromMimeType(string $mimeType): ?string
    {
        return match ($mimeType) {
            'image/jpeg' => 'jpg',
            'image/png' => 'png',
            'image/gif' => 'gif',
            'image/webp' => 'webp',
            'image/svg+xml' => 'svg',
            'application/pdf' => 'pdf',
            default => null,
        };
    }
}
