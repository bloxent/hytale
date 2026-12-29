<?php

declare(strict_types=1);

namespace Hytale;

use Pterodactyl\Models\Server;

/**
 * Worlds are folders in universe/worlds, each with its own config.json. The game loads all of them, so none is touched while it runs. Nothing is written
 * over or deleted at once: what goes away becomes a copy. A copy holds one world, or everything: all worlds, the players, the lists and the settings.
 */
final class Worlds
{
    public const string COPIES = ServerFiles::OURS.'/worlds';

    public const string ARRIVALS = ServerFiles::OURS.'/arrivals/worlds';

    public const string UNPACKED = ServerFiles::OURS.'/unpacked';

    /** A name somebody gives here. */
    public const string NEW = '/^[A-Za-z0-9](?:[A-Za-z0-9 _-]{0,38}[A-Za-z0-9])?$/D';

    /** What belongs to a copy of everything besides the worlds and players. The sign-in of the server is not among it. */
    public const array BESIDE = ['config.json', 'permissions.json', 'bans.json', 'whitelist.json'];

    private const int DEEP = 9;

    /** How many are measured in one look. */
    private const int MEASURED = 12;

    public function __construct(private readonly Place $place, private readonly Sheet $sheet) {}

    public static function named(string $name): bool
    {
        return preg_match('~^[^/\\\\\x00-\x1f\x7f.:*?"<>|\s-][^/\\\\\x00-\x1f\x7f:*?"<>|]{0,99}$~Du', $name) === 1 && ! str_ends_with($name, ' ');
    }

    /** The most an archive may unpack to: no more than the disk of the server takes. */
    public static function room(Server $server): int
    {
        return min(100_000_000_000, $server->disk > 0 ? $server->disk * 1_048_576 : 100_000_000_000);
    }

    public function there(string $name): bool
    {
        return self::named($name) && ($this->place->files->in($this->place->worlds())[$name]['folder'] ?? false);
    }

    /** @return list<string> */
    public function names(): array
    {
        return array_values(array_filter(array_map(strval(...), array_keys($this->place->files->in($this->place->worlds()))), $this->there(...)));
    }

    public function used(): string
    {
        return $this->sheet->used();
    }

    /** @return list<array<string, mixed>> */
    public function all(): array
    {
        $all = [];
        foreach ($this->names() as $name) {
            $folder = $this->place->worlds()."/$name";
            $one = ['name' => $name, 'title' => null, 'used' => $name === $this->used(), 'size' => null, 'changed' => $this->place->files->in($this->place->worlds())[$name]['changed'], 'seed' => null, 'mode' => null, 'pvp' => null, 'store' => null, 'whole' => false];
            if (count($all) < self::MEASURED) {
                try {
                    $doc = Doc::read($this->place->files, "$folder/config.json", false);
                    $word = fn (array $path): ?string => is_string($said = $doc?->get($path)) && $said !== '' ? mb_substr(mb_scrub($said), 0, 100) : null;
                    $seed = $doc?->get(['Seed']);
                    $one = ['title' => $word(['DisplayName']), 'whole' => $doc !== null, 'seed' => is_int($seed) ? (string) $seed : null, 'mode' => $word(['GameMode']), 'pvp' => ($doc?->get(['IsPvpEnabled']) ?? false) === true, 'store' => $word(['ChunkStorage', 'Type'])] + $one;
                } catch (Refused) {
                    // A file the game could not read either. The world is shown, and the word "whole" says the rest.
                }
                // Too many files to count is no reason to show nothing.
                $one['size'] = rescue(fn (): int => (int) array_sum($this->place->files->tree($folder, [], self::DEEP)), null, false);
            }
            $all[] = $one;
        }
        usort($all, fn (array $one, array $other): int => [$other['used'], $other['changed']] <=> [$one['used'], $one['changed']]);

        return $all;
    }

    /** What a copy of everything takes, seen from the folder of the game. @return list<string> */
    public function pieces(): array
    {
        $universe = $this->place->universe();
        $home = $this->place->at('universe');
        // Told to keep its worlds elsewhere, the game has two places, and one archive holds one.
        $names = $universe === $home ? ['universe', ...self::BESIDE] : [basename($universe)];

        return array_values(array_filter($names, fn (string $name): bool => $this->place->files->has(ltrim(ServerFiles::above($universe)."/$name", '/'))));
    }

    public function home(): string
    {
        return ServerFiles::above($this->place->universe());
    }

    /** @param list<string> $names @return array<string, int> path below the folder => size */
    public function sizes(string $folder, array $names): array
    {
        $in = $this->place->files->in($folder);
        $all = [];
        foreach ($names as $name) {
            if ($in[$name]['folder'] ?? false) {
                foreach ($this->place->files->tree(ltrim("$folder/$name", '/'), [], self::DEEP) as $below => $size) {
                    $all["$name/$below"] = $size;
                }
            } elseif (isset($in[$name])) {
                $all[$name] = $in[$name]['size'];
            }
        }

        return $all;
    }

    /**
     * Worlds in an unpacked folder: folders with a config.json that lie in a folder "worlds", or are all there is.
     *
     * @return list<array{name: string, in: string}>
     */
    public function find(string $folder, string $called, int $deep = 5): array
    {
        $in = $this->place->files->in($folder);
        if (isset($in['config.json']) && ! $in['config.json']['folder'] && ! ($in['universe']['folder'] ?? false) && ! ($in['worlds']['folder'] ?? false)) {
            return [['name' => $called, 'in' => $folder]];
        }
        if ($deep === 0) {
            return [];
        }
        $all = [];
        // Where the game's own order is there, nothing else is looked through.
        $ways = array_values(array_filter(['universe', 'worlds'], fn (string $one): bool => $in[$one]['folder'] ?? false));
        foreach ($ways ?: array_map(strval(...), array_keys(array_filter($in, fn (array $entry): bool => $entry['folder']))) as $name) {
            $name === '__MACOSX' || $all = [...$all, ...$this->find("$folder/$name", $name, $deep - 1)];
            throw_if(count($all) > 500, new Refused('crowded'));
        }

        return $all;
    }

    /** The folder in an unpacked archive that holds the folder "worlds". */
    public function universe(string $folder, int $deep = 3): ?string
    {
        $in = $this->place->files->in($folder);
        if ($in['worlds']['folder'] ?? false) {
            return $folder;
        }
        foreach ($deep === 0 ? [] : array_keys(array_filter($in, fn (array $entry): bool => $entry['folder'])) as $name) {
            $found = $this->universe("$folder/$name", $deep - 1);
            if ($found !== null) {
                return $found;
            }
        }

        return null;
    }

    public static function archive(string $name): bool
    {
        return preg_match('/^[^\/\\\\\x00-\x1f]{1,200}\.zip$/Diu', $name) === 1 && ! str_contains($name, '..') && $name[0] !== '.';
    }

    /** What was uploaded or put there by SFTP. @return list<array{name: string, kind: string, size: int, changed: string}> */
    public function arrivals(): array
    {
        $in = array_filter($this->place->files->in(self::ARRIVALS), fn (array $entry): bool => ! $entry['folder'] && self::archive($entry['name']));

        return array_values(array_map(fn (array $entry): array => ['name' => $entry['name'], 'kind' => 'zip', 'size' => $entry['size'], 'changed' => $entry['changed']], $in));
    }

    /** The name of one of the game's own backups, "archive/2026-12-28_10-00-00.zip" among them. */
    public static function auto(string $name): bool
    {
        return preg_match('~^(?:archive/)?\d{4}-\d\d-\d\d_\d\d-\d\d-\d\d\.zip$~D', $name) === 1;
    }

    /** What the game packed itself. @return array{on: bool, busy: bool, all: list<array{id: string, at: string, size: int}>} on: it knows a place for them */
    public function autos(): array
    {
        $folder = $this->place->backups();
        $all = [];
        $busy = false;
        foreach ($folder === null ? [] : ['', 'archive/'] as $part) {
            foreach ($this->place->files->in(rtrim("$folder/$part", '/')) as $name => $entry) {
                $busy = $busy || str_ends_with((string) $name, '.zip.tmp');
                if (! $entry['folder'] && self::auto($part.$name)) {
                    // The name is the time of the server, whose zone nobody here knows; the file has its own.
                    $all[] = ['id' => $part.$name, 'at' => $entry['changed'], 'size' => $entry['size']];
                }
            }
        }
        usort($all, fn (array $one, array $other): int => strcmp($other['at'], $one['at']));

        return ['on' => $folder !== null, 'busy' => $busy, 'all' => array_slice($all, 0, 100)];
    }

    /** @return list<array<string, mixed>> */
    public function copies(): array
    {
        $all = [];
        foreach ($this->place->files->in(self::COPIES) as $stamp => $entry) {
            $note = $entry['folder'] && preg_match(Keep::STAMP, (string) $stamp) === 1 ? $this->note((string) $stamp) : null;
            if ($note !== null) {
                $all[] = ['id' => (string) $stamp, 'at' => $note['at'], 'of' => $note['of'], 'why' => $note['why'], 'by' => $note['by'], 'packed' => $note['packed'], 'version' => $note['version'], 'worlds' => self::within($note['files']),
                    'size' => $this->place->files->size(self::COPIES."/$stamp/world.tar.gz") ?? array_sum($note['files'])];
            }
        }
        usort($all, fn (array $one, array $other): int => strcmp($other['id'], $one['id']));

        return $all;
    }

    /** The worlds in a copy of everything. @param array<string, int> $files @return list<string> */
    private static function within(array $files): array
    {
        $all = [];
        foreach (array_keys($files) as $path) {
            preg_match('~^[^/]+/worlds/([^/]+)/config\.json$~D', (string) $path, $part) === 1 && $all[$part[1]] = true;
        }

        return array_map(strval(...), array_keys($all));
    }

    /** "of": a world, or empty for everything. @return array{of: string, why: string, by: ?string, at: string, packed: bool, version: ?string, files: array<string, int>}|null null: no copy, or one that is not finished */
    public function note(string $stamp): ?array
    {
        throw_unless(preg_match(Keep::STAMP, $stamp) === 1, new Refused('gone', 404));
        $note = json_decode($this->place->files->text(self::COPIES."/$stamp/note.json", 10_000_000) ?? '', true, 8);
        // The file lies where people can write: it is not believed.
        if (! is_array($note) || ! is_string($note['of'] ?? null) || ! is_array($note['files'] ?? null) || ($note['of'] !== '' && ! self::named($note['of']))) {
            return null;
        }
        $files = array_filter($note['files'], fn (mixed $size, int|string $path): bool => is_int($size) && ! str_contains((string) $path, '..'), ARRAY_FILTER_USE_BOTH);

        return ['of' => $note['of'], 'why' => in_array($note['why'] ?? null, ['hand', 'plan', 'update', 'back', 'gone'], true) ? $note['why'] : 'hand', 'by' => is_string($note['by'] ?? null) ? mb_substr($note['by'], 0, 100) : null,
            'at' => Keep::when($stamp), 'packed' => ($note['packed'] ?? true) === true, 'version' => is_string($note['version'] ?? null) ? mb_substr($note['version'], 0, 40) : null, 'files' => $files];
    }

    /** @param array<string, int> $files */
    public function sign(string $stamp, string $of, string $why, ?string $by, bool $packed, array $files): void
    {
        $version = rescue(fn (): ?string => Installed::of($this->place)['version'], null, false);
        Keep::put($this->place->files, self::COPIES."/$stamp/note.json", json_encode(['of' => $of, 'why' => $why, 'by' => $by, 'packed' => $packed, 'version' => $version, 'files' => (object) $files], JSON_THROW_ON_ERROR | JSON_INVALID_UTF8_SUBSTITUTE | JSON_UNESCAPED_SLASHES));
    }

    /** Copies planned restarts and updates made, over the number the owner of the panel chose. Those made by hand and what was replaced or deleted stay. */
    public function tidy(int $most): void
    {
        $old = array_slice(array_values(array_filter($this->copies(), fn (array $copy): bool => in_array($copy['why'], ['plan', 'update'], true))), max(1, $most));
        $old === [] || $this->place->files->remove(...array_map(fn (array $copy): string => self::COPIES."/{$copy['id']}", $old));
    }
}
