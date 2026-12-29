<?php

declare(strict_types=1);

namespace Hytale;

use Illuminate\Support\Facades\Cache;
use Pterodactyl\Services\Extensions\ExtensionSettings;
use Throwable;

/** Which versions of the game there are. The makers of Hytale publish the server as a library too, and that list can be read without signing in. */
final class News
{
    private const string HOME = 'https://maven.hytale.com';

    public static function on(): bool
    {
        return (bool) (new ExtensionSettings('hytale')->get('news') ?? true);
    }

    /** @return array{versions: list<string>, at: ?string}|null the newest first; null: not asked, or no answer */
    public static function all(string $line): ?array
    {
        if (! self::on()) {
            return null;
        }
        $key = 'hytale:news:'.$line;
        $known = Cache::get($key);
        if ($known === null) {
            try {
                $url = self::HOME."/$line/com/hypixel/hytale/Server/maven-metadata.xml";
                $answer = Outside::to($url, 8)->withOptions(['progress' => function (mixed $all, mixed $now): void {
                    throw_if($now > 2_000_000, new Refused('store', 422));
                }])->get($url);
                $known = $answer->successful() ? self::read($answer->body()) : [];
            } catch (Throwable) {
                $known = [];
            }
            Cache::put($key, $known, $known === [] ? 300 : 3600);
        }

        return $known === [] ? null : $known;
    }

    /** @return array{versions: list<string>, at: ?string}|array{} */
    public static function read(string $xml): array
    {
        preg_match_all('~<version>\s*([\w.+-]{1,60})\s*</version>~', $xml, $found);
        $all = array_values(array_unique(array_filter($found[1], fn (string $one): bool => Semver::parse($one) !== null)));
        if ($all === []) {
            return [];
        }
        usort($all, fn (string $one, string $other): int => Semver::compare($other, $one) ?? 0);
        $at = preg_match('~<lastUpdated>\s*(\d{4})(\d\d)(\d\d)(\d\d)(\d\d)(\d\d)\s*</lastUpdated>~', $xml, $part) === 1 ? "$part[1]-$part[2]-$part[3]T$part[4]:$part[5]:$part[6]Z" : null;

        return ['versions' => $all, 'at' => $at];
    }

    public static function newest(string $line): ?string
    {
        return self::all($line)['versions'][0] ?? null;
    }
}
