<?php

declare(strict_types=1);

namespace Hytale;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\Cache;
use Pterodactyl\Models\Server;

final class ModsController extends Controller
{
    use Guards, Hands;

    public function index(Request $request, Server $server): JsonResponse
    {
        $place = $this->may($request, $server, 'mods', ...self::READ);
        $mods = new Mods($place);
        $all = $mods->all();
        $told = $mods->told();
        $now = Installed::of($place)['version'];
        $newest = News::newest($place->line());
        $next = Installed::newer($newest, $now) ? $newest : null;
        $on = array_filter(array_map(fn (array $one): ?string => $one['on'] && $one['key'] !== null ? strtolower($one['key']) : null, $all));
        $shown = array_map(fn (array $one): array => ['id' => $one['id'], 'file' => $one['file'], 'on' => $one['on'], 'kind' => $one['kind'], 'size' => $one['size'], 'read' => $one['read'], 'whole' => $one['whole'] ?? true, 'name' => $one['name'], 'key' => $one['key'], 'version' => $one['version'],
            'by' => $one['by'] ?? null, 'about' => $one['about'] ?? null, 'range' => $one['range'] ?? null, 'fits' => Fit::of($one, $now), 'next' => $next === null ? null : Fit::of($one, $next),
            // Switched off by name in the settings of the server, or asleep until somebody switches it on there.
            'told' => $one['key'] === null ? null : $told[strtolower($one['key'])] ?? (($one['sleeps'] ?? false) ? false : null),
            'missing' => $one['on'] ? array_values(array_filter($one['needs'] ?? [], fn (string $need): bool => ! in_array(strtolower($need), $on, true))) : []], $all);

        return new JsonResponse(['state' => (new Console($server))->state(), 'open' => $this->allowed($server), 'version' => $now, 'next' => $next, 'mods' => $shown, 'unread' => count(array_filter($all, fn (array $one): bool => ! $one['read'])),
            'gone' => $mods->gone(), 'arrivals' => $mods->arrivals(), 'configs' => $mods->configs(), 'folder' => Mods::ARRIVALS]);
    }

    private function allowed(Server $server): bool
    {
        return Allowed::limit($server, 'mods', true) !== false;
    }

    /** Everything that brings more mods. */
    private function more(Request $request, Server $server): Place
    {
        $place = $this->may($request, $server, 'mods', ...self::FILES);
        throw_unless($this->allowed($server), new Refused('plan', 403));

        return $place;
    }

    public function turn(Request $request, Server $server): JsonResponse
    {
        $place = $this->may($request, $server, 'mods', ...self::WRITE);
        $ids = $request->validate(['ids' => ['required', 'array', 'list', 'min:1', 'max:200'], 'ids.*' => ['string', 'distinct', 'max:210']])['ids'];
        $mods = new Mods($place);
        $moves = [];
        foreach ($ids as $id) {
            [$state, $name] = Mods::parts($id);
            // Without more mods allowed, only fewer of them.
            throw_if($state === 'off' && ! $this->allowed($server), new Refused('plan', 403));
            $to = $mods->base($state === 'on' ? 'off' : 'on')."/$name";
            throw_if($place->files->has($to), new Refused('there', 409, ['name' => $name]));
            $moves[] = [$mods->path($id), $to];
        }

        return $this->change($request, $server, 'mods', 'mods', [['type' => 'shift', 'in' => $moves]], ['name' => implode(', ', array_map(fn (string $id): string => Mods::parts($id)[1], array_slice($ids, 0, 5))), 'count' => count($ids)], self::WRITE);
    }

    public function search(Request $request, Server $server): JsonResponse
    {
        $place = $this->may($request, $server, 'mods');
        $data = $request->validate(['words' => ['nullable', 'string', 'max:80'], 'page' => ['nullable', 'integer', 'between:1,200'], 'order' => ['nullable', 'in:popular,updated,new'], 'kind' => ['nullable', 'in:'.implode(',', Store::KINDS)], 'fits' => ['nullable', 'boolean']]);
        $version = ($data['fits'] ?? false) ? Installed::of($place)['version'] ?? throw new Refused('no_version') : null;

        return new JsonResponse(Store::search(trim((string) ($data['words'] ?? '')), (int) ($data['page'] ?? 1), $data['order'] ?? 'popular', $data['kind'] ?? 'PLUGIN', $version));
    }

    /** What an installation would bring, and which versions there are. */
    public function plan(Request $request, Server $server): JsonResponse
    {
        $place = $this->may($request, $server, 'mods', ...self::READ);
        [$id, $version] = self::which($request);
        $now = Installed::of($place)['version'];
        $versions = array_map(fn (array $one): array => ['version' => $one['version'], 'channel' => $one['channel'], 'at' => $one['at'], 'games' => $one['games']], Store::versions($id));

        return new JsonResponse(['about' => Store::about($id), 'game' => $now, 'versions' => $versions,
            'items' => array_map(fn (array $one): array => array_diff_key($one, ['path' => 0, 'against' => 0, 'needs' => 0]), self::missing(new Mods($place), $id, $version, $now))]);
    }

    /** @return array{string, ?string} */
    private static function which(Request $request): array
    {
        $data = $request->validate(['project' => ['required', 'string', 'regex:'.Store::ID], 'version' => ['nullable', 'string', 'regex:'.Store::VERSION]]);

        return [$data['project'], $data['version'] ?? null];
    }

    /**
     * The mod and all it needs, each with what is there already. "act": new, update, or stays.
     *
     * @return list<array<string, mixed>>
     */
    private static function missing(Mods $mods, string $id, ?string $version, ?string $game): array
    {
        $have = $mods->all();

        return array_map(function (array $one) use ($have, $id, $version, $game): array {
            $file = Store::called($one['path']);
            $there = array_values(array_filter($have, fn (array $mod): bool => $mod['project'] === $one['id'] || $mod['file'] === $file || ($one['key'] !== null && $mod['key'] !== null && strcasecmp($mod['key'], $one['key']) === 0)));
            $has = $there[0]['version'] ?? null;
            $step = $has === null ? null : Semver::compare($one['version'], $has);
            $act = match (true) {
                $there === [] => 'new',
                // The one that was asked for comes also when it is older; what it needs only when it is newer.
                $one['id'] === $id => $has === $one['version'] && $version === null ? 'stays' : 'update',
                default => $step !== null && $step > 0 ? 'update' : 'stays',
            };

            return $one + ['file' => $file, 'has' => $has, 'act' => $act, 'main' => $one['id'] === $id, 'fits' => $game === null || $one['games'] === [] ? 'unknown' : (in_array($game, $one['games'], true) ? 'yes' : 'unlisted'),
                'against_here' => array_values(array_map(fn (array $mod): string => $mod['name'], array_filter($have, fn (array $mod): bool => $mod['on'] && $mod['project'] !== null && in_array($mod['project'], $one['against'], true))))];
        }, Store::tree($id, $version, $game));
    }

    public function install(Request $request, Server $server): JsonResponse
    {
        $place = $this->more($request, $server);
        [$id, $version] = self::which($request);
        $items = array_values(array_filter(self::missing(new Mods($place), $id, $version, Installed::of($place)['version']), fn (array $one): bool => $one['act'] !== 'stays'));
        throw_if($items === [], new Refused('nothing'));
        $do = $fetch = [];
        foreach ($items as $one) {
            $fetch[] = ['type' => 'fetch', 'path' => $one['path'], 'file' => $one['file']];
            $do[] = ['type' => 'place', 'file' => $one['file'], 'key' => $one['key'], 'replace' => $one['act'] === 'update', 'about' => ['project' => $one['id'], 'games' => $one['games']]];
        }
        throw_if(count(array_unique(array_column($fetch, 'file'))) < count($fetch), new Refused('store', 422));
        $name = array_find($items, fn (array $one): bool => $one['main'])['title'] ?? $items[0]['title'];

        // All is fetched before the game is stopped: a slow line keeps nobody waiting, and one that breaks changes nothing.
        return $this->bring($request, $server, [...$fetch, ...$do], $name);
    }

    /** @param list<array<string, mixed>> $do */
    private function bring(Request $request, Server $server, array $do, string $name): JsonResponse
    {
        $replaces = array_any($do, fn (array $one): bool => $one['replace'] ?? false);

        // Files the game has open are only exchanged while it is off. New ones beside them wait for the next start.
        return $replaces ? $this->change($request, $server, 'mods', 'install', $do, ['name' => $name], self::FILES) : $this->beside($request, $server, 'mods', 'install', $do, ['name' => $name], self::FILES);
    }

    public function upload(Request $request, Server $server): JsonResponse
    {
        $this->more($request, $server);

        return new JsonResponse($this->uploading($request, $server, Mods::ARRIVALS));
    }

    /** Puts an archive that has arrived in place. */
    public function take(Request $request, Server $server): JsonResponse
    {
        $place = $this->more($request, $server);
        $data = $request->validate(['file' => ['required', 'string', 'max:220'], 'replace' => ['nullable', 'boolean']]);
        $file = $data['file'];
        throw_unless(Mods::archive($file) && $place->files->has(Mods::ARRIVALS."/$file"), new Refused('gone', 404));
        $said = Mods::words(Jar::manifest($place->files, Mods::ARRIVALS."/$file", 25) ?? throw new Refused('no_mod', 422), $file);
        throw_if($said['key'] === null, new Refused('no_mod', 422));
        $there = Mods::same(new Mods($place)->all(), $said['key'], $file) !== [];
        throw_if($there && ! ($data['replace'] ?? false), new Refused('there', 409, ['name' => $said['name']]));

        return $this->bring($request, $server, [['type' => 'place', 'file' => $file, 'key' => $said['key'], 'replace' => $there, 'about' => null]], (string) $said['name']);
    }

    /** Which of the mods here have a newer version at Modtale, and what that version says about the game. A few in one call: Modtale counts questions. */
    public function news(Request $request, Server $server): JsonResponse
    {
        $place = $this->may($request, $server, 'mods', ...self::READ);
        $game = Installed::of($place)['version'];
        $end = microtime(true) + 25;
        [$news, $missed, $asked] = [[], 0, 0];
        foreach (new Mods($place)->all(5) as $one) {
            if ($one['key'] === null || ! $one['read']) {
                continue;
            }
            if (microtime(true) > $end || $asked >= 20) {
                $missed++;

                continue;
            }
            $key = 'hytale:newer:'.md5("{$one['project']}/{$one['key']}");
            $found = Cache::get($key);
            if ($found === null) {
                $asked++;
                try {
                    $project = $one['project'] ?? Store::known($one['key'], $one['name']);
                    $found = $project === null ? [] : ['project' => $project, 'versions' => array_map(fn (array $version): array => ['version' => $version['version'], 'channel' => $version['channel'], 'games' => $version['games']], Store::versions($project))];
                } catch (Refused) {
                    $missed++;

                    continue;
                }
                Cache::put($key, $found, 3600);
            }
            if ($found === [] || $found['versions'] === []) {
                continue;
            }
            $best = Store::best($found['versions'], $game);
            $newer = $one['version'] !== null && (Semver::compare($best['version'], $one['version']) ?? 0) > 0;
            $newer && $news[] = ['id' => $one['id'], 'project' => $found['project'], 'version' => $best['version'], 'fits' => $game !== null && in_array($game, $best['games'], true)];
        }

        return new JsonResponse(['news' => $news, 'missed' => $missed]);
    }

    /** Deleted with a way back. */
    public function drop(Request $request, Server $server): JsonResponse
    {
        $place = $this->may($request, $server, 'mods', ...self::FILES);
        $id = (string) $request->validate(['id' => ['required', 'string', 'max:210']])['id'];
        [$state, $name] = Mods::parts($id);
        $do = [['type' => 'shift', 'in' => [[new Mods($place)->path($id), Mods::GONE.'/'.Keep::stamp()."/$name"]]]];

        return $state === 'on' ? $this->change($request, $server, 'mods', 'mod_drop', $do, ['name' => $name], self::FILES) : $this->beside($request, $server, 'mods', 'mod_drop', $do, ['name' => $name], self::FILES);
    }

    /** One that was deleted comes back switched off, or goes for good; so does an archive that is not wanted. */
    public function gone(Request $request, Server $server): JsonResponse
    {
        $place = $this->may($request, $server, 'mods', ...self::FILES);
        $data = $request->validate(['act' => ['required', 'in:back,forget,clear'], 'id' => ['required_unless:act,clear', 'string', 'regex:'.Keep::STAMP], 'name' => ['required', 'string', 'max:220']]);
        [$act, $name] = [$data['act'], $data['name']];
        throw_unless($act === 'clear' ? Mods::archive($name) : Mods::named($name), new Refused('gone', 404));
        $above = $act === 'clear' ? Mods::ARRIVALS : Mods::GONE."/{$data['id']}";
        throw_unless($place->files->has("$above/$name"), new Refused('gone', 404));
        if ($act === 'back') {
            throw_unless($this->allowed($server), new Refused('plan', 403));
            throw_if($place->files->has(Mods::OFF."/$name"), new Refused('there', 409, ['name' => $name]));

            return $this->beside($request, $server, 'mods', 'mod_back', [['type' => 'shift', 'in' => [["$above/$name", Mods::OFF."/$name"]], 'empty' => $above]], ['name' => $name], self::FILES);
        }
        $this->alone($server, function () use ($place, $act, $above, $name): void {
            $place->files->remove("$above/$name");
            // An empty folder of a time nobody needs any more.
            $act === 'forget' && $place->files->in($above) === [] && $place->files->remove($above);
        });
        $this->log($server, $act === 'clear' ? 'upload_dropped' : 'mod_forgot', ['name' => $name]);

        return new JsonResponse(['ok' => true]);
    }

    /** @return array{string, string} the file as the page names it, and where it lies */
    private static function file(Request $request, Place $place): array
    {
        $file = $request->validate(['file' => ['required', 'string', 'max:300']])['file'];
        throw_unless(Mods::config($file) && ! $place->files->has($place->mods().'/'.dirname($file).'/manifest.json'), new Refused('gone', 404));

        return [$file, $place->mods()."/$file"];
    }

    public function config(Request $request, Server $server): JsonResponse
    {
        $place = $this->may($request, $server, 'mods', ...self::READ);
        [$file, $path] = self::file($request, $place);
        $leaves = new Leaves(Doc::read($place->files, $path) ?? throw new Refused('gone', 404));

        return new JsonResponse(['file' => $file, 'mark' => $leaves->mark, 'rows' => $leaves->shown(), 'cut' => $leaves->cut, 'before' => Keep::all($place->files, Doc::copies($path)), 'state' => (new Console($server))->state()]);
    }

    /** New values, or the whole file as it was before a change. A mod reads them when it wants to, mostly at the next start. */
    public function write(Request $request, Server $server): JsonResponse
    {
        $place = $this->may($request, $server, 'mods', ...self::WRITE);
        [$file, $path] = self::file($request, $place);
        $back = $request->validate(['back' => ['nullable', 'string', 'regex:'.Keep::STAMP], 'mark' => ['required', 'string', 'max:40']])['back'] ?? null;
        $sent = $request->input('values');
        throw_if($back === null && (! is_array($sent) || $sent === [] || count($sent) > 500), new Refused('value', 422));
        $this->alone($server, function () use ($place, $path, $back, $sent, $request): void {
            Keep::mend($place->files, $path, Doc::copies($path));
            $doc = Doc::read($place->files, $path) ?? throw new Refused('gone', 404);
            throw_unless($doc->mark === $request->input('mark'), new Refused('changed'));
            if ($back !== null) {
                Keep::put($place->files, $path, Keep::text($place->files, Doc::copies($path), $back), Doc::copies($path));

                return;
            }
            $leaves = new Leaves($doc);
            $leaves->take($sent);
            $leaves->save();
        });
        $this->log($server, $back === null ? 'config' : 'config_back', ['name' => $file]);

        return new JsonResponse(['ok' => true]);
    }
}
