<?php

declare(strict_types=1);

namespace Hytale;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Pterodactyl\Models\Server;

final class WorldsController extends Controller
{
    use Guards, Hands;

    private const array NEW = ['required', 'string', 'max:40', 'regex:'.Worlds::NEW];

    public function index(Request $request, Server $server): JsonResponse
    {
        $place = $this->may($request, $server, 'worlds', ...self::READ);
        $worlds = self::worlds($place);
        $state = (new Console($server))->state();

        return new JsonResponse(['state' => $state, 'worlds' => $worlds->all(), 'used' => $worlds->used(), 'copies' => $worlds->copies(), 'arrivals' => $worlds->arrivals(), 'autos' => $worlds->autos(), 'folder' => Worlds::ARRIVALS,
            'most' => (int) Allowed::limit($server, 'copies', 0), 'tells' => $request->user()->can('control.console', $server), 'version' => Installed::of($place)['version']]);
    }

    private static function worlds(Place $place): Worlds
    {
        return new Worlds($place, new Sheet($place));
    }

    private static function name(Request $request, string $key): string
    {
        $name = $request->validate([$key => ['required', 'string', 'max:100']])[$key];
        throw_unless(Worlds::named($name), new Refused('gone', 404));

        return $name;
    }

    /** One world, or everything. The game keeps its worlds open, and half a page of one is no copy: so it is off meanwhile. */
    public function copy(Request $request, Server $server): JsonResponse
    {
        $worlds = self::worlds($this->may($request, $server, 'worlds', ...self::FILES));
        $of = (string) ($request->validate(['of' => ['nullable', 'string', 'max:100']])['of'] ?? '');
        throw_unless($of === '' ? $worlds->names() !== [] : $worlds->there($of), new Refused('gone', 404));
        $most = (int) Allowed::limit($server, 'copies', 0);
        throw_if($most > 0 && count(array_filter($worlds->copies(), fn (array $copy): bool => $copy['why'] === 'hand')) >= $most, new Refused('most_copies', 403, ['most' => $most]));

        return $this->change($request, $server, 'worlds', 'copy', [['type' => 'copy', 'of' => $of, 'why' => 'hand']], ['name' => $of], self::FILES);
    }

    /** The game packs its worlds itself, while people play. */
    public function auto(Request $request, Server $server): JsonResponse
    {
        $place = $this->may($request, $server, 'worlds', 'control.console');
        throw_if($place->backups() === null, new Refused('no_backups'));
        $console = new Console($server);
        throw_unless($console->state() === 'running', new Refused('offline'));
        $this->alone($server, fn () => $console->send('/backup'));
        $this->log($server, 'auto');

        return new JsonResponse(['ok' => true]);
    }

    /** Which worlds lie in a copy, an upload or a backup, so that one of them can be named. */
    public function inside(Request $request, Server $server): JsonResponse
    {
        $place = $this->may($request, $server, 'worlds', ...self::READ);
        $data = $request->validate(['from' => ['required', 'in:auto,file'], 'id' => ['required', 'string', 'max:220']]);
        $path = $this->source($place, self::worlds($place), $data['from'], $data['id']);
        $found = Entries::worlds($place->files, $path, Worlds::room($server));

        return new JsonResponse(['worlds' => $found]);
    }

    private function source(Place $place, Worlds $worlds, string $from, string $id): string
    {
        $path = match ($from) {
            'copy' => $worlds->note($id) !== null ? Worlds::COPIES."/$id" : null,
            'file' => Worlds::archive($id) ? Worlds::ARRIVALS."/$id" : null,
            'auto' => Worlds::auto($id) && ($folder = $place->backups()) !== null ? "$folder/$id" : null,
            default => $worlds->there($id) ? $place->worlds()."/$id" : null,
        };
        throw_unless($path !== null && $place->files->has($path), new Refused('gone', 404));

        return $path;
    }

    /** A copy, a backup of the game, an upload or another world comes into place: as one world under a name, or as everything there is. */
    public function bring(Request $request, Server $server): JsonResponse
    {
        $place = $this->may($request, $server, 'worlds', ...self::FILES);
        $data = $request->validate(['from' => ['required', 'in:copy,auto,world,file'], 'id' => ['required', 'string', 'max:220'], 'of' => ['nullable', 'string', 'max:100'], 'as' => ['nullable', 'string', 'max:100'], 'replace' => ['nullable', 'boolean']]);
        [$from, $id, $of, $as, $replace] = [$data['from'], $data['id'], (string) ($data['of'] ?? ''), (string) ($data['as'] ?? ''), (bool) ($data['replace'] ?? false)];
        $worlds = self::worlds($place);
        $this->source($place, $worlds, $from, $id);
        $rights = self::FILES;
        if ($as === '') {
            // A single world is not everything.
            throw_if($from === 'world' || ($from === 'copy' && $worlds->note($id)['of'] !== ''), new Refused('value_of', 422, ['name' => 'world']));
            throw_if($worlds->names() !== [] && ! $replace, new Refused('there', 409, ['name' => 'universe']));
            // Settings and lists come back with it, so whoever does this must be allowed to change them.
            if ($from === 'copy') {
                self::all($request, $server, ['ext.hytale.settings', 'ext.hytale.players', 'ext.hytale.admins']);
                $rights = [...$rights, 'ext.hytale.settings', 'ext.hytale.players', 'ext.hytale.admins'];
            }
        } else {
            // A new name keeps to the plain signs; one that is there may have others.
            throw_unless(preg_match(Worlds::NEW, $as) === 1 || $worlds->there($as), new Refused('value_of', 422, ['name' => 'world']));
            throw_if($worlds->there($as) && ! $replace, new Refused('there', 409, ['name' => $as]));
            throw_if($from === 'world' && strcasecmp($as, $id) === 0, new Refused('there', 409, ['name' => $as]));
            throw_if($of !== '' && ! Worlds::named($of), new Refused('gone', 404));
        }

        return $this->change($request, $server, 'worlds', 'bring', [['type' => 'bring', 'from' => $from, 'id' => $id, 'of' => $of, 'as' => $as, 'replace' => $replace]], ['name' => $as], $rights);
    }

    public function rename(Request $request, Server $server): JsonResponse
    {
        $place = $this->may($request, $server, 'worlds', ...self::WRITE);
        $of = self::name($request, 'of');
        $as = $request->validate(['as' => self::NEW])['as'];
        $sheet = new Sheet($place);
        $worlds = new Worlds($place, $sheet);
        throw_unless($worlds->there($of), new Refused('gone', 404));
        self::newly($worlds, $as);
        // The settings follow, or people would come into a new world under the old name.
        $do = ['type' => 'rename', 'of' => $of, 'as' => $as] + ($sheet->used() === $of ? ['sealed' => $sheet->enter($as)['sealed']] : []);

        return $this->change($request, $server, 'worlds', 'rename', [$do], ['name' => $as], self::WRITE);
    }

    /** Two names that differ only in their case are one on some disks. */
    private static function newly(Worlds $worlds, string $name): void
    {
        throw_if(array_any($worlds->names(), fn (string $one): bool => mb_strtolower($one) === mb_strtolower($name)), new Refused('there', 409, ['name' => $name]));
    }

    /** The world people come into from the next start on. */
    public function choose(Request $request, Server $server): JsonResponse
    {
        $place = $this->may($request, $server, 'worlds', ...self::WRITE);
        $name = self::name($request, 'name');
        $sheet = new Sheet($place);
        throw_unless(new Worlds($place, $sheet)->there($name), new Refused('gone', 404));
        throw_if($name === $sheet->used(), new Refused('used'));

        return $this->change($request, $server, 'worlds', 'choose', [$sheet->enter($name)], ['name' => $name], self::WRITE);
    }

    /** A world from its first day, with a seed or without. */
    public function fresh(Request $request, Server $server): JsonResponse
    {
        $place = $this->may($request, $server, 'worlds', ...self::WRITE);
        $data = $request->validate(['name' => self::NEW, 'seed' => ['nullable', 'string', 'regex:/^-?\d{1,18}$/D'], 'mode' => ['nullable', 'string', 'in:'.implode(',', Facts::MODES)], 'enter' => ['nullable', 'boolean']]);
        $sheet = new Sheet($place);
        self::newly(new Worlds($place, $sheet), $data['name']);
        $do = ['type' => 'fresh', 'name' => $data['name'], 'seed' => $data['seed'] ?? null, 'mode' => $data['mode'] ?? null] + (($data['enter'] ?? false) ? ['sealed' => $sheet->enter($data['name'])['sealed']] : []);

        return $this->change($request, $server, 'worlds', 'fresh', [$do], ['name' => $data['name']], self::WRITE);
    }

    public function drop(Request $request, Server $server): JsonResponse
    {
        $worlds = self::worlds($this->may($request, $server, 'worlds', ...self::FILES));
        $of = self::name($request, 'of');
        throw_unless($worlds->there($of), new Refused('gone', 404));
        // People come into it. Deleted with others beside it, the game would begin a new one of this name.
        throw_if($worlds->used() === $of && count($worlds->names()) > 1, new Refused('open'));

        return $this->change($request, $server, 'worlds', 'drop', [['type' => 'drop', 'of' => $of]], ['name' => $of], self::FILES);
    }

    public function link(Request $request, Server $server): JsonResponse
    {
        $place = $this->may($request, $server, 'worlds', ...self::READ);
        $data = $request->validate(['from' => ['required', 'in:copy,auto'], 'id' => ['required', 'string', 'max:220']]);
        // Everything holds the password of the server and its lists too.
        $data['from'] === 'copy' && (self::worlds($place)->note($data['id'])['of'] ?? null) === '' && self::all($request, $server, ['ext.hytale.settings', 'ext.hytale.players']);
        $path = $this->source($place, self::worlds($place), $data['from'], $data['id']).($data['from'] === 'copy' ? '/world.tar.gz' : '');
        throw_unless($place->files->has($path), new Refused('gone', 404));

        return new JsonResponse(['url' => $this->download($request, $server, $path)]);
    }

    public function upload(Request $request, Server $server): JsonResponse
    {
        $this->may($request, $server, 'worlds', ...self::FILES);

        return new JsonResponse($this->uploading($request, $server, Worlds::ARRIVALS));
    }

    /** A copy or an upload goes for good. The backups of the game tidy themselves. */
    public function forget(Request $request, Server $server): JsonResponse
    {
        $place = $this->may($request, $server, 'worlds', ...self::FILES);
        $data = $request->validate(['what' => ['required', 'in:copy,file'], 'id' => ['required', 'string', 'max:220']]);
        [$copy, $id] = [$data['what'] === 'copy', $data['id']];
        throw_unless($copy ? preg_match(Keep::STAMP, $id) === 1 : Worlds::archive($id), new Refused('gone', 404));
        $path = ($copy ? Worlds::COPIES : Worlds::ARRIVALS)."/$id";
        $this->alone($server, function () use ($place, $path): void {
            throw_unless($place->files->has($path), new Refused('gone', 404));
            $place->files->remove($path);
        });
        $this->log($server, $copy ? 'copy_dropped' : 'upload_dropped', ['name' => $id]);

        return new JsonResponse(['ok' => true]);
    }
}
