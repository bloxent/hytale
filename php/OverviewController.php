<?php

declare(strict_types=1);

namespace Hytale;

use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Pterodactyl\Models\Server;

final class OverviewController extends Controller
{
    use Guards;

    public function here(Request $request, Server $server): JsonResponse
    {
        return new JsonResponse(['fits' => Place::fits($server)]);
    }

    /** The server as one card: its world, its players, its mods, and what stands in the way. */
    public function overview(Request $request, Server $server): JsonResponse
    {
        $place = $this->may($request, $server, 'view');
        $user = $request->user();
        $now = (new Console($server))->now();
        $story = rescue(fn (): array => Story::look($place, $now), fn (): array => Story::known($server), false);
        $off = $now['state'] === 'offline';
        $reads = $user->can('file.read', $server) && $user->can('file.read-content', $server);
        $version = Installed::of($place)['version'];
        $newest = News::newest($place->line());
        $mods = $reads ? rescue(fn (): array => new Mods($place)->all(6), null, false) : null;
        $ahead = $mods === null ? ['new' => null, 'breaks' => []] : rescue(fn (): array => Fit::ahead($place, 0.5), ['new' => null, 'breaks' => []], false);
        $problems = Checks::find($place, $now['state'], $story, $reads, $version, $newest, $ahead);
        self::waiting($server, $now) && $problems[] = ['word' => 'waiting', 'level' => 'note', 'about' => [], 'to' => null];
        // A file that cannot be read is said among the problems; the card shows the rest.
        $sheet = $reads ? rescue(fn (): Sheet => new Sheet($place), null, false) : null;
        $world = $sheet === null ? null : rescue(fn (): Sheet => new Sheet($place, $sheet->used()), null, false);
        $signs = $user->can('ext.hytale.signin', $server) && $user->can('control.console', $server);

        return new JsonResponse(['state' => $now['state'], 'up' => $now['up'], 'memory' => ['now' => $now['memory'], 'limit' => (int) $server->memory], 'job' => self::job($server), 'next' => Plan::of($server)->next_at, 'reads' => $reads,
            'address' => $server->allocation === null ? null : ($server->allocation->ip_alias ?: $server->allocation->ip).':'.$server->allocation->port, 'name' => $sheet?->value('name'),
            'world' => $sheet === null ? null : ['name' => $sheet->used(), 'title' => $world?->value('title') ?: null, 'mode' => $world?->value('world_mode') ?: $sheet->value('mode'), 'pvp' => $world?->value('pvp'), 'saved' => $story['saved']],
            'players' => ['count' => $off ? 0 : Story::count($story), 'seen' => $off ? 0 : count($story['on']), 'most' => $sheet?->value('players'), 'names' => $off || ! $user->can('ext.hytale.players', $server) ? [] : array_values(array_column($story['on'], 'name'))],
            'mods' => $mods === null ? null : ['on' => count(array_filter($mods, fn (array $one): bool => $one['on'])), 'off' => count(array_filter($mods, fn (array $one): bool => ! $one['on'])), 'unread' => count(array_filter($mods, fn (array $one): bool => ! $one['read'])),
                'wrong' => count(Fit::breaks($mods, $version)), 'breaks' => count($ahead['breaks'])],
            'version' => ['now' => $version, 'newest' => $newest, 'newer' => Installed::newer($newest, $version), 'way' => $place->way()],
            'signin' => ['how' => $off ? null : $story['signin'], 'code' => $off || ! $signs ? null : Story::code($story), 'may' => $signs],
            'problems' => array_map(fn (array $one): array => ['about' => (object) $one['about']] + $one, $problems)]);
    }

    /** Whether mods were put in place after the start: the game still plays without them. @param array{state: string, up: int, memory: int} $now */
    private static function waiting(Server $server, array $now): bool
    {
        return $now['state'] === 'running' && $now['up'] > 0
            && Job::query()->where(['server_id' => $server->id, 'status' => 'done', 'kind' => 'install'])->where('data', 'like', '%"off":false%')->where('created_at', '>', CarbonImmutable::createFromTimestamp(time() - $now['up'] + 5))->exists();
    }

    /** @return array<string, mixed>|null */
    public static function job(Server $server): ?array
    {
        // The one at work, or the last one of the last hour, so that nobody misses how it ended.
        return (Job::running($server) ?? Job::query()->where('server_id', $server->id)->whereIn('status', ['done', 'failed'])->where('updated_at', '>', now()->subHour())->latest('updated_at')->latest('id')->first())?->shown();
    }

    /** Asked every few seconds while something happens: only our own table. */
    public function now(Request $request, Server $server): JsonResponse
    {
        $this->may($request, $server, 'view');

        return new JsonResponse(['job' => self::job($server)]);
    }

    public function restart(Request $request, Server $server): JsonResponse
    {
        $this->may($request, $server, 'restart', ...self::POWER);
        $data = $request->validate(['copy' => ['nullable', 'boolean'], 'warn' => ['nullable', 'integer', 'in:'.implode(',', PlanController::WARNS)], 'text' => ['nullable', 'string', 'max:200']]);
        [$copy, $warn, $text] = [(bool) ($data['copy'] ?? false), (int) ($data['warn'] ?? 0), trim((string) ($data['text'] ?? ''))];
        throw_if($warn > 0 && Say::line($text) === '', new Refused('no_text', 422));
        // A copy is a copy, also when it comes with a restart.
        $rights = [...($copy ? ['ext.hytale.worlds', ...self::FILES] : []), ...($warn > 0 ? ['control.console'] : [])];
        $do = [...($warn > 0 ? [['type' => 'warn', 'minutes' => $warn, 'text' => $text]] : []), ...($copy ? [['type' => 'copy', 'of' => '', 'why' => 'plan']] : [])];

        return $this->change($request, $server, 'restart', 'restart', $do, [], $rights);
    }

    /** A restart that people were told about but that has not begun yet. */
    public function callOff(Request $request, Server $server): JsonResponse
    {
        $this->may($request, $server, 'restart');
        Jobs::callOff($server);
        $this->log($server, 'called_off');

        return new JsonResponse(['ok' => true]);
    }

    /** Asks the game for a code to sign the server in with, or has it remember the sign-in. The code comes through the log. */
    public function signin(Request $request, Server $server): JsonResponse
    {
        $this->may($request, $server, 'signin', 'control.console');
        $keep = $request->validate(['act' => ['required', 'in:begin,keep']])['act'] === 'keep';
        $console = new Console($server);
        throw_unless($console->state() === 'running', new Refused('offline'));
        $console->send($keep ? '/auth persistence Encrypted' : '/auth login device');
        $this->log($server, $keep ? 'signin_keep' : 'signin');

        return new JsonResponse(['ok' => true]);
    }
}
