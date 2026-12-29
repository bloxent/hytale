<?php

declare(strict_types=1);

namespace Hytale;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Pterodactyl\Models\Server;

final class PlayersController extends Controller
{
    use Guards;

    private const array LISTS = ['allowed', 'banned', 'admin', 'group', 'gate'];

    /** Seconds the game gets to write down what it was told. */
    private const int WAIT = 5;

    public function index(Request $request, Server $server): JsonResponse
    {
        $place = $this->may($request, $server, 'players');
        $user = $request->user();
        $now = (new Console($server))->now();
        $story = rescue(fn (): array => Story::look($place, $now), fn (): array => Story::known($server), false);
        $off = $now['state'] === 'offline';
        $reads = $user->can('file.read', $server) && $user->can('file.read-content', $server);
        $access = $reads ? new Access($place) : null;
        $people = $story['people'];
        uasort($people, fn (array $one, array $other): int => ($other['last'] ?? 0) <=> ($one['last'] ?? 0));

        return new JsonResponse(['state' => $now['state'], 'count' => $off ? 0 : Story::count($story), 'reads' => $reads, 'keeps' => Plan::of($server)->keeps,
            'on' => array_map(fn (string $id, array $one): array => ['id' => $id] + $one, array_keys($off ? [] : $story['on']), $off ? [] : $story['on']),
            'people' => array_map(fn (string $id, array $one): array => ['id' => $id] + $one, array_keys($people), $people),
            'gate' => $access?->gate() ?? false, 'old' => $access?->old() ?? false, 'groups' => $access?->groups() ?? [],
            'rights' => $access === null ? [] : array_map(fn (string $id, array $one): array => ['id' => $id] + $one, array_keys($all = $access->people()), $all), 'banned' => $access?->banned() ?? []]);
    }

    public function act(Request $request, Server $server): JsonResponse
    {
        $list = $request->input('list');
        abort_unless(in_array($list, self::LISTS, true), 422);
        $right = in_array($list, ['admin', 'group'], true) ? 'admins' : 'players';
        $place = $this->may($request, $server, $right, ...self::READ);
        $data = $request->validate(['act' => ['required', 'in:add,drop'], 'id' => ['required_unless:list,gate', 'nullable', 'string', 'max:40'], 'group' => ['required_if:list,group', 'nullable', 'string', 'max:64', 'regex:'.Access::GROUP], 'why' => ['nullable', 'string', 'max:200']]);
        [$act, $group, $why] = [$data['act'], (string) ($data['group'] ?? ''), Say::line((string) ($data['why'] ?? ''))];
        $id = (string) ($data['id'] ?? '');
        $id = preg_match(Access::ID, strtolower($id)) === 1 ? strtolower($id) : $id;
        // Whoever may make administrators here may do it; a group is no way around that.
        $known = preg_match(Access::ID, $id) === 1;
        $access = new Access($place);
        throw_if($list === 'group' && $act === 'add' && ! in_array($group, $access->groups(), true), new Refused('gone', 404));
        throw_if($access->old() && in_array($list, ['allowed', 'gate'], true), new Refused('old_list'));
        if (($known || $list === 'gate') && $access->is($act, $list, $id, $group)) {
            return new JsonResponse(['how' => 'already']);
        }
        $name = $list === 'gate' ? '' : (string) (Story::known($server)['people'][$id]['name'] ?? $id);
        $about = ['name' => $name, 'id' => $id, 'group' => $group];
        $state = (new Console($server))->state();
        if ($state === 'offline') {
            self::all($request, $server, self::WRITE);
            throw_unless($known || $list === 'gate', new Refused('no_id', 422));
            $job = Jobs::begin($server, $request->user(), 'access', ['do' => [['type' => 'access', 'act' => $act, 'list' => $list, 'id' => $id, 'group' => $group, 'why' => $why]], 'rights' => ["ext.hytale.$right", ...self::WRITE], 'about' => ['name' => $name]]);
            self::said($job);
            $this->log($server, "{$list}_$act", $about);

            return new JsonResponse(['how' => 'done']);
        }
        throw_unless($state === 'running', new Refused('moving'));
        self::all($request, $server, ['control.console']);
        $mark = $access->mark();
        $this->alone($server, fn () => (new Console($server))->send(Access::line($act, $list, $id, $group, $why)));
        $this->log($server, "{$list}_$act", $about);

        return new JsonResponse(['how' => $this->seen($place, $mark, $known || $list === 'gate' ? fn (Access $now): bool => $now->is($act, $list, $id, $group) : null) ? 'done' : 'sent']);
    }

    /** The game answers in its own words, in the language it was set to. So its files are looked at: they say what is true now. @param (\Closure(Access): bool)|null $is */
    private function seen(Place $place, string $mark, ?\Closure $is): bool
    {
        $until = microtime(true) + self::WAIT;
        do {
            usleep(700_000);
            $place->files->fresh();
            // Half written it cannot be read; the next look can.
            $now = rescue(fn (): Access => new Access($place), null, false);
            if ($now !== null && ($is === null ? $now->mark() !== $mark : $is($now))) {
                return true;
            }
        } while (microtime(true) < $until);

        return false;
    }

    public function kick(Request $request, Server $server): JsonResponse
    {
        $place = $this->may($request, $server, 'players', 'control.console');
        $id = strtolower((string) $request->validate(['id' => ['required', 'string', 'regex:'.Access::ID]])['id']);
        $console = new Console($server);
        $on = Story::look($place, $console->now())['on'];
        // By the name the log gives for this ID, and only somebody who is on.
        $name = $on[$id]['name'] ?? throw new Refused('not_on');
        throw_unless(preg_match(Access::NAME, $name) === 1, new Refused('no_name', 422));
        // The game takes the beginning of a name for the whole of it.
        throw_if(array_any($on, fn (array $one, string $other): bool => $other !== $id && stripos($one['name'], $name) === 0), new Refused('two_names', 409, ['name' => $name]));
        $console->send("/kick $name");
        $this->log($server, 'kick', ['name' => $name, 'id' => $id]);

        return new JsonResponse(['ok' => true]);
    }

    /** A line in the chat of everybody, or as a sign on their screens. */
    public function say(Request $request, Server $server): JsonResponse
    {
        $this->may($request, $server, 'players', 'control.console');
        $data = $request->validate(['text' => ['required', 'string', 'max:200'], 'sign' => ['nullable', 'boolean']]);
        $text = Say::line($data['text']);
        throw_if($text === '', new Refused('no_text', 422));
        $console = new Console($server);
        throw_unless($console->state() === 'running', new Refused('offline'));
        $console->send((($data['sign'] ?? false) ? '/notify ' : '/say ').$text);
        $this->log($server, 'say', ['text' => $text]);

        return new JsonResponse(['ok' => true]);
    }

    /** Reads the log every minute, also when nobody has the page open. */
    public function keep(Request $request, Server $server): JsonResponse
    {
        $this->may($request, $server, 'players');
        $on = (bool) $request->validate(['on' => ['required', 'boolean']])['on'];
        Plan::of($server)->fill(['keeps' => $on, 'keeper_id' => $on ? $request->user()->id : null])->save();
        $this->log($server, $on ? 'keep' : 'keep_off');

        return new JsonResponse(['ok' => true]);
    }

    /** Forgets every name that was read. */
    public function forget(Request $request, Server $server): JsonResponse
    {
        $this->may($request, $server, 'players');
        Seen::query()->whereKey($server->id)->delete();
        $this->log($server, 'people_forgot');

        return new JsonResponse(['ok' => true]);
    }
}
