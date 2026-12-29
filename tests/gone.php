<?php

// What is left when the extension or a server goes: nothing of ours in the panel, everything on the server.
declare(strict_types=1);

use Hytale\Plan;
use Hytale\Seen;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Schema;
use Pterodactyl\Events\Extensions\ExtensionRemoved;

require __DIR__.'/tools.php';
$one = $server('one', $person('anna'));
$node->root = '/tmp/gone';
$keep('config.json', '{"ServerName":"x"}');
Plan::of($one)->fill(['keeps' => true])->save();
Seen::query()->create(['server_id' => $one->id, 'data' => ['people' => []]]);
$ours = fn (): array => array_values(array_filter(['jobs', 'plans', 'seen'], fn (string $table): bool => Schema::hasTable("hytale_$table")));
$is('our tables', ['jobs', 'plans', 'seen'], $ours());
Event::dispatch('eloquent.deleted: '.$one::class, $one);
$is('a server that goes takes its rows along', [0, 0], [Plan::query()->count(), Seen::query()->count()]);
$constructor = (new ReflectionClass(ExtensionRemoved::class))->getConstructor()->getParameters();
$gone = fn (string $id): ExtensionRemoved => new ExtensionRemoved(...array_map(fn (ReflectionParameter $one): mixed => match (true) {
    $one->getName() === 'identifier' => $id, $one->isDefaultValueAvailable() => $one->getDefaultValue(), (string) $one->getType() === 'string' => '1.0.0', default => null,
}, $constructor));
Event::dispatch($gone('plans'));
$is('another extension that goes is not ours', 3, count($ours()));
Event::dispatch($gone('hytale'));
$is('gone', [[], 0], [$ours(), DB::table('migrations')->where('migration', 'like', '%hytale%')->count()]);
$is('the server is as it was', ['ServerName' => 'x'], $json('config.json'));
$end();
