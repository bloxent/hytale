<?php

declare(strict_types=1);

namespace Hytale;

use Illuminate\Support\Facades\Cache;

/** Which version of the game lies on the server, and which one the next start will run. */
final class Installed
{
    /** @return array{version: ?string, changed: ?string} */
    public static function of(Place $place): array
    {
        $jar = array_find([$place->at('HytaleServer.jar'), 'Server/HytaleServer.jar', 'HytaleServer.jar'], $place->files->has(...));
        $entry = $jar === null ? null : $place->files->in(ServerFiles::above($jar))[basename($jar)];
        $said = $entry === null ? null : Cache::remember('hytale:jar:'.md5("{$place->server->uuid}/$jar/{$entry['size']}/{$entry['changed']}"), 86_400, fn (): string => Jar::version($place->files, $jar) ?? '');
        if ($said === null || $said === '') {
            // The images of the eggs write down what they fetched.
            foreach (['version', 'version.txt'] as $file) {
                $text = trim((string) $place->files->text($file, 200));
                if (preg_match('/^v?(\d[\w.+-]{0,59})$/D', $text, $part) === 1) {
                    $said = $part[1];
                    break;
                }
            }
        }

        return ['version' => $said ?: null, 'changed' => $entry['changed'] ?? null];
    }

    /** Null: nobody can say. */
    public static function next(Place $place, ?string $now): ?string
    {
        return match ($place->way()) {
            'always', 'on' => News::newest($place->line()),
            'held' => $place->said('SERVER_VERSION'),
            default => $now,
        };
    }

    public static function newer(?string $newest, ?string $now): bool
    {
        return $newest !== null && $now !== null && (Semver::compare($newest, $now) ?? 0) > 0;
    }
}
