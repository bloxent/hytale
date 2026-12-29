<?php

declare(strict_types=1);

namespace Hytale;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Pterodactyl\Models\Server;

final class VersionController extends Controller
{
    use Guards;

    public function index(Request $request, Server $server): JsonResponse
    {
        $place = $this->may($request, $server, 'view', ...self::READ);
        $now = Installed::of($place);
        $news = News::all($place->line());
        $newest = $news['versions'][0] ?? null;
        $next = Installed::next($place, $now['version']);
        // What the mods say is asked for the version that would come, or else for the one that is here.
        $for = Installed::newer($newest, $now['version']) ? $newest : ($now['version'] ?? $next);
        $mods = $request->user()->can('ext.hytale.mods', $server) ? new Mods($place)->all(12) : [];

        return new JsonResponse(['state' => (new Console($server))->state(), 'now' => $now, 'newest' => $newest, 'newer' => Installed::newer($newest, $now['version']), 'at' => $news['at'] ?? null, 'asks' => News::on(), 'way' => $place->way(), 'line' => $place->line(), 'next' => $next,
            'all' => array_slice($news['versions'] ?? [], 0, 12), 'turns' => $place->turns('AUTO_UPDATE', $request->user()), 'holds' => $now['version'] !== null && $place->turns('SERVER_VERSION', $request->user()) && $place->takes('SERVER_VERSION', $now['version']),
            'for' => $for, 'mods' => array_values(array_map(fn (array $one): array => ['id' => $one['id'], 'name' => $one['name'], 'version' => $one['version'], 'range' => $one['range'] ?? null, 'fits' => Fit::of($one, $for), 'now' => Fit::of($one, $now['version'])], array_filter($mods, fn (array $one): bool => $one['on']))),
            'unread' => count(array_filter($mods, fn (array $one): bool => $one['on'] && ! $one['read']))]);
    }

    /** The egg brings the newest version at a start, so an update is a restart, with a copy of everything before it. */
    public function update(Request $request, Server $server): JsonResponse
    {
        $place = $this->may($request, $server, 'restart', ...self::FILES);
        $way = $place->way();
        throw_if($way === 'none', new Refused('no_way'));
        $do = [['type' => 'copy', 'of' => '', 'why' => 'update']];
        $rights = self::FILES;
        foreach ($way === 'off' || $way === 'held' ? ['AUTO_UPDATE' => '1', 'SERVER_VERSION' => 'latest'] : [] as $name => $value) {
            if ($place->said($name) === null || $place->said($name) === $value) {
                continue;
            }
            throw_unless($place->turns($name, $request->user()), new Refused('fixed', 403, ['name' => $name]));
            throw_unless($place->takes($name, $value), new Refused('variable', 422, ['name' => $name]));
            $do[] = ['type' => 'variable', 'name' => $name, 'value' => $value];
            $rights = [...self::FILES, 'startup.update'];
        }

        return $this->change($request, $server, 'restart', 'update', $do, ['name' => (string) News::newest($place->line())], array_values(array_unique($rights)), ['start' => true]);
    }

    /** The egg stays at the version that is here now, or follows the newest again. */
    public function hold(Request $request, Server $server): JsonResponse
    {
        $place = $this->may($request, $server, 'restart', 'startup.update', ...self::READ);
        $on = (bool) $request->validate(['on' => ['required', 'boolean']])['on'];
        $value = $on ? Installed::of($place)['version'] ?? throw new Refused('no_version') : 'latest';
        throw_unless($place->turns('SERVER_VERSION', $request->user()), new Refused('fixed', 403, ['name' => 'SERVER_VERSION']));
        $this->alone($server, fn () => $place->turn('SERVER_VERSION', $value));
        $this->log($server, $on ? 'hold' : 'hold_off', ['name' => $value]);

        return new JsonResponse(['ok' => true]);
    }
}
