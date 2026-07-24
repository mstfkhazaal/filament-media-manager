<?php

namespace Slimani\MediaManager\Services;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;
use Slimani\MediaManager\MediaManagerPlugin;
use Throwable;

class RemoteMediaImporter
{
    public function __construct(protected RemoteUrlGuard $urlGuard) {}

    public function import(
        array $urls,
        ?int $folderId = null,
        ?int $userId = null,
        array $tags = [],
        ?string $caption = null,
        ?string $altText = null,
    ): array {
        /** @var MediaManagerPlugin $plugin */
        $plugin = filament('media-manager');
        $fileModelClass = $plugin->getFileModel();
        $tagModelClass = $plugin->getTagModel();
        $imported = 0;
        $skipped = 0;
        $urls = collect($urls)
            ->map(fn (mixed $url): string => trim((string) $url))
            ->filter()
            ->unique()
            ->values();
        $failed = max(0, $urls->count() - $plugin->getMaxUrlImports());

        foreach ($urls->take($plugin->getMaxUrlImports()) as $url) {
            try {
                $this->urlGuard->assertSafe($url, resolveDns: true);
                $urlHash = hash('sha256', $url);

                if ($fileModelClass::query()->where('source_url_hash', $urlHash)->exists()) {
                    $skipped++;

                    continue;
                }

                $metadata = $this->metadataFromUrl($url);
                /** @var Model $file */
                $file = $fileModelClass::create([
                    'folder_id' => $folderId,
                    'uploaded_by_user_id' => $userId,
                    'name' => $metadata['name'],
                    'caption' => $caption,
                    'alt_text' => $altText,
                    'source_url' => $url,
                    'source_url_hash' => $urlHash,
                    'extension' => $metadata['extension'],
                    'mime_type' => $metadata['mime_type'],
                ]);

                if ($tags !== []) {
                    $tagIds = collect($tags)
                        ->filter(fn (mixed $name): bool => is_string($name) && $name !== '')
                        ->map(fn (string $name) => $tagModelClass::firstOrCreate(['name' => $name])->id)
                        ->all();

                    $file->tags()->sync($tagIds);
                }

                $imported++;
            } catch (Throwable) {
                $failed++;
            }
        }

        return compact('imported', 'skipped', 'failed');
    }

    protected function metadataFromUrl(string $url): array
    {
        $path = rawurldecode((string) parse_url($url, PHP_URL_PATH));
        $filename = basename($path);
        $extension = strtolower(pathinfo($filename, PATHINFO_EXTENSION));
        $name = pathinfo($filename, PATHINFO_FILENAME);

        if ($name === '' || $name === '.' || $name === '/') {
            $name = 'remote-'.Str::lower(Str::random(8));
        }

        return [
            'name' => Str::limit($name, 255, ''),
            'extension' => $extension !== '' ? Str::limit($extension, 32, '') : null,
            'mime_type' => $this->mimeTypeFromExtension($extension),
        ];
    }

    protected function mimeTypeFromExtension(string $extension): string
    {
        return match ($extension) {
            'jpg', 'jpeg' => 'image/jpeg',
            'png' => 'image/png',
            'gif' => 'image/gif',
            'webp' => 'image/webp',
            'svg' => 'image/svg+xml',
            'pdf' => 'application/pdf',
            default => 'application/octet-stream',
        };
    }
}
