<?php

declare(strict_types=1);

namespace Hytale;

use Closure;
use Illuminate\Contracts\Cache\LockTimeoutException;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Event;
use Pterodactyl\Models\Server;
use Pterodactyl\Models\User;

/** Makes jobs, one at a time for a server, and lets them run. */
final class Jobs
{
    /**
     * With the server off a change of settings happens at once, in this request. Everything else goes to the queue.
     *
     * @param array<string, mixed> $data do, rights, about, off (false: the server may go on running)
     */
    public static function begin(Server $server, ?User $user, string $kind, array $data): Job
    {
        $job = Refused::locked('hytale:job:'.$server->id, 60, 5, function () use ($server, $user, $kind, $data): Job {
            self::free($server);
            $state = (new Console($server))->state();
            // What is sent to a server that is coming up or going down is lost.
            throw_if(in_array($state, ['starting', 'stopping'], true), new Refused('moving'));
            // An empty restart of a server that is off is a start, which the panel does itself.
            throw_if($state === 'offline' && ($data['do'] ?? []) === [], new Refused('offline'));
            $off = $data['off'] ?? true;
            // It came on after whoever asks was judged: nobody was asked whether it may be stopped, and by whom.
            throw_if($off && $state !== 'offline' && ! in_array('control.stop', $data['rights'] ?? [], true), new Refused('restart_needed'));

            return self::among($server, fn (): Job => Job::query()->create([
                'server_id' => $server->id, 'user_id' => $user?->id, 'kind' => $kind, 'status' => 'running', 'step' => $state === 'offline' || ! $off ? 'act' : (in_array($data['do'][0]['type'] ?? '', Tasks::BEFORE, true) ? 'fetch' : 'stop'),
                'data' => $data + ['start' => $state !== 'offline' && $off],
            ]));
        });
        // Outside the lock: whoever comes meanwhile hears at once that something is being done.
        self::go($job);

        return $job->refresh();
    }

    /** Other extensions change servers too. Whoever begins asks the others first, under one lock (docs/shared.md of Bloxent). */
    private static function among(Server $server, Closure $begin): Job
    {
        try {
            return Cache::lock('byteprint:working:'.$server->uuid, 20)->block(8, function () use ($server, $begin): Job {
                foreach (Event::dispatch('byteprint.working', [$server, 'hytale']) ?? [] as $all) {
                    foreach (is_array($all) ? $all : [] as $one) {
                        throw_if(is_array($one) && ($one['extension'] ?? 'hytale') !== 'hytale', new Refused('others', 409, ['name' => mb_substr((string) ($one['title'] ?? $one['extension'] ?? ''), 0, 80)]));
                    }
                }

                $job = $begin();
                self::tell($job, $server);

                return $job;
            });
        } catch (LockTimeoutException) {
            throw new Refused('working');
        }
    }

    /** What the others hear when they ask. @return list<array<string, mixed>> */
    public static function said(Server $server): array
    {
        $job = Job::running($server);

        return $job === null ? [] : [['extension' => 'hytale', 'title' => (string) trans("ext-hytale::ui.job.$job->kind"), 'since' => $job->created_at->getTimestamp(), 'job' => (string) $job->id]];
    }

    /** How a job stands, to the overview of Bloxent and whoever listens (docs/shared.md there). */
    public static function tell(Job $job, ?Server $server): void
    {
        $server === null || rescue(fn () => Event::dispatch('byteprint.job', [[
            'format' => 1, 'extension' => 'hytale', 'job' => (string) $job->id, 'server' => $server->uuid, 'title' => (string) trans("ext-hytale::ui.job.$job->kind"), 'state' => $job->note === 'called_off' ? 'cancelled' : $job->status,
            'progress' => $job->status === 'done' ? 100 : null, 'started' => $job->created_at->getTimestamp(), 'quiet' => 5400, 'cancel' => $job->step === 'fetch',
        ]]));
    }

    /** As long as the server still runs, whoever may restart it can call it off. */
    public static function callOff(Server $server): void
    {
        $job = Job::running($server) ?? throw new Refused('gone', 404);
        Refused::locked('hytale:work:'.$job->id, 60, 5, function () use ($job): void {
            $job->refresh();
            throw_unless($job->status === 'running' && $job->step === 'fetch', new Refused('too_late'));
            $job->tick++;
            $job->status = 'failed';
            $job->note = 'called_off';
            $job->save();
            self::tell($job, $job->server());
        });
    }

    /** Nothing is at work on the files, and nothing lies about half done. */
    public static function free(Server $server): void
    {
        throw_if(Job::running($server) !== null, new Refused('working'));
        $half = Job::half($server);
        throw_if($half !== null && ! app(Steps::class)->mend($half), new Refused('half', 502));
    }

    private static function go(Job $job): void
    {
        $many = array_diff(array_column($job->data['do'] ?? [], 'type'), Tasks::QUICK) !== [];
        if ($many || $job->step !== 'act' || ($job->data['off'] ?? true) === false) {
            Work::next($job, 0);

            return;
        }
        // Nothing to wait for: here and now.
        $lock = Cache::lock('hytale:work:'.$job->id, 60);
        if (! $lock->get()) {
            return;
        }
        $wait = 0;
        try {
            for ($turn = 0; $turn < 5 && $job->status === 'running' && $wait === 0; $turn++) {
                $wait = app(Steps::class)->run($job);
            }
            $job->tick++;
            $job->save();
        } finally {
            $lock->release();
        }
        if ($job->status === 'running') {
            Work::next($job, $wait);
        }
    }

    /** Asked before anything runs: did a piece of work lose its worker, or does one still have to go back? */
    public static function waits(): bool
    {
        return (bool) rescue(fn (): bool => self::lost()->exists() || self::halves()->exists(), false, false);
    }

    /** @return Builder<Job> */
    private static function lost(): Builder
    {
        return Job::query()->where('status', 'running')->where('updated_at', '<', now()->subMinutes(3));
    }

    /** Looked at every few minutes for a week. @return Builder<Job> */
    private static function halves(): Builder
    {
        return Job::query()->where(['status' => 'failed', 'note' => 'half'])->where('updated_at', '<', now()->subMinutes(3))->where('created_at', '>', now()->subWeek());
    }

    /** Carries on a job whose step got lost when the worker was restarted, and walks the ways back that broke off. */
    public static function tick(): void
    {
        foreach (self::lost()->get() as $job) {
            $job->tick++;
            $job->updated_at = now();
            $job->save();
            Work::next($job, 0);
        }
        $until = time() + 30;
        foreach (self::halves()->limit(20)->get() as $job) {
            $server = $job->server();
            if (time() < $until && ($server === null || ! Round::leftOut($server->node_id))) {
                rescue(fn () => $server === null ? app(Steps::class)->mend($job) : Refused::locked('hytale:job:'.$server->id, 60, 0, fn () => self::free($server)), report: false);
            }
        }
    }
}
