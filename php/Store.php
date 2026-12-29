<?php

declare(strict_types=1);

namespace Hytale;

use Illuminate\Support\Facades\Cache;
use Throwable;

/** Modtale, where mods for Hytale are published. Its public addresses need no key and allow sixty questions a minute; only its own hosts are ever asked. */
final class Store
{
    private const string HOME = 'https://api.modtale.net/api/v1';

    private const string FILES = 'https://cdn.modtale.net/';

    public const string ID = '/^[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}$/D';

    public const string VERSION = '/^[\w.+-]{1,60}$/D';

    private const array ORDERS = ['popular' => 'downloads', 'updated' => 'updated', 'new' => 'newest'];

    /** Mods with code, with data, and with pictures and sounds. Whole worlds and packs of many mods are something else. */
    public const array KINDS = ['PLUGIN', 'DATA', 'ART'];

    private const int MOST = 40;

    private const int LARGEST = 250_000_000;

    private static function ask(string $path, int $keep = 600): array
    {
        $key = 'hytale:store:'.md5($path);
        $known = Cache::get($key);
        if (is_array($known)) {
            return $known;
        }
        // Modtale now and then answers with nothing at all, or not in time. Asked once more it does.
        $found = self::once($path, 12) ?? self::once($path, 8);
        throw_unless(is_array($found), new Refused('store', 422));
        Cache::put($key, $found, $keep);

        return $found;
    }

    /** One question to Modtale: null when no usable answer came. */
    private static function once(string $path, int $seconds): ?array
    {
        try {
            $answer = Outside::to(self::HOME.$path, $seconds)->withOptions(['progress' => function (mixed $all, mixed $now): void {
                throw_if($now > 8_000_000, new Refused('store', 422));
            }])->acceptJson()->get(self::HOME.$path);
        } catch (Throwable) {
            return null;
        }
        throw_if($answer->status() === 404, new Refused('store_gone', 404));
        throw_if($answer->status() === 429, new Refused('store_busy', 429));
        $found = $answer->successful() ? json_decode($answer->body(), true, 24) : null;

        return is_array($found) ? $found : null;
    }

    public static function plain(mixed $text, int $most): string
    {
        return is_string($text) ? mb_substr(trim((string) preg_replace('/[\p{Cc}\p{Cf}\s]+/u', ' ', html_entity_decode(mb_scrub($text), ENT_QUOTES | ENT_HTML5, 'UTF-8'))), 0, $most) : '';
    }

    /** @return array<string, mixed>|null */
    private static function one(mixed $one): ?array
    {
        if (! is_array($one) || ! is_string($one['id'] ?? null) || preg_match(self::ID, $one['id']) !== 1) {
            return null;
        }

        return ['id' => $one['id'], 'title' => self::plain($one['title'] ?? '', 120) ?: $one['id'], 'by' => self::plain($one['author'] ?? '', 80), 'about' => self::plain($one['description'] ?? '', 300), 'kind' => in_array($one['classification'] ?? null, self::KINDS, true) ? $one['classification'] : null,
            'downloads' => is_int($one['downloadCount'] ?? null) ? $one['downloadCount'] : 0, 'updated' => self::when($one['updatedAt'] ?? null)];
    }

    /** Its times are in UTC and do not say so. */
    private static function when(mixed $time): ?string
    {
        return is_string($time) && preg_match('/^(\d{4}-\d\d-\d\d)(?:T(\d\d:\d\d:\d\d))?/', $time, $part) === 1 ? $part[1].'T'.($part[2] ?? '00:00:00').'Z' : null;
    }

    /** @return array{count: int, results: list<array<string, mixed>>, more: bool} */
    public static function search(string $words, int $page, string $order, string $kind, ?string $version): array
    {
        $found = self::ask('/projects?'.http_build_query(array_filter(['size' => 20, 'page' => $page - 1, 'sort' => self::ORDERS[$order] ?? self::ORDERS['popular'], 'classification' => in_array($kind, self::KINDS, true) ? $kind : 'PLUGIN', 'search' => $words, 'gameVersion' => $version], fn (mixed $one): bool => $one !== null && $one !== '')));
        $all = array_values(array_filter(array_map(self::one(...), is_array($found['content'] ?? null) ? $found['content'] : []), fn (?array $one): bool => $one !== null && $one['kind'] !== null));

        return ['count' => (int) ($found['totalElements'] ?? count($all)), 'results' => $all, 'more' => $page < (int) ($found['totalPages'] ?? 0)];
    }

    /** @return array<string, mixed> */
    public static function about(string $id): array
    {
        throw_unless(preg_match(self::ID, $id) === 1, new Refused('store_gone', 404));
        $one = self::one(self::ask("/projects/$id")) ?? throw new Refused('store', 422);
        throw_if($one['kind'] === null, new Refused('store_gone', 404));

        return $one + ['page' => "https://modtale.net/mod/$id"];
    }

    /** The newest first. @return list<array<string, mixed>> */
    public static function versions(string $id): array
    {
        throw_unless(preg_match(self::ID, $id) === 1, new Refused('store_gone', 404));
        $all = [];
        foreach ((array) (self::ask("/projects/$id/versions")['versions'] ?? []) as $one) {
            $file = $one['fileUrl'] ?? null;
            if (! is_array($one) || ! is_string($one['versionNumber'] ?? null) || preg_match(self::VERSION, $one['versionNumber']) !== 1 || ! is_string($file) || self::url($file) === null) {
                continue;
            }
            $needs = array_filter(is_array($one['dependencies'] ?? null) ? $one['dependencies'] : [], fn (mixed $need): bool => is_array($need) && is_string($need['projectId'] ?? null) && preg_match(self::ID, $need['projectId']) === 1);
            $all[] = ['version' => $one['versionNumber'], 'channel' => in_array($one['channel'] ?? null, ['RELEASE', 'BETA', 'ALPHA'], true) ? $one['channel'] : 'RELEASE', 'at' => self::when($one['releaseDate'] ?? null), 'path' => $file, 'key' => self::plain($one['manifestId'] ?? '', 200) ?: null,
                'games' => array_values(array_filter(is_array($one['gameVersions'] ?? null) ? $one['gameVersions'] : [], fn (mixed $game): bool => is_string($game) && preg_match(self::VERSION, $game) === 1)),
                'needs' => array_values(array_map(fn (array $need): array => ['id' => $need['projectId'], 'title' => self::plain($need['projectTitle'] ?? '', 120), 'must' => ! in_array($need['dependencyType'] ?? 'REQUIRED', ['OPTIONAL', 'EMBEDDED', 'INCOMPATIBLE'], true)], $needs)),
                'against' => array_values(array_filter(is_array($one['incompatibleProjectIds'] ?? null) ? $one['incompatibleProjectIds'] : [], fn (mixed $other): bool => is_string($other) && preg_match(self::ID, $other) === 1))];
        }
        usort($all, fn (array $one, array $other): int => strcmp((string) $other['at'], (string) $one['at']));

        return array_slice($all, 0, 60);
    }

    /** The version to take: the newest finished one that names this version of the game, else the newest finished one, else the newest. @param list<array<string, mixed>> $all @return array<string, mixed> */
    public static function best(array $all, ?string $game): array
    {
        $done = array_values(array_filter($all, fn (array $one): bool => $one['channel'] === 'RELEASE')) ?: $all;

        return ($game === null ? null : array_find($done, fn (array $one): bool => in_array($game, $one['games'], true))) ?? $done[0] ?? throw new Refused('store_gone', 404);
    }

    /**
     * A mod with all it needs, what is needed first.
     *
     * @return list<array<string, mixed>>
     */
    public static function tree(string $id, ?string $version, ?string $game): array
    {
        $done = [];
        $end = microtime(true) + 40;
        $walk = function (string $id, ?string $version) use (&$walk, &$done, $end, $game): void {
            if (array_key_exists($id, $done)) {
                return;
            }
            throw_if(count($done) >= self::MOST, new Refused('crowded', 422));
            throw_if(microtime(true) > $end, new Refused('store', 422));
            $done[$id] = null;
            $about = self::about($id);
            $all = self::versions($id);
            $one = $version === null ? self::best($all, $game) : array_find($all, fn (array $one): bool => $one['version'] === $version) ?? throw new Refused('store_gone', 404);
            foreach ($one['needs'] as $need) {
                $need['must'] && $walk($need['id'], null);
            }
            // Again at the end, so that what it needs stands before it.
            unset($done[$id]);
            $done[$id] = ['id' => $id, 'title' => $about['title'], 'by' => $about['by'], 'kind' => $about['kind']] + $one;
        };
        $walk($id, $version);

        return array_values(array_filter($done));
    }

    /** Which project a mod belongs to that came here another way: only one whose own name is the same. */
    public static function known(string $key, string $name): ?string
    {
        $found = Cache::remember('hytale:known:'.md5(strtolower($key)), 86_400, function () use ($key, $name): string {
            foreach (self::KINDS as $kind) {
                foreach (array_slice(self::search($name, 1, 'popular', $kind, null)['results'], 0, 3) as $one) {
                    if (array_any(self::versions($one['id']), fn (array $version): bool => $version['key'] !== null && strcasecmp($version['key'], $key) === 0)) {
                        return $one['id'];
                    }
                }
            }

            return '';
        });

        return $found === '' ? null : $found;
    }

    /** Null: this is no file of Modtale. */
    private static function url(string $path): ?string
    {
        return preg_match('~^files/[a-z]{1,20}/[^/\\\\\x00-\x1f\x7f?#%]{1,250}\.(?:jar|zip)$~Diu', $path) === 1 && ! str_contains($path, '..') ? self::FILES.implode('/', array_map(rawurlencode(...), explode('/', $path))) : null;
    }

    /** The name of the file on the server, without the number the shop puts in front. */
    public static function called(string $path): string
    {
        $name = (string) preg_replace('/^[0-9a-f]{8}(?:-[0-9a-f]{4}){3}-[0-9a-f]{12}-/', '', basename($path));
        $name = ltrim((string) preg_replace('/[^\p{L}\p{N} ._+()-]+/u', '_', $name), '. ');

        return Mods::archive($name) ? $name : throw new Refused('store', 422);
    }

    /** @return array{url: string, size: int} */
    public static function file(string $path, int $room): array
    {
        $url = self::url($path) ?? throw new Refused('store', 422);
        try {
            $answer = Outside::to($url)->head($url);
        } catch (Throwable) {
            throw new Refused('store', 422);
        }
        throw_if($answer->status() === 404, new Refused('store_gone', 404));
        $size = (int) $answer->header('Content-Length');
        throw_unless($answer->successful() && $size > 0, new Refused('store', 422));
        throw_if($size > min(self::LARGEST, $room), new Refused('fetch_large', 422));

        return ['url' => $url, 'size' => $size];
    }
}
