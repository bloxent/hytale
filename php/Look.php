<?php

declare(strict_types=1);

namespace Hytale;

use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Support\Facades\Cache;
use Pterodactyl\Models\Server;
use Throwable;

/** For a server with a restart at hand or a log to read: what does it say, and is it time? */
final class Look implements ShouldBeUnique, ShouldQueue
{
    use Dispatchable;

    /** What came due so many seconds ago is not made up for. */
    private const int LATE = 900;

    public int $tries = 1;

    public int $timeout = 50;

    public string $queue = 'standard';

    /** One per server in the queue: a queue that is behind does not fill up with the same question. */
    public int $uniqueFor = 120;

    public function __construct(private readonly int $server) {}

    public function uniqueId(): string
    {
        return (string) $this->server;
    }

    public function handle(): void
    {
        $lock = Cache::lock('hytale:minute:'.$this->server, 55);
        if (! $lock->get()) {
            return;
        }
        try {
            $plan = Plan::query()->find($this->server);
            $server = Server::query()->find($this->server);
            if ($plan === null || $server === null) {
                $plan?->delete();

                return;
            }
            if (! Place::fits($server) || ! Allowed::open($server) || $server->isSuspended() || $server->status !== null || $server->transfer !== null) {
                // What came due meanwhile is not made up for later.
                $plan->ahead();

                return;
            }
            if (! Round::leftOut($server->node_id)) {
                self::one($plan, $server);
            }
        } catch (Throwable $problem) {
            if (isset($server) && Round::noAnswer($problem)) {
                Round::leaveOut($server->node_id);
            }
            // A node that is away is not a fault of this extension.
            logger()->info('hytale: a server could not be looked at', ['server' => $this->server, 'problem' => $problem->getMessage()]);
        } finally {
            $lock->release();
        }
    }

    public static function one(Plan $plan, Server $server): void
    {
        if ($plan->keeps && $plan->keeper()?->can('ext.hytale.players', $server) !== true) {
            // Whoever may no longer see the players does not go on collecting their names through this.
            $plan->keeps = false;
            $plan->save();
        }
        $due = ($plan->restart['on'] ?? false) && $plan->next_at !== null && time() >= $plan->next_at;
        if (! $due && ! $plan->keeps) {
            return;
        }
        $now = (new Console($server))->now();
        if ($now['state'] !== 'running') {
            $plan->ahead();

            return;
        }
        $story = Story::look($place = Place::of($server), $now);
        $due && self::restart($plan, $place, $story);
    }

    /** @param array<string, mixed> $story */
    private static function restart(Plan $plan, Place $place, array $story): void
    {
        $want = $plan->restart;
        $at = $plan->next_at;
        $until = $at + ($want['wait'] ?? 0) * 60;
        if (time() > $until + self::LATE) {
            $plan->ahead($at);

            return;
        }
        // Not to know who is on is not the same as nobody.
        if (time() < $until && Story::count($story) !== 0) {
            return;
        }
        $plan->ahead($at);
        // A restart can bring a new version of the game. When mods say they were not made for it, the old one goes on.
        if ($want['careful'] ?? true) {
            $ahead = rescue(fn (): array => Fit::ahead($place, 15), ['breaks' => []]);
            if ($ahead['breaks'] !== []) {
                $plan->note = 'mods_break';
                $plan->save();
                Say::event('restart_held', $place->server, ['version' => $ahead['new'], 'mods' => implode(', ', array_slice($ahead['breaks'], 0, 5))]);
                Hooked::tell('hytale:held', $place->server, ['version' => (string) $ahead['new']]);

                return;
            }
        }
        $files = $want['copy'] ? ['ext.hytale.worlds', 'file.read', 'file.read-content', 'file.create', 'file.update', 'file.delete', 'file.archive'] : [];
        $do = [...(($want['warn'] ?? 0) > 0 ? [['type' => 'warn', 'minutes' => $want['warn'], 'text' => $want['text']]] : []), ...($want['copy'] ? [['type' => 'copy', 'of' => '', 'why' => 'plan']] : [])];
        try {
            Jobs::begin($place->server, $plan->user(), 'planned', ['do' => $do, 'rights' => ['ext.hytale.restart', 'control.start', 'control.stop', ...(($want['warn'] ?? 0) > 0 ? ['control.console'] : []), ...$files], 'about' => ['name' => '']]);
            $plan->note = null;
        } catch (Refused $problem) {
            $plan->note = $problem->getMessage();
        }
        $plan->save();
    }
}
