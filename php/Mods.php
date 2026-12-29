<?php

declare(strict_types=1);

namespace Hytale;

use Illuminate\Support\Facades\Cache;

/**
 * Mods are archives (.jar, .zip) or folders with a manifest.json in the folder "mods". Beside them lie folders with the data of mods, which are no mods.
 * One that is switched off lies in our own folder, and one that was deleted or replaced lies there too, until somebody deletes it for good.
 * "on/Name.jar" names one here.
 */
final readonly class Mods
{
    public const string OFF = ServerFiles::OURS.'/mods-off';

    public const string GONE = ServerFiles::OURS.'/mods-gone';

    public const string NOTES = ServerFiles::OURS.'/mods';

    public const string ARRIVALS = ServerFiles::OURS.'/arrivals/mods';

    private const int MOST = 500;

    public function __construct(private Place $place) {}

    /** @return array{string, string} on or off, its name */
    public static function parts(string $id): array
    {
        throw_unless(preg_match('~^(on|off)/([^/]{1,200})$~Du', $id, $part) === 1 && self::named($part[2]), new Refused('gone', 404));

        return [$part[1], $part[2]];
    }

    public static function named(string $name): bool
    {
        return preg_match('~^[^/\\\\\x00-\x1f\x7f.][^/\\\\\x00-\x1f\x7f]{0,199}$~Du', $name) === 1;
    }

    public static function archive(string $name): bool
    {
        return preg_match('/^[^\/\\\\\x00-\x1f]{1,195}\.(?:jar|zip)$/Diu', $name) === 1 && ! str_contains($name, '..') && $name[0] !== '.';
    }

    public function base(string $state): string
    {
        return $state === 'on' ? $this->place->mods() : self::OFF;
    }

    public function path(string $id): string
    {
        [$state, $name] = self::parts($id);
        $path = $this->base($state)."/$name";
        throw_unless($this->place->files->has($path), new Refused('gone', 404));

        return $path;
    }

    /** @return list<array<string, mixed>> */
    public function all(float $seconds = 20): array
    {
        $until = microtime(true) + $seconds;
        $all = [];
        foreach (['on', 'off'] as $state) {
            foreach ($this->place->files->in($this->base($state)) as $name => $entry) {
                $name = (string) $name;
                if (! self::named($name) || ($entry['folder'] ? ! $this->place->files->has($this->base($state)."/$name/manifest.json") : ! self::archive($name))) {
                    continue;
                }
                throw_if(count($all) >= self::MOST, new Refused('crowded'));
                $all[] = ['id' => "$state/$name", 'file' => $name, 'on' => $state === 'on', 'kind' => $entry['folder'] ? 'folder' : strtolower(substr($name, -3)), 'size' => $entry['folder'] ? null : $entry['size']]
                    + $this->about($state, $name, $entry, $until);
            }
        }
        usort($all, fn (array $one, array $other): int => strcasecmp((string) $one['name'], (string) $other['name']) ?: strcmp($one['id'], $other['id']));

        return $all;
    }

    /** @param array{size: int, changed: string, folder: bool} $entry @return array<string, mixed> */
    private function about(string $state, string $name, array $entry, float $until): array
    {
        $path = $this->base($state)."/$name";
        // The same file with the same time holds the same words, wherever it was moved: it is fetched once.
        $key = 'hytale:mod:'.md5("{$this->place->server->uuid}/$name/{$entry['size']}/{$entry['changed']}");
        $said = Cache::get($key);
        if ($said === null) {
            if (microtime(true) > $until) {
                return ['read' => false] + self::words(null, $name) + $this->note($name);
            }
            try {
                $found = $entry['folder'] ? Jar::words($this->place->files->text("$path/manifest.json", 400_000) ?? '') : Jar::manifest($this->place->files, $path, 25);
            } catch (Refused) {
                $found = null;
            }
            $said = ['whole' => $found !== null] + self::words($found, $name);
            Cache::put($key, $said, 86_400 * 30);
        }

        return ['read' => true] + $said + $this->note($name);
    }

    /** What a mod says about itself. It comes from a stranger: only plain, short words are kept. @param array<string, mixed>|null $from @return array<string, mixed> */
    public static function words(?array $from, string $file): array
    {
        $word = fn (string $key, int $most): ?string => is_string($from[$key] ?? null) && ($text = Store::plain($from[$key], $most)) !== '' ? $text : null;
        [$group, $name] = [$word('Group', 100), $word('Name', 100)];
        $needs = is_array($from['Dependencies'] ?? null) ? array_filter(array_map(strval(...), array_keys($from['Dependencies'])), fn (string $one): bool => mb_strlen($one) <= 200 && ! str_starts_with($one, 'Hytale:')) : [];
        $by = is_array($from['Authors'] ?? null) ? array_filter(array_map(fn (mixed $one): ?string => is_array($one) && is_string($one['Name'] ?? null) ? Store::plain($one['Name'], 60) : null, $from['Authors'])) : [];

        // No game ever had the version "0.0.0" (seen in real mods): it says nothing about the game.
        return ['key' => $group !== null && $name !== null ? "$group:$name" : null, 'name' => $name ?? (string) preg_replace('/\.(?:jar|zip)$/iD', '', $file), 'group' => $group, 'version' => $word('Version', 40), 'about' => $word('Description', 300),
            'range' => $word('ServerVersion', 300) === '0.0.0' ? null : $word('ServerVersion', 300), 'by' => implode(', ', array_slice(array_values($by), 0, 4)) ?: null, 'needs' => array_values(array_slice($needs, 0, 40)), 'sleeps' => ($from['DisabledByDefault'] ?? false) === true, 'whole' => $from !== null];
    }

    /** What we wrote down when we fetched it. @return array{project: ?string, games: list<string>} */
    private function note(string $name): array
    {
        $note = json_decode($this->place->files->text(self::NOTES.'/'.md5($name).'.json', 20_000) ?? '', true, 8);

        return ['project' => is_string($note['project'] ?? null) && preg_match(Store::ID, $note['project']) === 1 ? $note['project'] : null,
            'games' => array_values(array_slice(array_filter(is_array($note['games'] ?? null) ? $note['games'] : [], fn (mixed $one): bool => is_string($one) && Semver::parse($one) !== null), 0, 100))];
    }

    /** @param list<string> $games */
    public static function sign(ServerFiles $files, string $name, string $project, array $games): void
    {
        Keep::put($files, self::NOTES.'/'.md5($name).'.json', json_encode(['file' => $name, 'project' => $project, 'games' => $games], JSON_THROW_ON_ERROR | JSON_INVALID_UTF8_SUBSTITUTE | JSON_UNESCAPED_SLASHES));
    }

    /** The game knows a mod by group and name, whatever its file is called. @param list<array<string, mixed>> $all @return list<array<string, mixed>> */
    public static function same(array $all, ?string $key, string $file): array
    {
        return array_values(array_filter($all, fn (array $one): bool => $one['file'] === $file || ($key !== null && $one['key'] !== null && strcasecmp($one['key'], $key) === 0)));
    }

    /** Mods the config of the server switches off by name. @return array<string, bool> */
    public function told(): array
    {
        $said = rescue(fn (): mixed => Doc::read($this->place->files, $this->place->at('config.json'), false)?->get(['Mods']), null, false);
        $all = [];
        foreach ($said instanceof \stdClass ? get_object_vars($said) : [] as $key => $one) {
            is_bool($one->Enabled ?? null) && $all[strtolower((string) $key)] = $one->Enabled;
        }

        return $all;
    }

    /** @return list<array{id: string, name: string, at: string}> */
    public function gone(): array
    {
        $all = [];
        foreach ($this->place->files->in(self::GONE) as $stamp => $entry) {
            if ($entry['folder'] && preg_match(Keep::STAMP, (string) $stamp) === 1) {
                foreach (array_keys($this->place->files->in(self::GONE."/$stamp")) as $name) {
                    self::named((string) $name) && $all["$stamp/$name"] = ['id' => (string) $stamp, 'name' => (string) $name, 'at' => Keep::when((string) $stamp)];
                }
            }
        }
        krsort($all);

        return array_values($all);
    }

    /** @return list<array{name: string, kind: string, size: int, changed: string}> */
    public function arrivals(): array
    {
        $all = array_filter($this->place->files->in(self::ARRIVALS), fn (array $entry): bool => ! $entry['folder'] && self::archive($entry['name']));

        return array_values(array_map(fn (array $entry): array => ['name' => $entry['name'], 'kind' => 'zip', 'size' => $entry['size'], 'changed' => $entry['changed']], $all));
    }

    /** Files with settings of mods, in their folders with data. @return list<array{file: string, size: int, changed: string}> */
    public function configs(): array
    {
        $all = [];
        foreach ($this->place->files->in($this->place->mods()) as $name => $entry) {
            if (! $entry['folder'] || ! self::named((string) $name) || count($all) >= self::MOST) {
                continue;
            }
            $in = $this->place->files->in($this->place->mods()."/$name");
            if (isset($in['manifest.json'])) {
                continue;
            }
            foreach ($in as $below => $one) {
                $file = "$name/$below";
                $one['folder'] || ! self::config($file) || $all[] = ['file' => $file, 'size' => $one['size'], 'changed' => $one['changed']];
            }
        }
        usort($all, fn (array $one, array $other): int => strcasecmp($one['file'], $other['file']));

        return $all;
    }

    public static function config(string $file): bool
    {
        $parts = explode('/', $file);

        return count($parts) === 2 && array_all($parts, self::named(...)) && preg_match('/\.json$/iD', $file) === 1 && strlen($file) <= 300;
    }
}
