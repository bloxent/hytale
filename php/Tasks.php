<?php

declare(strict_types=1);

namespace Hytale;

use Closure;
use Pterodactyl\Exceptions\Http\Connection\DaemonConnectionException;
use Pterodactyl\Facades\Daemon;
use Pterodactyl\Services\Daemon\DaemonConnection;
use Pterodactyl\Services\Extensions\ExtensionSettings;

/**
 * What a job does. Each task may be cut off at any place and is called again with what it noted in "s". It gives back the seconds to wait before it is
 * called again, or null when it is finished.
 *
 * Whatever changes places does it in one way, exchange(): first everything is ready beside, then what was there moves aside, then the new moves in.
 * undo() goes the same way back, from wherever it broke off.
 */
final readonly class Tasks
{
    /** Those that go on while people still play. */
    public const array BEFORE = ['fetch', 'warn'];

    /** Those that only write a file, so that nobody has to wait for the queue. */
    public const array QUICK = ['settings', 'access', 'variable'];

    private const int LONGEST = 3600;

    /** Minutes before the end at which people are told. */
    private const array TELL = [15, 10, 5, 3, 1];

    private ServerFiles $files;

    /** @param Closure(array<string, mixed>): mixed $note keeps the state */
    public function __construct(private Place $place, private Job $job, private Closure $note)
    {
        $this->files = $place->files;
    }

    private function worlds(): Worlds
    {
        return new Worlds($this->place, new Sheet($this->place));
    }

    /** @return array<string, mixed> */
    private function state(): array
    {
        return $this->job->data['s'] ?? [];
    }

    /** Where this job unpacks. */
    private function room(): string
    {
        return Worlds::UNPACKED."/{$this->job->id}-".(int) ($this->job->data['i'] ?? 0);
    }

    /** @param array{sealed: string, world?: ?string} $do */
    public function settings(array $do): ?int
    {
        Sheet::carry($this->place, $do);

        return null;
    }

    /** Who may join and who may do what, in the files of the server. @param array{act: string, list: string, id: string, group: string, why: string} $do */
    public function access(array $do): ?int
    {
        // Read here and not before: only this one entry changes, so two people at once lose nothing.
        $access = new Access($this->place);
        $access->is($do['act'], $do['list'], $do['id'], $do['group']) || $access->change($do['act'], $do['list'], $do['id'], $do['group'], $do['why']);

        return null;
    }

    /** @param array{name: string, value: string} $do */
    public function variable(array $do): ?int
    {
        $this->place->turn($do['name'], $do['value']);

        return null;
    }

    /** Tells the people who play that the server goes down, and waits so long. With nobody on there is nobody to wait for. @param array{minutes: int, text: string} $do */
    public function warn(array $do): ?int
    {
        $s = $this->state() ?: ['end' => time() + $do['minutes'] * 60, 'told' => null];
        $console = new Console($this->place->server);
        if ($console->state() !== 'running' || Story::count(rescue(fn (): array => Story::look($this->place), fn (): array => Story::known($this->place->server), false)) === 0) {
            return null;
        }
        $left = $s['end'] - time();
        if ($left <= 0) {
            return null;
        }
        $minutes = (int) ceil($left / 60);
        $now = array_find([$do['minutes'], ...self::TELL], fn (int $one): bool => $one === $minutes);
        if ($now !== null && $s['told'] !== $now) {
            // The line is on its way before it is noted: a worker that dies in between says it twice, not never.
            $console->send(rtrim('/say '.Say::line(str_replace('{minutes}', (string) $minutes, $do['text']))));
            $s['told'] = $now;
        }
        ($this->note)($s);

        return max(1, min(60, $left % 60 === 0 ? 60 : $left % 60));
    }

    /** Packs a world, or everything, into one archive in our folder. @param array{of: string, why: string} $do */
    public function copy(array $do): ?int
    {
        $s = $this->state();
        $worlds = $this->worlds();
        $all = $do['of'] === '';
        $names = $s['names'] ?? ($all ? $worlds->pieces() : ($worlds->there($do['of']) ? [$do['of']] : []));
        if ($names === [] || ($all && ! $this->files->has($this->place->universe()))) {
            // Before a planned restart there may simply be no world yet.
            throw_if($do['why'] === 'hand', new Refused('gone'));

            return null;
        }
        $made = $this->bundle($all ? $worlds->home() : $this->place->worlds(), $names, ['names' => $names] + $s);
        if (is_int($made)) {
            return $made;
        }
        $stamp = Keep::stamp();
        $this->files->folder(Worlds::COPIES."/$stamp");
        $this->files->move([['from' => $made['path'], 'to' => Worlds::COPIES."/$stamp/world.tar.gz"]]);
        $worlds->sign($stamp, $do['of'], $do['why'], $this->job->user()?->username, true, $made['sizes']);
        in_array($do['why'], ['plan', 'update'], true) && $worlds->tidy((int) (new ExtensionSettings('hytale')->get('copies') ?? 5));

        return null;
    }

    /**
     * One archive of some entries of a folder, made in that folder. The game is off, so nothing in it changes meanwhile.
     *
     * @param  list<string>  $names
     * @param  array<string, mixed>  $s
     * @return int|array{path: string, sizes: array<string, int>} seconds to wait, or what was made
     */
    private function bundle(string $folder, array $names, array $s): int|array
    {
        $list = fn (): array => array_values(array_filter(array_map(strval(...), array_keys($this->files->in($folder))), fn (string $name): bool => str_ends_with($name, '.tar.gz')));
        if (! isset($s['packing'])) {
            $this->files->fresh();
            throw_if($this->worlds()->sizes($folder, $names) === [], new Refused('gone'));
            $s = ['before' => $list(), 'packing' => time()] + $s;
            ($this->note)($s);
            try {
                $this->files->pack($folder, $names);
            } catch (DaemonConnectionException $problem) {
                // Nothing is being packed: asked again, not waited for an hour with the server off.
                ($this->note)(array_diff_key($s, ['packing' => 0]));
                throw $problem;
            }
        }
        $this->files->fresh();
        $made = array_values(array_diff($list(), $s['before']));
        $path = $made === [] ? null : ltrim("$folder/$made[0]", '/');
        $size = $path === null ? 0 : (int) $this->files->size($path);
        if ($size === 0 || $size !== ($s['seen'] ?? null)) {
            throw_if(time() - $s['packing'] > self::LONGEST, new Refused('copy_failed'));
            ($this->note)(['seen' => $size] + $s);

            return 3;
        }

        return ['path' => $path, 'sizes' => $this->worlds()->sizes($folder, $names)];
    }

    /**
     * Unpacks into a folder of our own and looks whether everything arrived.
     *
     * @param  array<string, mixed>  $s  "want": path => size, where it is known
     * @return int|null seconds to wait
     */
    private function unpack(string $archive, string $to, array $s, string $broken): ?int
    {
        if (! isset($s['bringing'])) {
            $this->files->folder($to);
            ($this->note)($s = ['bringing' => time()] + $s);
            try {
                ($this->note)($s = ['told' => $this->files->unpack($archive, $to)] + $s);
            } catch (DaemonConnectionException $problem) {
                throw_if(ServerFiles::refused($problem), new Refused($broken));
                // The node was away or had too much to do: asked again, and the archive is not called broken.
                ($this->note)(array_diff_key($s, ['bringing' => 0]));
                throw $problem;
            }
        }
        $this->files->fresh();
        $there = $this->files->tree($to, [], 12);
        if (isset($s['want'])) {
            if (array_all($s['want'], fn (int $size, string|int $name): bool => ($there[$name] ?? null) === $size)) {
                return null;
            }
            throw_if(($s['told'] ?? false) || time() - $s['bringing'] > self::LONGEST, new Refused($broken));

            return 4;
        }
        $now = md5(json_encode($there) ?: '');
        // Without a word from the node it is finished when nothing grows any more.
        if (! ($s['told'] ?? false) && $now !== ($s['seen'] ?? null)) {
            throw_if(time() - $s['bringing'] > self::LONGEST, new Refused($broken));
            ($this->note)(['seen' => $now] + $s);

            return 8;
        }

        return null;
    }

    /**
     * @param  array{out: list<array{string, string}>, in: list<array{string, string}>}  $swap  each from, to
     */
    private function exchange(array $swap): void
    {
        foreach (['out', 'in'] as $way) {
            $this->files->fresh();
            $moves = [];
            foreach ($swap[$way] as [$from, $to]) {
                if (! $this->files->has($to)) {
                    throw_unless($this->files->has($from), new Refused('gone'));
                    $moves[] = ['from' => $from, 'to' => $to];
                } elseif ($this->files->has($from) && $way === 'in') {
                    // Somebody put something there meanwhile.
                    throw new Refused('there', 409, ['name' => basename($to)]);
                }
            }
            foreach (array_unique(array_map(fn (array $one): string => ServerFiles::above($one['to']), $moves)) as $above) {
                $above === '' || $this->files->folder($above);
            }
            $moves === [] || $this->files->move($moves);
            $this->files->fresh();
            throw_unless(array_all($swap[$way], fn (array $one): bool => $this->files->has($one[1])), new Refused('moved'));
        }
    }

    /** The same way back. Throws when not everything is where it was. @param array<string, mixed> $s */
    public function undo(array $s): void
    {
        $swap = $s['swap'];
        $this->files->fresh();
        $files = $this->files;
        $back = function (array $some) use ($files): void {
            $moves = array_values(array_map(fn (array $one): array => ['from' => $one[1], 'to' => $one[0]], array_filter($some, fn (array $one): bool => $files->has($one[1]) && ! $files->has($one[0]))));
            foreach (array_unique(array_map(fn (array $one): string => ServerFiles::above($one['to']), $moves)) as $above) {
                $above === '' || $files->folder($above);
            }
            $moves === [] || $files->move($moves);
            $files->fresh();
        };
        // The new only came in once everything of before was aside.
        array_all($swap['out'], fn (array $one): bool => $files->has($one[1])) && $back($swap['in']);
        $back($swap['out']);
        throw_unless(array_all($swap['out'], fn (array $one): bool => $files->has($one[0])), new Refused('half'));
        $drop = $swap['drop'] ?? null;
        $drop === null || rescue(fn () => $files->has($drop) && $files->remove($drop), report: false);
    }

    /**
     * Moves only: mods on and off, a mod or a world away and back.
     *
     * @param  array{out?: list<array{string, string}>, in?: list<array{string, string}>, drop?: string, empty?: string}  $do
     */
    public function shift(array $do): ?int
    {
        if (! isset($this->state()['swap'])) {
            foreach ([...($do['out'] ?? []), ...($do['in'] ?? [])] as [$from, $to]) {
                throw_unless($this->files->has($from), new Refused('gone'));
                throw_if($this->files->has($to), new Refused('there', 409, ['name' => basename($to)]));
            }
            ($this->note)(['swap' => ['out' => $do['out'] ?? [], 'in' => $do['in'] ?? [], 'drop' => $do['drop'] ?? null]]);
        }
        $this->exchange($this->state()['swap']);
        // The folder of a time that holds nothing any more.
        isset($do['empty']) && rescue(fn () => $this->files->tree($do['empty'], [], 6) === [] && $this->files->remove($do['empty']), report: false);

        return null;
    }

    /** Signs what goes aside first, so that also half of it can be found again. @param list<string> $names @param list<array{string, string}> $in */
    private function ready(string $of, string $home, array $names, string $why, array $in): void
    {
        $worlds = $this->worlds();
        $stamp = Keep::stamp();
        $names === [] || $worlds->sign($stamp, $of, $why, $this->job->user()?->username, false, $worlds->sizes($home, $names));
        ($this->note)(['swap' => ['out' => array_map(fn (string $name): array => [ltrim("$home/$name", '/'), Worlds::COPIES."/$stamp/files/$name"], $names), 'in' => $in, 'drop' => $names === [] ? null : Worlds::COPIES."/$stamp"]] + $this->state());
    }

    /** Deleted with a way back: only put aside. @param array{of: string} $do */
    public function drop(array $do): ?int
    {
        if (! isset($this->state()['swap'])) {
            throw_unless($this->worlds()->there($do['of']), new Refused('gone'));
            $this->ready($do['of'], $this->place->worlds(), [$do['of']], 'gone', []);
        }
        $this->exchange($this->state()['swap']);

        return null;
    }

    /** Another name for a world, also in the settings when it is the one people come into. @param array{of: string, as: string, sealed?: string} $do */
    public function rename(array $do): ?int
    {
        if (! isset($this->state()['swap'])) {
            $worlds = $this->worlds();
            throw_unless($worlds->there($do['of']), new Refused('gone'));
            throw_if($this->files->has($this->place->worlds()."/{$do['as']}"), new Refused('there', 409, ['name' => $do['as']]));
            $home = $this->place->worlds();
            ($this->note)(['swap' => ['out' => [], 'in' => [["$home/{$do['of']}", "$home/{$do['as']}"]], 'drop' => null]]);
        }
        $this->exchange($this->state()['swap']);
        isset($do['sealed']) && $this->settings(['sealed' => $do['sealed']]);

        return null;
    }

    /** A new world is a folder with the few words the game cannot guess. It fills in the rest when it opens it. @param array{name: string, seed: ?string, mode: ?string, sealed?: string} $do */
    public function fresh(array $do): ?int
    {
        if (! isset($this->state()['swap'])) {
            $home = $this->place->worlds();
            throw_if($this->files->has("$home/{$do['name']}"), new Refused('there', 409, ['name' => $do['name']]));
            $words = ['DisplayName' => $do['name']] + ($do['seed'] === null ? [] : ['Seed' => (int) $do['seed']]) + ($do['mode'] === null ? [] : ['GameMode' => $do['mode']]);
            Keep::put($this->files, $this->room().'/new/config.json', json_encode($words, JSON_THROW_ON_ERROR | JSON_PRETTY_PRINT)."\n");
            ($this->note)(['swap' => ['out' => [], 'in' => [[$this->room().'/new', "$home/{$do['name']}"]], 'drop' => null]]);
        }
        $this->exchange($this->state()['swap']);
        isset($do['sealed']) && $this->settings(['sealed' => $do['sealed']]);
        rescue($this->clear(...), report: false);

        return null;
    }

    /**
     * Brings a world into place, or everything: a copy of ours, a backup of the game, an upload, or another world once more under a new name. Where it
     * comes from stays as it is until everything is in place.
     *
     * @param  array{from: string, id: string, of: string, as: string, replace: bool}  $do  as: empty for everything
     */
    public function bring(array $do): ?int
    {
        $s = $this->state();
        $home = $this->room();
        $in = "$home/in";
        if (! isset($s['swap'])) {
            if (! isset($s['archive'])) {
                $s = $this->source($do, $s, $home);
                if (is_int($s)) {
                    return $s;
                }
                ($this->note)($s);
            }
            if (($wait = $this->unpack($s['archive'], $in, $s, $do['from'] === 'copy' || $do['from'] === 'world' ? 'copy_broken' : 'archive')) !== null) {
                return $wait;
            }
            $s = $this->state();
            $do['as'] === '' ? $this->whole($in) : $this->single($do, $in, $s['base'] ?? '');
        }
        $this->exchange($this->state()['swap']);
        // It is in place: that the tidying did not work changes nothing about it.
        rescue(function () use ($do): void {
            $this->clear();
            $do['from'] === 'file' && $this->files->has(Worlds::ARRIVALS."/{$do['id']}") && $this->files->remove(Worlds::ARRIVALS."/{$do['id']}");
        }, report: false);

        return null;
    }

    /** One world out of what was unpacked. @param array{from: string, id: string, of: string, as: string, replace: bool} $do */
    private function single(array $do, string $from, string $base): void
    {
        $worlds = $this->worlds();
        $found = $worlds->find($from, $base);
        throw_if($found === [], new Refused('no_world_in'));
        // Backups hold every world; the one that is wanted is named, or the only one.
        $one = count($found) === 1 ? $found[0] : array_find($found, fn (array $one): bool => $one['name'] === $do['of']) ?? throw new Refused('many_worlds', 409, ['name' => implode(', ', array_slice(array_column($found, 'name'), 0, 8))]);
        $there = $worlds->there($do['as']);
        throw_if($there && ! $do['replace'], new Refused('there', 409, ['name' => $do['as']]));
        // Two worlds with one number would be one to the game. Without it, it gives a new one.
        if ($one['name'] !== $do['as'] || $do['from'] === 'world') {
            $doc = Doc::open($this->files, "{$one['in']}/config.json");
            if ($doc->get(['UUID']) !== null) {
                $doc->set(['UUID'], null);
                Keep::put($this->files, $doc->path, $doc->text());
            }
        }
        $this->ready($do['as'], $this->place->worlds(), $there ? [$do['as']] : [], 'back', [[$one['in'], $this->place->worlds()."/{$do['as']}"]]);
    }

    /** Everything as it was: all worlds and players, and where the copy has them also the settings and lists. */
    private function whole(string $from): void
    {
        $worlds = $this->worlds();
        $universe = $worlds->universe($from) ?? throw new Refused('no_world_in');
        throw_if($worlds->find($universe, '') === [], new Refused('no_world_in'));
        $home = $worlds->home();
        $in = [[$universe, $this->place->universe()]];
        foreach ($this->place->universe() === $this->place->at('universe') ? Worlds::BESIDE : [] as $file) {
            $this->files->has("$from/$file") && $in[] = ["$from/$file", $this->place->at($file)];
        }
        $names = array_values(array_filter(array_map(fn (array $one): string => basename($one[1]), $in), fn (string $name): bool => $this->files->has(ltrim("$home/$name", '/'))));
        $this->ready('', $home, $names, 'back', $in);
    }

    /** @param array<string, mixed> $do @param array<string, mixed> $s @return int|array<string, mixed> */
    private function source(array $do, array $s, string $home): int|array
    {
        $worlds = $this->worlds();
        [$folder, $names] = [$this->place->worlds(), [$do['id']]];
        if ($do['from'] === 'copy') {
            $note = $worlds->note($do['id']) ?? throw new Refused('gone');
            $folder = Worlds::COPIES."/{$do['id']}/files";
            if ($note['packed']) {
                throw_unless($this->files->has(Worlds::COPIES."/{$do['id']}/world.tar.gz"), new Refused('gone'));

                return ['archive' => Worlds::COPIES."/{$do['id']}/world.tar.gz", 'want' => $note['files'], 'base' => $note['of']] + $s;
            }
            $names = array_map(strval(...), array_keys(array_filter($this->files->in($folder), fn (array $entry): bool => ! str_ends_with($entry['name'], '.tar.gz'))));
        } elseif ($do['from'] !== 'world') {
            $path = $do['from'] === 'file' ? Worlds::ARRIVALS."/{$do['id']}" : ($this->place->backups() ?? throw new Refused('gone'))."/{$do['id']}";
            throw_unless($this->files->has($path), new Refused('gone'));
            Entries::check($this->files, $path, Worlds::room($this->place->server));

            return ['archive' => $path, 'base' => $do['from'] === 'file' ? substr($do['id'], 0, -4) : ''] + $s;
        }
        // Packed and unpacked again: the way the node makes a second one of a whole folder.
        $made = $names === [] ? throw new Refused('gone') : $this->bundle($folder, $names, $s);
        if (is_int($made)) {
            return $made;
        }
        $this->files->folder($home);
        $this->files->move([['from' => $made['path'], 'to' => "$home/pack.tar.gz"]]);

        return ['archive' => "$home/pack.tar.gz", 'want' => $made['sizes'], 'base' => $do['id']];
    }

    /** The node fetches a mod from Modtale. @param array{path: string, file: string} $do */
    public function fetch(array $do): ?int
    {
        $s = $this->state();
        $path = Mods::ARRIVALS."/{$do['file']}";
        if (! isset($s['pull'])) {
            $this->files->folder(Mods::ARRIVALS);
            $this->files->has($path) && $this->files->remove($path);
            $file = Store::file($do['path'], Worlds::room($this->place->server));
            try {
                $id = (string) Daemon::server($this->place->server)->files()->pull($file['url'], '/'.Mods::ARRIVALS, ['filename' => $do['file']])->json('identifier');
            } catch (DaemonConnectionException $problem) {
                throw ServerFiles::refused($problem) ? new Refused('fetch_failed') : $problem;
            }
            ($this->note)(['pull' => $id, 'size' => $file['size'], 'from' => time()]);

            return 2;
        }
        $running = DaemonConnection::forNode($this->place->server->node)->request('GET', "/api/servers/{$this->place->server->uuid}/files/pull")->json('downloads');
        if (array_any(is_array($running) ? $running : [], fn (mixed $one): bool => is_array($one) && ($one['Identifier'] ?? '') === $s['pull']) && time() - $s['from'] < 1200) {
            return 2;
        }
        $this->files->fresh();
        // A whole file has the size its host named.
        if ($this->files->size($path) !== $s['size']) {
            $this->files->has($path) && $this->files->remove($path);
            throw new Refused('fetch_failed');
        }

        return null;
    }

    /**
     * Puts a mod in place. The game reads the archive itself, so it is only looked into and not unpacked.
     *
     * @param  array{file: string, key: ?string, replace: bool, about: array{project: string, games: list<string>}|null}  $do
     */
    public function place(array $do): ?int
    {
        throw_unless(Mods::archive($do['file']), new Refused('gone'));
        $archive = Mods::ARRIVALS."/{$do['file']}";
        if (! isset($this->state()['swap'])) {
            throw_unless($this->files->has($archive), new Refused('gone'));
            $found = Jar::manifest($this->files, $archive, 40) ?? throw new Refused('no_mod');
            $said = Mods::words($found, $do['file']);
            throw_if($said['key'] === null, new Refused('no_mod'));
            // What the shop names and what came are the same mod.
            throw_if($do['key'] !== null && strcasecmp($do['key'], $said['key']) !== 0, new Refused('other_mod', 409, ['name' => $said['key']]));
            $mods = new Mods($this->place);
            $old = Mods::same($mods->all(), $said['key'], $do['file']);
            throw_if($old !== [] && ! $do['replace'], new Refused('there', 409, ['name' => $said['name']]));
            // One that was off stays off.
            $state = $old !== [] && array_all($old, fn (array $one): bool => ! $one['on']) ? 'off' : 'on';
            $stamp = Keep::stamp();
            ($this->note)(['swap' => ['out' => array_values(array_map(fn (array $one): array => [$mods->path($one['id']), Mods::GONE."/$stamp/{$one['file']}"], array_column($old, null, 'file'))),
                'in' => [[$archive, $mods->base($state)."/{$do['file']}"]], 'drop' => $old === [] ? null : Mods::GONE."/$stamp"]]);
        }
        $this->exchange($this->state()['swap']);
        rescue(fn () => $do['about'] !== null && Mods::sign($this->files, $do['file'], $do['about']['project'], $do['about']['games']), report: false);

        return null;
    }

    /** What was unpacked and is needed no more, also what an earlier piece of work could not remove: only one at a time is at work on a server. */
    public function clear(): void
    {
        $this->files->fresh();
        $all = array_map(strval(...), array_keys($this->files->in(Worlds::UNPACKED)));
        $all === [] || $this->files->remove(...array_map(fn (string $name): string => Worlds::UNPACKED."/$name", $all));
    }
}
