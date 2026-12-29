<?php

declare(strict_types=1);

namespace Hytale;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Pterodactyl\Models\Server;

/** Planned restarts, and what was done. */
final class PlanController extends Controller
{
    use Guards;

    public const array WAITS = [0, 30, 60, 120];

    public const array WARNS = [0, 1, 5, 10, 15];

    public function index(Request $request, Server $server): JsonResponse
    {
        $this->may($request, $server, 'view');
        $plan = Plan::of($server);

        return new JsonResponse(['state' => (new Console($server))->state(), 'restart' => $plan->restart, 'next' => $plan->next_at, 'note' => $plan->note,
            'done' => Job::query()->where('server_id', $server->id)->whereIn('status', ['done', 'failed'])->latest('id')->limit(12)->get()->map(fn (Job $job): array => $job->shown())->all()]);
    }

    public function restart(Request $request, Server $server): JsonResponse
    {
        $this->may($request, $server, 'restart', ...self::POWER);
        $data = $request->validate([
            'on' => ['required', 'boolean'], 'times' => ['required_if:on,true', 'array', 'list', 'max:12'], 'times.*' => ['string', 'distinct', 'regex:/^([01]\d|2[0-3]):[0-5]\d$/D'],
            'days' => ['required_if:on,true', 'array', 'list', 'max:7'], 'days.*' => ['integer', 'distinct', 'between:1,7'], 'zone' => ['required_if:on,true', 'string', 'timezone:all'],
            'copy' => ['required', 'boolean'], 'careful' => ['required', 'boolean'], 'wait' => ['required', 'integer', 'in:'.implode(',', self::WAITS)],
            'warn' => ['required', 'integer', 'in:'.implode(',', self::WARNS)], 'text' => ['nullable', 'string', 'max:200'],
        ]);
        throw_if($data['on'] && (($data['times'] ?? []) === [] || ($data['days'] ?? []) === []), new Refused('no_time', 422));
        $data['on'] && $data['copy'] && $this->may($request, $server, 'worlds', ...self::FILES);
        // The console of the game is a right of its own: what is said there is said to everybody.
        $data['on'] && $data['warn'] > 0 && $this->may($request, $server, 'restart', 'control.console');
        $text = trim((string) ($data['text'] ?? ''));
        throw_if($data['on'] && $data['warn'] > 0 && Say::line($text) === '', new Refused('no_text', 422));
        $want = ['on' => (bool) $data['on'], 'times' => $data['times'] ?? [], 'days' => array_map(intval(...), $data['days'] ?? []), 'zone' => $data['zone'] ?? 'UTC', 'copy' => (bool) $data['copy'], 'wait' => (int) $data['wait'],
            'careful' => (bool) $data['careful'], 'warn' => (int) $data['warn'], 'text' => $text];
        $plan = Plan::of($server);
        $plan->fill(['user_id' => $request->user()->id, 'restart' => $want, 'note' => null, 'next_at' => $want['on'] ? Plan::next($want['times'], $want['days'], $want['zone'], time()) : null])->save();
        $this->log($server, $want['on'] ? 'plan' : 'plan_off', ['times' => implode(', ', $want['times'])]);

        return new JsonResponse(['next' => $plan->next_at]);
    }
}
