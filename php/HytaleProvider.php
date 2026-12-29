<?php

declare(strict_types=1);

namespace Hytale;

use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Schema;
use Illuminate\Translation\FileLoader;
use Pterodactyl\Events\Extensions\ExtensionRemoved;
use Pterodactyl\Extensions\ExtensionProvider;
use Pterodactyl\Models\Server;
use Pterodactyl\Models\User;
use Pterodactyl\Services\Extensions\ExtensionSettingDefinition as Setting;
use Pterodactyl\Services\Extensions\ExtensionSettingsDefinition;

final class HytaleProvider extends ExtensionProvider
{
    private const array LANGUAGES = ['en', 'ar', 'de', 'fr', 'es', 'ru', 'zh'];

    public function boot(): void
    {
        Named::orStop($this->id(), $this->extensionPath());
        // One for every request, and one for every step of the queue.
        $this->app->scoped(Patience::class);
        $this->loadExtensionTranslations();
        // The sentences for the activity log of the panel, which only reads its own files.
        $loader = $this->app->make('translator')->getLoader();
        if ($loader instanceof FileLoader) {
            $loader->addPath($this->extensionPath('resources', 'activity'));
        }
        $say = fn (string $key): string => (string) trans("ext-hytale::settings.$key");
        $this->registerPermissions($say('rights'), array_combine(
            $all = ['view', 'settings', 'players', 'admins', 'worlds', 'mods', 'restart', 'signin'],
            array_map(fn (string $right): string => $say("right_$right"), $all),
        ));
        $this->registerSettings(new ExtensionSettingsDefinition($this->settings(), [
            Setting::make('eggs', 'eggs', [])->list(['max:191'], 100)->label($say('eggs'))->help($say('eggs_help')),
            Setting::make('news', 'news', true, ['boolean'])->field('toggle')->label($say('news'))->help($say('news_help')),
            Setting::make('copies', 'copies', 5, ['integer', 'between:1,100'])->field('number')->label($say('copies'))->help($say('copies_help')),
        ]));
        // Only for our own addresses: routes nobody asks for make every page of the panel slower.
        if (OwnRoutes::needed($this->id())) {
            $this->registerApiRoutes();
        }
        // The menu of every server asks this: it goes along with the panel's own answer.
        Along::with($this->id(), fn (User $user, Server $server): array => ['fits' => $user->can('ext.hytale.view', $server) && Place::fits($server)]);
        $this->registerSchedule(function (Schedule $schedule): void {
            // Only when there is something: a panel that does not use it runs nothing.
            $schedule->call(Watch::tick(...))->everyMinute()->name('hytale:watch')->withoutOverlapping(5)->when(Watch::waits(...));
        });
        // docs/shared.md of Bloxent: who is at work on a server, and how to stop it.
        Event::listen('byteprint.working', static fn (Server $server, string $asker): array => $asker === 'hytale' ? [] : (array) rescue(fn (): array => Jobs::said($server), [], false));
        Event::listen('byteprint.cancel', static function (string $extension, string $job, User $user): ?bool {
            if ($extension !== 'hytale') {
                return null;
            }
            $server = Job::query()->where('status', 'running')->find((int) $job)?->server();
            if ($server === null || ! $user->can('ext.hytale.restart', $server)) {
                return false;
            }

            return (bool) rescue(function () use ($server): bool {
                Jobs::callOff($server);

                return true;
            }, false, false);
        });
        // The names of what happened, for the extension Hooks. None of our neighbours has to be there.
        Hooked::offer(static function (object $offers): void {
            foreach (['updated', 'restarted', 'held', 'failed'] as $kind) {
                $offers->add('hytale', $kind, array_combine(self::LANGUAGES, array_map(fn (string $one): string => (string) trans("ext-hytale::hooks.$kind", [], $one), self::LANGUAGES)), $kind === 'updated' ? ['version' => '0.8.3'] : [], true);
            }
        });
        // The calendar of the extension Planner.
        Event::listen('planner.entries', static function (object $entries): void {
            $plans = Plan::query()->whereNotNull('next_at')->when($entries->servers() !== null, fn ($query) => $query->whereIn('server_id', $entries->servers()))->limit(500)->get();
            foreach ($plans as $plan) {
                foreach ($plan->between($entries->from(), $entries->to()) as $at) {
                    $entries->add('hytale', 'restart', (int) $plan->server_id, (string) trans('ext-hytale::hooks.planned'), $at, 5, 'restart', 'ext.hytale.view', 'hytale');
                }
            }
        });
        // With a server the names of its players go too.
        Event::listen('eloquent.deleted: '.Server::class, static function (Server $server): void {
            rescue(function () use ($server): void {
                foreach ([Job::class, Plan::class, Seen::class] as $kind) {
                    $kind::query()->where('server_id', $server->id)->delete();
                }
            });
        });
        // The panel deletes our files before it says "removed": what clears up must need none of our classes.
        Event::listen(static function (ExtensionRemoved $event): void {
            if ($event->identifier !== 'hytale') {
                return;
            }
            foreach (['jobs', 'plans', 'seen'] as $table) {
                Schema::dropIfExists("hytale_$table");
            }
            DB::table('migrations')->where('migration', '2026_12_28_190000_create_hytale_tables')->delete();
        });
    }
}
