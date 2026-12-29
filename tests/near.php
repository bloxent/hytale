<?php

// Beside our other extensions, for real: Plans, Planner, Hooks and Roost are loaded by the same panel.
declare(strict_types=1);

use Hytale\Allowed;
use Hytale\Plan;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Pterodactyl\Services\Extensions\ExtensionRepository;

require __DIR__.'/tools.php';
$is('all of them are there', ['hooks', 'hytale', 'planner', 'plans', 'roost'], app(ExtensionRepository::class)->enabled()->keys()->sort()->values()->all());
$anna = $person('anna');
[$one, $two] = [$server('one', $anna), $server('two', $anna)];
require __DIR__.'/filled.php';
$node->root = '/tmp/near';
$fill();
$at = fn ($of, string $path): string => "/api/client/servers/$of->uuid/extensions/hytale$path";

// Plans
$plan = function (array $for): void {
    DB::table('plansx_books')->updateOrInsert(['name' => 'hytale'], ['version' => 1, 'data' => json_encode(['servers' => $for])]);
    Cache::flush();
    (new ReflectionProperty(Plans\Plans::class, 'memory'))->setValue(null, null);
};
$plan([$one->id => ['mode' => 'closed'], $two->id => ['mode' => 'open', 'limits' => ['copies' => 1, 'mods' => false]]]);
$is('Plans closes it here and not there', [false, true], [Allowed::open($one), Allowed::open($two)]);
$is('closed: no address answers', [403, 403], [$ask($anna, 'GET', $at($one, '/overview'))[0], $ask($anna, 'POST', $at($one, '/worlds/copy'))[0]]);
$is('one copy only', [200, 'done', 403], [$ask($anna, 'POST', $at($two, '/worlds/copy'))[0], $work()->status, $ask($anna, 'POST', $at($two, '/worlds/copy'))[0]]);
$is('and no mods to change', [403, 200], [$ask($anna, 'POST', $at($two, '/mods/take'), ['file' => 'x.jar'])[0], $ask($anna, 'GET', $at($two, '/mods'))[0]]);
$plan([]);
$is('open again', true, Allowed::open($one));

// Planner
$row = Plan::of($one);
$row->fill(['user_id' => $anna->id, 'restart' => ['on' => true, 'times' => ['04:00'], 'days' => [1, 2, 3, 4, 5, 6, 7], 'zone' => 'UTC', 'copy' => false, 'wait' => 0, 'careful' => true, 'warn' => 0, 'text' => ''], 'next_at' => Plan::next(['04:00'], [1, 2, 3, 4, 5, 6, 7], 'UTC', time())])->save();
$entries = new Planner\Entries(null, time(), time() + 7 * 86400, fn (): bool => true);
event('planner.entries', $entries);
$is('a week of restarts stands in the calendar', 7, count(array_filter($entries->all(), fn (object $one): bool => str_contains(json_encode((array) $one), 'hytale'))));
$entries = new Planner\Entries([$two->id], time(), time() + 7 * 86400, fn (): bool => true);
event('planner.entries', $entries);
$is('only of the servers that were asked for', false, str_contains(json_encode(array_map(fn (object $one): array => (array) $one, $entries->all())), 'hytale'));

// Hooks
$offers = app(Hooks\Offers::class);
event('hooks.offers', $offers);
$text = print_r($offers, true);
$is('Hooks takes what we offer', [], array_values(array_filter(['updated', 'restarted', 'held', 'failed'], fn (string $kind): bool => ! str_contains($text, "hytale:$kind"))));
$is('in words, not in names', false, str_contains($text, 'ext-hytale::'));
$end();
