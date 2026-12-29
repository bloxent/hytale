<?php

// The extension at work: every address asked through a whole panel, with files that are really there on the node and a game that only pretends.
declare(strict_types=1);

use Hytale\Job;
use Hytale\Jobs;
use Hytale\Look;
use Hytale\Plan;
use Hytale\Seen;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Route;
use Pterodactyl\Models\Server;

require __DIR__.'/tools.php';
[$anna, $ben, $eve] = [$person('anna'), $person('ben'), $person('eve')];
[$one, $two, $paper] = [$server('one', $anna), $server('two', $anna, 2), $server('paper', $anna, 3)];
$at = fn (Server $of, string $path = ''): string => "/api/client/servers/$of->uuid/extensions/hytale$path";
$ids = ['11111111-2222-3333-4444-555555555555', 'aaaaaaaa-bbbb-cccc-dddd-eeeeeeeeeeee'];
$note = fn (?array $answer): ?string => $answer['errors'][0]['meta']['word'] ?? $answer['errors'][0]['code'] ?? $answer['word'] ?? $answer['message'] ?? null;
require __DIR__.'/filled.php';
$node->root = '/tmp/one';
$fill();

// Who may what
$is('the menu entry', [true, false], [$ask($anna, 'GET', $at($one, '/here'))[1]['fits'] ?? null, $ask($anna, 'GET', $at($paper, '/here'))[1]['fits'] ?? false]);
$is('another game has none of it', 404, $ask($anna, 'GET', $at($paper, '/overview'))[0]);
$is('a stranger is not let in', true, $ask($eve, 'GET', $at($one, '/overview'))[0] >= 403);
$guest($one, $ben, ['websocket.connect', 'control.console', 'control.start', 'control.stop', 'file.read', 'file.read-content', 'file.create', 'file.update', 'file.delete', 'file.archive', 'startup.update']);
$open = [];
$routes = 0;
foreach (Route::getRoutes() as $route) {
    if (! str_contains($route->uri(), 'servers/{server}/extensions/hytale/') || str_ends_with($route->uri(), '/here')) {
        continue;
    }
    foreach (array_diff($route->methods(), ['HEAD']) as $method) {
        $routes++;
        [$code] = $ask($ben, $method, '/'.str_replace('{server}', $one->uuid, $route->uri()), ['list' => 'banned', 'act' => 'add', 'id' => $ids[0], 'on' => true, 'world' => 'default', 'of' => 'default', 'as' => 'x', 'name' => 'x', 'text' => 'x', 'file' => 'x.jar', 'words' => 'x', 'project' => $ids[0], 'from' => 'copy', 'ids' => [], 'values' => ['name' => 'x'], 'restart' => true, 'mark' => 'x']);
        $code === 403 || $open[] = "$method {$route->uri()} $code";
    }
}
$is('whoever has every right of the panel and none of ours is let through nowhere', [], $open);
$is('all addresses were asked', true, $routes > 35);
$is('and nothing happened', [0, []], [Job::query()->count(), $node->said]);
$guest($one, $ben, ['ext.hytale.view', 'ext.hytale.settings', 'ext.hytale.players', 'ext.hytale.worlds']);
$is('our right alone opens no files', [403, 403, 403], [$ask($ben, 'GET', $at($one, '/settings'))[0], $ask($ben, 'GET', $at($one, '/worlds'))[0], $ask($ben, 'POST', $at($one, '/players'), ['list' => 'banned', 'act' => 'add', 'id' => $ids[0]])[0]]);
[$code, $seen] = $ask($ben, 'GET', $at($one, '/overview'));
$is('the overview without files', [200, null], [$code, $seen['world']]);

// Overview
[$code, $seen] = $ask($anna, 'GET', $at($one, '/overview'));
$is('the world card', [200, 'offline', 'Oak', 'default', 'Adventure', 20, 1], [$code, $seen['state'], $seen['name'], $seen['world']['name'] ?? null, $seen['world']['mode'] ?? null, $seen['players']['most'] ?? null, $seen['mods']['on'] ?? null]);
$is('the version, read out of the game', ['0.8.0', '0.8.3', true, 'always'], [$seen['version']['now'], $seen['version']['newest'], $seen['version']['newer'], $seen['version']['way']]);
$is('a mod would break', [1, ['mods_break']], [$seen['mods']['breaks'], array_column($seen['problems'], 'word')]);
$is('no secret in it', false, (bool) preg_match('/4711/', json_encode($seen)));

// Settings
[$code, $form] = $ask($anna, 'GET', $at($one, '/settings'));
$is('the form', [200, false], [$code, str_contains(json_encode($form), '4711')]);
$before = $all();
[$code, $answer] = $ask($anna, 'POST', $at($one, '/settings'), ['mark' => $form['mark'], 'values' => ['name' => 'Birch', 'players' => 40, 'mode' => 'Creative']]);
$is('saved at once while it is off', [200, ['Birch', 40, 'Creative', 'geheim-4711']], [$code, [($c = $json('config.json'))['ServerName'], $c['MaxPlayers'], $c['Defaults']['GameMode'], $c['Password']]]);
$is('nothing else changed', ['config.json'], array_keys(array_diff_assoc($all(), $before)));
$is('somebody was faster', [409, 'Birch'], [$ask($anna, 'POST', $at($one, '/settings'), ['mark' => $form['mark'], 'values' => ['name' => 'Late']])[0], $json('config.json')['ServerName']]);
$form = $ask($anna, 'GET', $at($one, '/settings'))[1];
$keep('config.json', json_encode(['More' => 1] + $json('config.json')));
$is('the game wrote the same anew: no change', $form['mark'], $ask($anna, 'GET', $at($one, '/settings'))[1]['mark']);
$keep('config.json', array_diff_key($json('config.json'), ['More' => 1]));
$form = $ask($anna, 'GET', $at($one, '/settings'))[1];
$is('a wrong value is refused', [422, 40], [$ask($anna, 'POST', $at($one, '/settings'), ['mark' => $form['mark'], 'values' => ['players' => 0]])[0], $json('config.json')['MaxPlayers']]);
$is('the state before is there', 1, count($form['before'] ?? []));
$later += 5;
$is('and comes back', [200, 'Oak'], [$ask($anna, 'POST', $at($one, '/settings/back'), ['mark' => $form['mark'], 'id' => $form['before'][0]['id'], 'stamp' => $form['before'][0]['id']])[0], $json('config.json')['ServerName']]);
$work();
$form = $ask($anna, 'GET', $at($one, '/settings'), ['world' => 'Caves'])[1];
$is('a world has its own', [200, true, false], [$ask($anna, 'POST', $at($one, '/settings'), ['world' => 'Caves', 'mark' => $form['mark'], 'values' => ['pvp' => false]])[0], array_column($form['rows'], 'value', 'id')['pvp'], $json('universe/worlds/Caves/config.json')['IsPvpEnabled']]);
$is('no world elsewhere', 404, $ask($anna, 'GET', $at($one, '/settings'), ['world' => '../..'])[0]);
$work();

// A server that runs is stopped only when it was said so
[$node->state, $node->up] = ['running', 100];
$form = $ask($anna, 'GET', $at($one, '/settings'))[1];
$is('it runs: asked first', [409, []], [$ask($anna, 'POST', $at($one, '/settings'), ['mark' => $form['mark'], 'values' => ['name' => 'Elm']])[0], $node->signals]);
$is('then it is begun', [200, 'Oak'], [$ask($anna, 'POST', $at($one, '/settings'), ['mark' => $form['mark'], 'values' => ['name' => 'Elm'], 'restart' => true])[0], $json('config.json')['ServerName']]);
$is('nothing else meanwhile', 409, $ask($anna, 'POST', $at($one, '/worlds/copy'), ['restart' => true])[0]);
$is('stopped, written, started', ['done', ['stop', 'start'], 'Elm'], [$work()->status, $node->signals, $json('config.json')['ServerName']]);
$node->stubborn = true;
[$node->signals, $node->state] = [[], 'running'];
$form = $ask($anna, 'GET', $at($one, '/settings'))[1];
$ask($anna, 'POST', $at($one, '/settings'), ['mark' => $form['mark'], 'values' => ['name' => 'Fir'], 'restart' => true]);
$job = $work();
$is('one that does not stop is never killed', ['failed', 'stubborn', false, 'Elm'], [$job->status, $job->note, in_array('kill', $node->signals, true), $json('config.json')['ServerName']]);
$node->stubborn = false;

// Players, while it is off
$node->state = 'offline';
$is('an administrator', [200, ['hytale:Admin']], [$ask($anna, 'POST', $at($one, '/players'), ['list' => 'admin', 'act' => 'add', 'id' => $ids[0]])[0], $json('permissions.json')['users'][$ids[0]]['groups'] ?? null]);
$work();
$is('already so', 'already', $ask($anna, 'POST', $at($one, '/players'), ['list' => 'admin', 'act' => 'add', 'id' => strtoupper($ids[0])])[1]['how'] ?? null);
$is('a name is not enough while it is off', 422, $ask($anna, 'POST', $at($one, '/players'), ['list' => 'banned', 'act' => 'add', 'id' => 'Bob'])[0]);
$is('a ban with a reason', ['done', 'too loud'], [$ask($anna, 'POST', $at($one, '/players'), ['list' => 'banned', 'act' => 'add', 'id' => $ids[1], 'why' => 'too loud'])[1]['how'] ?? null, $json('bans.json')['Bans'][0]['Reason'] ?? null]);
$work();
$ask($anna, 'POST', $at($one, '/players'), ['list' => 'gate', 'act' => 'add']);
$work();
$is('only people on the list', true, $json('config.json')['RequireJoinPermission'] ?? null);
$is('a group nobody made', 404, $ask($anna, 'POST', $at($one, '/players'), ['list' => 'group', 'act' => 'add', 'id' => $ids[1], 'group' => 'Nope'])[0]);
$guest($one, $ben, ['ext.hytale.view', 'ext.hytale.players', 'file.read', 'file.read-content', 'file.create', 'file.update', 'control.console']);
$is('whoever may ban may not make administrators', [403, 403], [$ask($ben, 'POST', $at($one, '/players'), ['list' => 'admin', 'act' => 'add', 'id' => $ids[1]])[0], $ask($ben, 'POST', $at($one, '/players'), ['list' => 'group', 'act' => 'add', 'id' => $ids[1], 'group' => 'hytale:Admin'])[0]]);

// Players, while it runs: the game does it
[$node->state, $node->up] = ['running', 30];
$keep('logs/'.gmdate('Y-m-d_H-i-s', time() + $later - 29).'_server.log', '');
$logs('HytaleServer', 'Starting HytaleServer');
$logs('Universe|P', "Adding player 'Bob ($ids[1])");
$logs('Universe|P', "Adding player 'Bobby ($ids[0])");
[$code, $people] = $ask($anna, 'GET', $at($one, '/players'));
$is('who is on', [200, 2, ['Bob', 'Bobby']], [$code, $people['count'], array_column($people['on'], 'name')]);
$is('its own command', ['done', "/unban $ids[1]"], [$ask($anna, 'POST', $at($one, '/players'), ['list' => 'allowed', 'act' => 'add', 'id' => $ids[1]])[1]['how'] ?? null, $ask($anna, 'POST', $at($one, '/players'), ['list' => 'banned', 'act' => 'drop', 'id' => $ids[1]])[0] === 200 ? end($node->said) : null]);
$is('no line of somebody else', [422, false], [$ask($anna, 'POST', $at($one, '/players'), ['list' => 'banned', 'act' => 'add', 'id' => "Bob\n/stop"])[0], in_array('/stop', $node->said, true)]);
$is('the shorter name would hit two', 409, $ask($anna, 'POST', $at($one, '/players/kick'), ['id' => $ids[1]])[0]);
$is('thrown out', [200, '/kick Bobby'], [$ask($anna, 'POST', $at($one, '/players/kick'), ['id' => $ids[0]])[0], end($node->said)]);
$is('said to everybody, as one line', [200, '/say Hello all'], [$ask($anna, 'POST', $at($one, '/players/say'), ['text' => 'Hello, "all"'])[0], end($node->said)]);
$is('forgotten', [200, 0], [$ask($anna, 'POST', $at($one, '/players/forget'))[0], Seen::query()->count()]);

// Signing in
$is('asks for a code', [200, '/auth login device'], [$ask($anna, 'POST', $at($one, '/signin'), ['act' => 'begin'])[0], end($node->said)]);
$is('the code of the game', ['code', 'ABCD2345'], [($seen = $ask($anna, 'GET', $at($one, '/overview'))[1])['signin']['how'], $seen['signin']['code']['word'] ?? null]);
$guest($one, $ben, ['ext.hytale.view', 'control.console']);
$is('only for whoever may', [null, 403], [$ask($ben, 'GET', $at($one, '/overview'))[1]['signin']['code'], $ask($ben, 'POST', $at($one, '/signin'), ['act' => 'begin'])[0]]);
$ask($anna, 'POST', $at($one, '/signin'), ['act' => 'keep']);
$is('remembered', '/auth persistence Encrypted', end($node->said));

// Worlds
$fill();
$listed = $ask($anna, 'GET', $at($one, '/worlds'))[1];
$is('both worlds', [['default', 'Caves'], ['100', '101']], [array_column($listed['worlds'], 'name'), array_column($listed['worlds'], 'seed')]);
$whole = $all();
$is('a copy of everything', 'done', $ask($anna, 'POST', $at($one, '/worlds/copy'))[0] === 200 ? $work()->status : null);
$later += 2;
$is('a copy of one', 'done', $ask($anna, 'POST', $at($one, '/worlds/copy'), ['of' => 'Caves'])[0] === 200 ? $work()->status : null);
$copies = $ask($anna, 'GET', $at($one, '/worlds'))[1]['copies'];
$is('what is in them', [['Caves', ''], ['Caves', 'default']], [array_column($copies, 'of'), (function (array $in): array {
    sort($in);

    return $in;
})($copies[1]['worlds'])]);
$is('the server is as before', $whole, $all());
exec('tar -tzf '.escapeshellarg($node->root.'/.hytale-bloxent/worlds/'.$copies[1]['id'].'/world.tar.gz'), $inside);
$is('the sign-in is in no copy', false, str_contains(implode(' ', $inside), 'auth.enc'));
$later += 2;
$is('renamed, and people still come into it', ['done', 'Home', true], [$ask($anna, 'POST', $at($one, '/worlds/rename'), ['of' => 'default', 'as' => 'Home'])[0] === 200 ? $work()->status : null, $json('config.json')['Defaults']['World'], is_dir("$node->root/universe/worlds/Home/chunks")]);
$is('the open one is not deleted', 409, $ask($anna, 'POST', $at($one, '/worlds/drop'), ['of' => 'Home'])[0]);
$ask($anna, 'POST', $at($one, '/worlds/choose'), ['name' => 'Caves']);
$is('another one to come into', ['done', 'Caves'], [$work()->status, $json('config.json')['Defaults']['World']]);
$later += 2;
$ask($anna, 'POST', $at($one, '/worlds/drop'), ['of' => 'Home']);
$is('deleted, with a way back', ['done', false, 'gone'], [$work()->status, is_dir("$node->root/universe/worlds/Home"), ($gone = $ask($anna, 'GET', $at($one, '/worlds'))[1]['copies'][0])['why']]);
$later += 2;
$ask($anna, 'POST', $at($one, '/worlds/bring'), ['from' => 'copy', 'id' => $gone['id'], 'as' => 'Home']);
$is('back', ['done', $whole['universe/worlds/default/chunks/0.0.region.bin']], [($job = $work())->status.($job->note ?? ''), $all()['universe/worlds/Home/chunks/0.0.region.bin'] ?? null]);
$later += 2;
$ask($anna, 'POST', $at($one, '/worlds/bring'), ['from' => 'world', 'id' => 'Caves', 'as' => 'Caves two']);
$is('a second one gets a number of its own', ['done', false, true], [($job = $work())->status.($job->note ?? ''), isset(($json('universe/worlds/Caves two/config.json') ?? ['UUID' => 1])['UUID']), isset($json('universe/worlds/Caves/config.json')['UUID'])]);
$ask($anna, 'POST', $at($one, '/worlds/fresh'), ['name' => 'New', 'seed' => '-77', 'mode' => 'Creative', 'enter' => true]);
$is('a new world', ['done', ['DisplayName' => 'New', 'Seed' => -77, 'GameMode' => 'Creative'], 'New'], [$work()->status, $json('universe/worlds/New/config.json'), $json('config.json')['Defaults']['World']]);
$later += 2;
$is('asked before everything is replaced', 409, $ask($anna, 'POST', $at($one, '/worlds/bring'), ['from' => 'copy', 'id' => $copies[1]['id']])[0]);
$ask($anna, 'POST', $at($one, '/worlds/bring'), ['from' => 'copy', 'id' => $copies[1]['id'], 'replace' => true]);
$is('everything as it was', ['done', $whole], [($job = $work())->status.($job->note ?? ''), $all()]);
$is('nothing of the work is left', [], array_diff(scandir("$node->root/.hytale-bloxent/unpacked"), ['.', '..']));
foreach (['../x', '.', 'a/b', 'x..', "a\0b"] as $bad) {
    $is('no way out: '.json_encode($bad), true, $ask($anna, 'POST', $at($one, '/worlds/fresh'), ['name' => $bad])[0] === 422 && $ask($anna, 'POST', $at($one, '/worlds/drop'), ['of' => $bad])[0] >= 404);
}

// Uploads and backups of the game
$later += 2;
$keep('.hytale-bloxent/arrivals/worlds/save.zip', $zip(['stuff/worlds/A/config.json' => '{"Seed": 5}', 'stuff/worlds/B/config.json' => '{"Seed": 6}']));
$is('which worlds are in it', ['A', 'B'], $ask($anna, 'GET', $at($one, '/worlds/inside'), ['from' => 'file', 'id' => 'save.zip'])[1]['worlds'] ?? null);
$keep('.hytale-bloxent/unpacked/1-0/old.bin', 'left by work that broke off');
$ask($anna, 'POST', $at($one, '/worlds/bring'), ['from' => 'file', 'id' => 'save.zip', 'of' => 'B', 'as' => 'Bee']);
$is('the one that was chosen', ['done', 6], [($job = $work())->status.($job->note ?? ''), $json('universe/worlds/Bee/config.json')['Seed'] ?? null]);
$is('what earlier work left behind goes too', false, file_exists("$node->root/.hytale-bloxent/unpacked/1-0"));
$before = $all();
foreach (['wide' => fn (int $n): string => "W/$n/", 'deep' => fn (int $n): string => 'W/'.intdiv($n, 3)."/a/$n.txt", 'flat' => fn (int $n): string => "W/$n.bin"] as $name => $called) {
    $keep('.hytale-bloxent/arrivals/worlds/many.zip', $zip(['W/config.json' => '{}'] + array_fill_keys(array_map($called, range(1, $name === 'flat' ? 25_001 : 16_000)), '')));
    $is("more than can be listed is not unpacked: $name", [409, 'crowded'], [($said = $ask($anna, 'GET', $at($one, '/worlds/inside'), ['from' => 'file', 'id' => 'many.zip']))[0], $said[1]['stop'] ?? null]);
}
unlink("$node->root/.hytale-bloxent/arrivals/worlds/many.zip");
$keep('.hytale-bloxent/arrivals/worlds/evil.zip', $zip(['../../../config.json' => '{}', 'worlds/A/config.json' => '{}']));
$ask($anna, 'POST', $at($one, '/worlds/bring'), ['from' => 'file', 'id' => 'evil.zip', 'as' => 'Evil']);
$is('an archive that wants out is not unpacked', ['failed', 'archive', $before], [($job = $work())->status, $job->note, $all()]);
$config = $json('config.json');
$keep('config.json', ['Backup' => ['Enabled' => true, 'Directory' => 'backups']] + $config);
$keep('backups/2026-12-28_10-00-00.zip', $zip(['worlds/default/config.json' => '{"Seed": 9}', 'players/a.json' => '{}']));
$is('backups of the game are found', ['2026-12-28_10-00-00.zip'], array_column($ask($anna, 'GET', $at($one, '/worlds'))[1]['autos']['all'], 'id'));
$later += 2;
$ask($anna, 'POST', $at($one, '/worlds/bring'), ['from' => 'auto', 'id' => '2026-12-28_10-00-00.zip', 'replace' => true]);
$is('all of it comes back, the settings stay', ['done', 9, 'Oak', false], [($job = $work())->status.($job->note ?? ''), $json('universe/worlds/default/config.json')['Seed'] ?? null, $json('config.json')['ServerName'], is_dir("$node->root/universe/worlds/Caves")]);
$is('a link to a copy, and it is written down', [200, true], [$ask($anna, 'GET', $at($one, '/worlds/link'), ['from' => 'copy', 'id' => $copies[1]['id']])[0], DB::table('activity_logs')->where('event', 'like', 'server:%')->count() > 10]);

// Something breaks off in the middle
$fill();
$before = $all();
$later += 2;
$copy = $ask($anna, 'GET', $at($one, '/worlds'))[1]['copies'];
$ask($anna, 'POST', $at($one, '/worlds/copy'));
$work();
$stamp = $ask($anna, 'GET', $at($one, '/worlds'))[1]['copies'][0]['id'];
$keep('universe/worlds/default/chunks/1.0.region.bin', 'newer');
$before = $all();
$node->full = true;
$later += 2;
$ask($anna, 'POST', $at($one, '/worlds/bring'), ['from' => 'copy', 'id' => $stamp, 'replace' => true]);
$is('a full disk changes nothing', ['failed', 'full', $before], [($job = $work())->status, $job->note, $all()]);
$node->full = false;
[$node->state, $node->up, $node->signals] = ['running', 50, []];
$node->fails['files/decompress'] = 2;
$later += 2;
$ask($anna, 'POST', $at($one, '/worlds/bring'), ['from' => 'copy', 'id' => $stamp, 'replace' => true, 'restart' => true]);
$is('a node that was away for a moment is waited for', ['done', ['stop', 'start']], [($job = $work())->status.($job->note ?? ''), $node->signals]);

// Mods
$fill();
$list = $ask($anna, 'GET', $at($one, '/mods'))[1];
$is('what a mod says itself', [['Lamps', '1.0.0', 'Oak:Lamps', '>=0.7.0 <0.8.2', 'yes', 'no', 'Mia']], array_map(fn (array $one): array => [$one['name'], $one['version'], $one['key'], $one['range'], $one['fits'], $one['next'], $one['by']], $list['mods']));
$is('switched off', ['done', false, true], [$ask($anna, 'PUT', $at($one, '/mods'), ['ids' => ['on/Lamps-1.0.jar'], 'on' => false])[0] === 200 ? $work()->status : null, is_file("$node->root/mods/Lamps-1.0.jar"), is_file("$node->root/.hytale-bloxent/mods-off/Lamps-1.0.jar")]);
$is('and on again', ['done', true], [$ask($anna, 'PUT', $at($one, '/mods'), ['ids' => ['off/Lamps-1.0.jar'], 'on' => true])[0] === 200 ? $work()->status : null, is_file("$node->root/mods/Lamps-1.0.jar")]);
// A file the game is just writing. How often it waits is counted, not how long that takes.
$slept = 0;
Illuminate\Support\Sleep::fake();
Illuminate\Support\Sleep::whenFakingSleep(function () use (&$slept): void {
    $slept++;
});
$waits = function (callable $do) use (&$slept): array {
    $slept = 0;
    app()->forgetScopedInstances();

    return [$do(), $slept];
};
$config = "$node->root/config.json";
$settings = fn (): int => $ask($anna, 'GET', $at($one, '/settings'))[0];
touch($config, Hytale\time());
$node->torn = 1;
$is('read just while the game writes', [200, 1], $waits($settings));
touch($config, Hytale\time());
$node->torn = 99;
$is('one that stays broken is said to be, after two waits', [409, 2], $waits($settings));
touch($config, Hytale\time() - 60);
$is('one nobody touched lately is not waited for', [409, 0], $waits($settings));
touch($config, Hytale\time());
$is('the overview opens it often and waits twice in all', [200, 2], $waits(fn (): int => $ask($anna, 'GET', $at($one, '/overview'))[0]));
$node->torn = 0;
$broken = function (string $below, int $ago = 0) use ($node): void {
    foreach (range(1, 50) as $n) {
        @mkdir("$node->root/$below/Broken $n", 0777, true);
        file_put_contents("$node->root/$below/Broken $n/config.json", '{"a": ');
        touch("$node->root/$below/Broken $n/config.json", Hytale\time() - $ago);
    }
};
$open = function () use ($one): int {
    $files = Hytale\Place::of($one->fresh())->files;

    return count(array_filter(range(1, 50), function (int $n) use ($files): bool {
        try {
            return Hytale\Doc::open($files, "mods/Broken $n/config.json") === null;
        } catch (Hytale\Refused $problem) {
            return $problem->getMessage() === 'broken';
        }
    }));
};
$broken('mods');
$is('50 broken files, two waits', [50, 2], $waits($open));
$broken('mods', 60);
$is('50 old broken files, none', [50, 0], $waits($open));
$broken('universe/worlds');
$is('a list of 50 broken worlds waits for none', [200, 0], $waits(fn (): int => $ask($anna, 'GET', $at($one, '/worlds'))[0]));
foreach (range(1, 50) as $n) {
    foreach (['mods', 'universe/worlds'] as $below) {
        unlink("$node->root/$below/Broken $n/config.json");
        rmdir("$node->root/$below/Broken $n");
    }
}
Illuminate\Support\Sleep::fake(false);
[$lamps, $wire] = ['0f0f0f0f-0000-0000-0000-000000000001', '0f0f0f0f-0000-0000-0000-000000000002'];
$new = $zip(['manifest.json' => $manifest('Lamps', '2.0.0', '>=0.8.0', ['Oak:Wire' => '*'])]);
$wired = $zip(['manifest.json' => $manifest('Wire', '1.1.0', '*')]);
$one_of = fn (string $id, string $title): array => ['id' => $id, 'title' => $title, 'author' => 'Mia', 'description' => 'Pigs &amp; sheep', 'classification' => 'PLUGIN', 'downloadCount' => 5, 'updatedAt' => '2026-12-20T10:00:00'];
$api = 'https://api.modtale.net/api/v1';
$web["$api/projects?"] = ['content' => [$one_of($lamps, 'Lamps')], 'totalElements' => 1, 'totalPages' => 1];
$web["$api/projects/$lamps/versions"] = ['versions' => [
    ['versionNumber' => '2.0.0', 'channel' => 'RELEASE', 'releaseDate' => '2026-12-20T10:00:00', 'fileUrl' => 'files/plugin/lamps-2.jar', 'manifestId' => 'Oak:Lamps', 'gameVersions' => ['0.8.0', '0.8.3'], 'dependencies' => [['projectId' => $wire, 'projectTitle' => 'Wire', 'dependencyType' => 'REQUIRED']]],
    ['versionNumber' => '2.1.0', 'channel' => 'BETA', 'releaseDate' => '2026-12-22T10:00:00', 'fileUrl' => 'files/plugin/lamps-21.jar', 'manifestId' => 'Oak:Lamps', 'gameVersions' => ['0.8.0'], 'dependencies' => []],
]];
$web["$api/projects/$wire/versions"] = ['versions' => [['versionNumber' => '1.1.0', 'channel' => 'RELEASE', 'releaseDate' => '2026-12-01T10:00:00', 'fileUrl' => 'files/plugin/wire.jar', 'manifestId' => 'Oak:Wire', 'gameVersions' => ['0.8.0'], 'dependencies' => []]]];
$web["$api/projects/$lamps"] = $one_of($lamps, 'Lamps');
$web["$api/projects/$wire"] = $one_of($wire, 'Wire');
$shop = ['lamps-2.jar' => $new, 'wire.jar' => $wired];
foreach ($shop as $name => $body) {
    $web["https://cdn.modtale.net/files/plugin/$name"] = $body;
}
$is('found', [['Lamps', 'Pigs & sheep']], array_map(fn (array $one): array => [$one['title'], $one['about']], $ask($anna, 'GET', $at($one, '/store'), ['words' => 'lamps'])[1]['results'] ?? []));
$calm = $web["$api/projects?"];
$times = 0;
$web["$api/projects?"] = function () use (&$times, $calm) {
    return Illuminate\Support\Facades\Http::response(++$times === 1 ? '' : $calm);
};
$is('an empty answer of Modtale is asked for once more', [200, 1, 2], [($once = $ask($anna, 'GET', $at($one, '/store'), ['words' => 'flaky']))[0], count($once[1]['results'] ?? []), $times]);
$web["$api/projects?"] = fn () => Illuminate\Support\Facades\Http::response('');
$is('and twice nothing is said as it is', 422, $ask($anna, 'GET', $at($one, '/store'), ['words' => 'silent'])[0]);
$web["$api/projects?"] = $calm;
$plan = $ask($anna, 'GET', $at($one, '/store/plan'), ['project' => $lamps])[1];
$is('with what it needs, that first', [['Wire', 'new'], ['Lamps', 'update']], array_map(fn (array $one): array => [$one['title'], $one['act']], $plan['items'] ?? []));
$is('a newer one is known', [['on/Lamps-1.0.jar', '2.0.0', true]], array_map(fn (array $one): array => [$one['id'], $one['version'], $one['fits']], $ask($anna, 'GET', $at($one, '/store/news'))[1]['news'] ?? []));
$before = $all();
// A head without a body has no length here, as our answers are made; the real host names it.
foreach ($shop as $name => $body) {
    $web["https://cdn.modtale.net/files/plugin/$name"] = fn ($request) => Illuminate\Support\Facades\Http::response('', 200, ['Content-Length' => (string) strlen($body)]);
}
$ask($anna, 'POST', $at($one, '/mods/install'), ['project' => $lamps]);
$is('what does not arrive whole is not installed', ['failed', 'fetch_failed', $before], [($job = $work())->status, $job->note, $all()]);
$real = $under;
$node->shop = $shop;
$later += 2;
$ask($anna, 'POST', $at($one, '/mods/install'), ['project' => $lamps]);
$is('installed', ['done', true, true, false], [($job = $work())->status.($job->note ?? ''), is_file("$node->root/mods/wire.jar"), is_file("$node->root/mods/lamps-2.jar"), is_file("$node->root/mods/Lamps-1.0.jar")]);
$gone = $ask($anna, 'GET', $at($one, '/mods'))[1];
$is('the old one has a way back', ['Lamps-1.0.jar'], array_column($gone['gone'] ?? [], 'name'));
$is('nothing missing', [[], []], array_column($gone['mods'], 'missing'));
$later += 2;
$is('one that is needed is missed', ['Oak:Wire'], (function () use ($ask, $anna, $at, $one, $work): array {
    $ask($anna, 'POST', $at($one, '/mods/drop'), ['id' => 'on/wire.jar']);
    $work();

    return array_merge(...array_column($ask($anna, 'GET', $at($one, '/mods'))[1]['mods'], 'missing'));
})());
$keep('.hytale-bloxent/arrivals/mods/no.jar', $zip(['readme.txt' => 'x']));
$is('no mod', 422, $ask($anna, 'POST', $at($one, '/mods/take'), ['file' => 'no.jar'])[0]);
$keep('.hytale-bloxent/arrivals/mods/Lamps-3.jar', $zip(['manifest.json' => $manifest('Lamps', '3.0.0')]));
$is('replaces only when it was said', [409, 'done'], [$ask($anna, 'POST', $at($one, '/mods/take'), ['file' => 'Lamps-3.jar'])[0], $ask($anna, 'POST', $at($one, '/mods/take'), ['file' => 'Lamps-3.jar', 'replace' => true])[0] === 200 ? $work()->status : null]);
$form = $ask($anna, 'GET', $at($one, '/mods/config'), ['file' => 'Oak_Lamps/config.json'])[1];
$is('settings of a mod', [200, ['Bright' => 7]], [$ask($anna, 'POST', $at($one, '/mods/config'), ['file' => 'Oak_Lamps/config.json', 'mark' => $form['mark'], 'values' => ['0' => '7']])[0], $json('mods/Oak_Lamps/config.json')]);
$keep('mods/Blank-1.0.jar', $zip(['manifest.json' => $manifest('Blank', '1.0.0', '0.0.0')]));
$is('0.0.0 is no statement about the game', [[null, 'unknown']], array_values(array_map(fn (array $one): array => [$one['range'], $one['fits']], array_filter($ask($anna, 'GET', $at($one, '/mods'))[1]['mods'], fn (array $one): bool => $one['name'] === 'Blank'))));
unlink("$node->root/mods/Blank-1.0.jar");
$is('no other file', [404, 404], [$ask($anna, 'GET', $at($one, '/mods/config'), ['file' => '../config.json'])[0], $ask($anna, 'GET', $at($one, '/mods/config'), ['file' => 'Lamps-3.jar'])[0]]);
$is('only their own hosts were asked', [], array_values(array_filter($node->asked, fn (string $line): bool => preg_match('~^(GET|HEAD) https://(api\.modtale\.net/api/v1/|cdn\.modtale\.net/files/|maven\.hytale\.com/)~', $line) !== 1)));

// Restarts
$fill();
[$node->state, $node->up] = ['running', 40];
$logs('HytaleServer', 'Starting HytaleServer');
$logs('Universe|P', "Adding player 'Bob ($ids[1])");
$keep('logs/'.gmdate('Y-m-d_H-i-s', time() + $later - 39).'_server.log', implode("\n", $node->log)."\n");
[$code] = $ask($anna, 'POST', $at($one, '/restart'), ['restart' => true, 'warn' => 5, 'text' => 'Restart in {minutes} minutes', 'copy' => true]);
$work(1);
$is('told first, still running', [200, ['/say Restart in 5 minutes'], []], [$code, $node->said, $node->signals]);
$is('and it can be called off', [200, 'called_off', []], [$ask($anna, 'POST', $at($one, '/calloff'))[0], $work()->note, $node->signals]);
$node->said = [];
$ask($anna, 'POST', $at($one, '/restart'), ['restart' => true, 'warn' => 5, 'text' => 'Restart in {minutes} minutes', 'copy' => true]);
$is('else it goes through', ['done', ['5', '3', '1'], ['stop', 'start'], 1], [($job = $work())->status.($job->note ?? ''), array_map(fn (string $line): string => preg_replace('/\D/', '', $line), $node->said), $node->signals, count(glob("$node->root/.hytale-bloxent/worlds/*/world.tar.gz"))]);
$is('and then it is too late', 404, $ask($anna, 'POST', $at($one, '/calloff'))[0]);

// Planned restarts
$node->state = 'offline';
$plan = ['on' => true, 'times' => ['04:00'], 'days' => [1, 2, 3, 4, 5, 6, 7], 'zone' => 'Europe/Vienna', 'wait' => 0, 'copy' => true, 'careful' => true, 'warn' => 0, 'text' => ''];
[$code, $answer] = $ask($anna, 'PUT', $at($one, '/plan/restart'), $plan);
$is('planned', [200, true], [$code, Plan::of($one)->next_at > time()]);
$due = function () use ($one, &$later, $work): Plan {
    $row = Plan::of($one);
    $row->next_at = time() + $later - 5;
    $row->save();
    Cache::flush();
    new Look($one->id)->handle();
    $work();

    return Plan::of($one->fresh());
};
[$node->state, $node->up, $node->signals] = ['running', 500, []];
$row = $due();
$is('a new version would break a mod: left out', ['mods_break', []], [$row->note, $node->signals]);
$keep('mods/Lamps-1.0.jar', $zip(['manifest.json' => $manifest('Lamps', '1.0.0', '>=0.8.0')]));
$row = $due();
$is('nothing breaks: done, with a copy', [null, ['stop', 'start'], 'planned', 'done'], [$row->note, $node->signals, ($job = Job::query()->latest('id')->first())->kind, $job->status]);

// The version, with the egg that can hold one
$node->root = '/tmp/two';
$fill('Server');
$seen = $ask($anna, 'GET', $at($two, '/version'))[1];
$is('follows the newest', ['on', '0.8.0', '0.8.3', true, true], [$seen['way'], $seen['now']['version'], $seen['newest'], $seen['newer'], $seen['holds']]);
$value = fn (string $name): ?string => (string) $two->fresh()->resolvedVariables()->firstWhere('env_variable', $name)?->server_value;
$is('held', [200, '0.8.0', 'held'], [$ask($anna, 'POST', $at($two, '/version/hold'), ['on' => true])[0], $value('SERVER_VERSION'), $ask($anna, 'GET', $at($two, '/version'))[1]['way']]);
[$node->state, $node->up, $node->signals] = ['running', 500, []];
$later += 2;
$is('updated, with a copy first', [200, 'done', ['stop', 'start'], 'latest', 'update'], [$ask($anna, 'POST', $at($two, '/version/update'), ['restart' => true])[0], ($job = $work())->status.($job->note ?? ''), $node->signals, $value('SERVER_VERSION'), $ask($anna, 'GET', $at($two, '/worlds'))[1]['copies'][0]['why'] ?? null]);
$node->root = '/tmp/one';
$is('the other egg cannot be held', 403, $ask($anna, 'POST', $at($one, '/version/hold'), ['on' => true])[0]);

// With our other extensions
$node->state = 'offline';
$heard = false;
Event::listen('byteprint.working', function (Server $of, string $asker) use (&$heard): array {
    return $heard ? [['extension' => 'eggs', 'title' => 'Eggs', 'since' => 1, 'job' => '1']] : [];
});
$heard = true;
$is('another one is at work', 409, $ask($anna, 'POST', $at($one, '/worlds/copy'))[0]);
$heard = false;
$ask($anna, 'POST', $at($one, '/worlds/copy'));
$is('the others hear of ours', [['hytale', 'eggs'], []], [array_merge(...array_map(fn (mixed $one): array => array_column((array) $one, 'extension'), Event::dispatch('byteprint.working', [$one, 'automation']))) ? ['hytale', 'eggs'] : [], array_values(array_filter(array_merge(...array_filter(Event::dispatch('byteprint.working', [$one, 'hytale'])))))]);
$work();
$is('free again', [], Jobs::said($one));

// What stands in the log of the panel
$kinds = DB::table('activity_logs')->where('event', 'like', 'server:hytale.%')->distinct()->pluck('event')->map(fn (string $event): string => substr($event, 7))->all();
$missing = [];
foreach (['en', 'ar', 'de', 'fr', 'es', 'ru', 'zh'] as $language) {
    $said = (require __DIR__."/../resources/activity/$language/activity.php")['server']['hytale'];
    foreach ($kinds as $kind) {
        isset($said[substr($kind, 7)]) || $missing[] = "$language $kind";
    }
}
$is('every line has a sentence', [[], true], [$missing, count($kinds) > 25]);
$is('and no secret', 0, DB::table('activity_logs')->where('properties', 'like', '%4711%')->orWhere('properties', 'like', '%ABCD2345%')->count());
$is('nor do the jobs keep one', 0, DB::table('hytale_jobs')->where('data', 'like', '%geheim%')->count());
// Every address and the rights it takes, written down here a second time: with one of them missing it is shut, with exactly these it is not.
$read = ['file.read', 'file.read-content'];
$write = [...$read, 'file.create', 'file.update'];
$files = [...$write, 'file.delete', 'file.archive'];
$power = ['control.stop', 'control.start'];
$gate = ['list' => 'gate', 'act' => 'add'];
$table = [
    'GET overview' => ['view'], 'GET now' => ['view'], 'GET plan' => ['view'], 'GET version' => ['view', ...$read],
    'GET settings' => ['settings', ...$read], 'POST settings' => ['settings', ...$write], 'POST settings/back' => ['settings', ...$write],
    'GET players' => ['players'], 'POST players' => ['players', ...$write], 'POST players/kick' => ['players', 'control.console'], 'POST players/say' => ['players', 'control.console'], 'PUT players/keep' => ['players'], 'POST players/forget' => ['players'],
    'GET worlds' => ['worlds', ...$read], 'GET worlds/link' => ['worlds', ...$read], 'GET worlds/inside' => ['worlds', ...$read], 'POST worlds/copy' => ['worlds', ...$files], 'POST worlds/auto' => ['worlds', 'control.console'],
    'POST worlds/bring' => ['worlds', ...$files], 'POST worlds/rename' => ['worlds', ...$write], 'POST worlds/choose' => ['worlds', ...$write], 'POST worlds/fresh' => ['worlds', ...$write], 'POST worlds/drop' => ['worlds', ...$files],
    'POST worlds/upload' => ['worlds', ...$files], 'POST worlds/forget' => ['worlds', ...$files],
    'GET mods' => ['mods', ...$read], 'GET mods/config' => ['mods', ...$read], 'GET store' => ['mods'], 'GET store/plan' => ['mods', ...$read], 'GET store/news' => ['mods', ...$read], 'PUT mods' => ['mods', ...$write], 'POST mods/install' => ['mods', ...$files],
    'POST mods/upload' => ['mods', ...$files], 'POST mods/take' => ['mods', ...$files], 'POST mods/drop' => ['mods', ...$files], 'POST mods/gone' => ['mods', ...$files], 'POST mods/config' => ['mods', ...$write],
    'POST restart' => ['restart', ...$power], 'POST calloff' => ['restart'], 'POST signin' => ['signin', 'control.console'], 'PUT plan/restart' => ['restart', ...$power], 'POST version/update' => ['restart', ...$files, ...$power], 'POST version/hold' => ['restart', 'startup.update', ...$read],
];
$known = [];
foreach (Route::getRoutes() as $route) {
    [, $path] = explode('extensions/hytale/', $route->uri(), 2) + [1 => 'here'];
    foreach (array_diff($route->methods(), ['HEAD']) as $method) {
        $path === 'here' || ! str_contains($route->uri(), 'servers/{server}/extensions/hytale/') || $known[] = "$method $path";
    }
}
$is('the table has every address', [], [...array_diff($known, array_keys($table)), ...array_diff(array_keys($table), $known)]);
/** Whether these rights open it, once with each of them missing. @return list<string> what is not as it should be */
$judge = function (string $what, array $rights, array $data) use ($guest, $one, $ben, $ask, $at): array {
    [$method, $path] = explode(' ', $what);
    $rights = array_map(fn (string $right): string => str_contains($right, '.') ? $right : "ext.hytale.$right", $rights);
    $bad = [];
    foreach ([...$rights, null] as $without) {
        $guest($one, $ben, ['websocket.connect', ...array_values(array_diff($rights, [$without]))]);
        Job::query()->where('server_id', $one->id)->delete();
        $code = $ask($ben, $method, $at($one, "/$path"), $data)[0];
        ($code === 403) === ($without !== null) || $bad[] = "$what without ".($without ?? 'nothing').": $code";
    }

    return $bad;
};
$fill();
[$node->state, $node->up] = ['offline', 0];
$bad = [];
foreach ($table as $what => $rights) {
    $bad = [...$bad, ...$judge($what, $rights, $what === 'POST players' ? $gate : [])];
}
$is('each address takes exactly its rights', [], $bad);
$plan = ['on' => true, 'times' => ['05:00'], 'days' => [1], 'zone' => 'UTC', 'wait' => 0, 'copy' => false, 'careful' => true, 'warn' => 0, 'text' => ''];
$is('and more for more', [], [
    ...$judge('POST players', ['admins', ...$write], ['list' => 'admin', 'act' => 'add', 'id' => $ids[0]]),
    ...$judge('POST players', ['admins', ...$write], ['list' => 'group', 'act' => 'add', 'id' => $ids[0], 'group' => 'hytale:Builder']),
    ...$judge('GET settings', ['worlds', ...$read], ['world' => 'default']),
    ...$judge('POST settings', ['worlds', ...$write], ['world' => 'default']),
    ...$judge('PUT plan/restart', ['restart', ...$power, 'worlds', ...$files], ['copy' => true] + $plan),
    ...$judge('PUT plan/restart', ['restart', ...$power, 'control.console'], ['warn' => 5, 'text' => 'Soon'] + $plan),
]);
[$node->state, $node->up] = ['running', 50];
$is('and while it runs', [], [
    ...$judge('POST players', ['players', ...$read, 'control.console'], ['list' => 'banned', 'act' => 'add', 'id' => $ids[0]]),
    ...$judge('POST worlds/fresh', ['worlds', ...$write, ...$power], ['name' => 'Rights', 'restart' => true]),
    ...$judge('POST worlds/copy', ['worlds', ...$files, ...$power], ['restart' => true]),
    ...$judge('POST restart', ['restart', ...$power, 'worlds', ...$files], ['restart' => true, 'copy' => true]),
    ...$judge('POST restart', ['restart', ...$power, 'control.console'], ['restart' => true, 'warn' => 5, 'text' => 'Soon']),
]);
// It came on after the person was judged.
Job::query()->delete();
$is('nobody stops it who was not asked for that', 'restart_needed', rescue(fn (): string => Hytale\Jobs::begin($one, $anna, 'fresh', ['do' => [['type' => 'fresh']], 'rights' => $write, 'about' => []])->status, fn (Throwable $stop): string => $stop->getMessage(), false));
$end();
