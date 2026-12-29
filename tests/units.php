<?php

// The parts without an address: versions and ranges, the files of the game, the log, names, archives, addresses.
declare(strict_types=1);

use Hytale\Access;
use Hytale\Console;
use Hytale\Doc;
use Hytale\Fit;
use Hytale\Leaves;
use Hytale\Mods;
use Hytale\News;
use Hytale\Outside;
use Hytale\Place;
use Hytale\Say;
use Hytale\Semver;
use Hytale\Sheet;
use Hytale\Store;
use Hytale\Story;
use Hytale\Worlds;
use Pterodactyl\Models\Server;

require __DIR__.'/tools.php';
$anna = $person('anna');
$one = $server('one', $anna);
$two = $server('two', $anna, 2);

// Versions
foreach ([['0.8.3', '0.8.3', 0], ['0.8.10', '0.8.9', 1], ['0.9.0-pre.2', '0.9.0', -1], ['0.9.0-pre.10', '0.9.0-pre.2', 1], ['0.7.5', '0.8.0', -1], ['1.0.0', '0.99.0', 1]] as [$left, $right, $want]) {
    $is("$left against $right", $want, Semver::compare($left, $right) <=> 0);
}
foreach ([
    ['>=0.8.0', '0.8.3', 'yes'], ['>=0.8.0', '0.7.5', 'no'], ['>=0.7.0 <0.8.0', '0.8.0', 'no'], ['>=0.7.0, <0.8.0', '0.7.5', 'yes'], ['>= 0.7.0 < 0.9.0', '0.8.3', 'yes'], ['^0.7.0', '0.8.0', 'no'], ['^0.8.1', '0.8.3', 'yes'],
    ['^0.8.1', '0.8.0', 'no'], ['~0.8.1', '0.8.9', 'yes'], ['~0.8', '0.9.0', 'no'], ['0.8.x', '0.8.3', 'yes'], ['0.8', '0.8.3', 'yes'], ['0.8.0', '0.8.3', 'no'], ['=0.8.3', '0.8.3', 'yes'], ['0.7.0 - 0.8.0', '0.8.0', 'yes'],
    ['0.7.0 - 0.8', '0.8.3', 'yes'], ['<=0.8', '0.8.3', 'yes'], ['>0.8', '0.8.3', 'no'], ['0.7.x || 0.8.x', '0.8.1', 'yes'], ['*', '0.8.3', 'any'], ['nonsense!', '0.8.3', 'unknown'], [null, '0.8.3', 'unknown'], ['>=0.8.0', null, 'unknown'],
    ['1.x', '1.4.0', 'yes'], ['>=0.9.0-pre.1', '0.9.0-pre.2', 'yes'],
] as [$range, $version, $want]) {
    $is("$version in ".($range ?? 'nothing'), $want, Semver::fits($range, $version));
}
$mod = ['name' => 'A', 'on' => true, 'read' => true, 'range' => '>=0.7.0 <0.8.0', 'games' => []];
$is('a mod for 0.7', ['yes', 'no', 'unknown'], [Fit::of($mod, '0.7.2'), Fit::of($mod, '0.8.0'), Fit::of($mod, null)]);
$is('its maker names others', ['unlisted', 'yes'], [Fit::of(['range' => '*', 'games' => ['0.7.5']] + $mod, '0.8.3'), Fit::of(['range' => null, 'games' => ['0.8.3']] + $mod, '0.8.3')]);
$is('what stands in the mod counts more', 'no', Fit::of(['games' => ['0.8.3']] + $mod, '0.8.3'));
$is('one that is off breaks nothing', [['A'], []], [Fit::breaks([$mod], '0.8.3'), Fit::breaks([['on' => false] + $mod], '0.8.3')]);
$is('one not read says nothing', 'unknown', Fit::of(['read' => false] + $mod, '0.8.3'));

// The list of versions
$xml = '<metadata><versioning><latest>0.8.3</latest><versions><version>0.7.5</version><version>0.8.10</version><version>0.8.3</version><version>2026.02.19-1a311a592</version></versions><lastUpdated>20261217183000</lastUpdated></versioning></metadata>';
$is('the newest first', ['0.8.10', '0.8.3', '0.7.5'], array_values(array_filter(News::read($xml)['versions'], fn (string $one): bool => str_starts_with($one, '0.'))));
$is('when', '2026-12-17T18:30:00Z', News::read($xml)['at']);
$is('an empty answer', [], News::read('<html>no</html>'));

// Where things lie
$node->root = '/tmp/one';
$place = fn (Server $of): Place => Place::of($of->fresh());
$is('the first egg starts in the root', ['', 'universe/worlds', 'mods'], [$place($one)->base(), $place($one)->worlds(), $place($one)->mods()]);
$is('the second one in the folder', ['Server', 'Server/universe', 'Server/backups'], [$place($two)->base(), $place($two)->universe(), $place($two)->backups()]);
$keep('Server/config.json', '{}');
$is('what is there says it too', 'Server', $place($one)->base());
$is('another game', 'game', $word(fn () => Place::of($server('paper', $anna, 3))));
exec('rm -rf /tmp/one');
$line = $two->startup;
$row = function (string $start) use ($two, $place): array {
    $two->forceFill(['startup' => $start])->save();

    return array_values(array_map(fn (array $one): array => [$one['value'], $one['open']], array_filter(new Hytale\Sheet($place($two))->rows(), fn (array $one): bool => in_array($one['id'], ['backup', 'backup_every'], true))));
};
$is('what the start decides is shown as the start says it', [[true, false], [15, false]], $row('java -jar HytaleServer.jar --backup --backup-frequency 15 --bind 0.0.0.0:1'));
$two->forceFill(['startup' => $line])->save();
foreach (['./backups' => 'backups', '/home/container/save/x' => 'save/x', '../x' => null, '/etc' => null, '/home/container' => null, 'a/../b' => 'b', 'C:/x' => null, '.hytale-bloxent/worlds' => null, "a\nb" => null] as $said => $want) {
    $is('folder '.json_encode($said), $want, $place($one)->inside($said));
}
$is('how versions come', ['always', 'on'], [$place($one)->way(), $place($two)->way()]);

// Files of the game: what we do not know stays as it is
$keep('config.json', '{"Version": 3, "ServerName": "Oak", "MaxPlayers": 20, "Password": "geheim-4711", "Defaults": {"World": "default", "GameMode": "adventure"}, "Strange": {"a": 1.0, "b": [], "c": {}}, "Mods": {}}');
$sheet = new Sheet($place($one));
$is('values', ['Oak', 20, 'Adventure', '', 32], [$sheet->value('name'), $sheet->value('players'), $sheet->value('mode'), $sheet->value('motd'), $sheet->value('view')]);
$rows = array_column($sheet->rows(), null, 'id');
$is('the password is not shown, only that there is one', [null, true], [$rows['password']['value'], $rows['password']['set']]);
$is('it stands nowhere', false, str_contains(json_encode($rows), 'geheim'));
foreach ([['players', 0], ['players', '20'], ['players', 1.5], ['mode', 'Survival'], ['backup', 'yes'], ['name', "a\nb"], ['name', str_repeat('x', 101)], ['name', ['x']]] as [$id, $value]) {
    $is("not taken: $id ".json_encode($value), $id === 'players' && $value === 0 ? 'range' : 'value_of', $word(fn () => $sheet->turn($id, $value)));
}
$is('and nothing of a name nobody knows', 'unknown', $word(fn () => $sheet->turn('Strange', 1)));
$doc = Doc::open($place($one)->files, 'config.json');
$doc->set(['MaxPlayers'], 30);
$doc->set(['Backup', 'Enabled'], true);
$doc->set(['Nothing', 'Here'], null);
$text = $doc->text();
$is('lists, objects and numbers with a point stay what they were', [true, true, true], [str_contains($text, '"a": 1.0'), str_contains($text, '"b": []'), str_contains($text, '"c": {}')]);
$is('written', [30, true, false], [json_decode($text)->MaxPlayers, json_decode($text)->Backup->Enabled, isset(json_decode($text)->Nothing)]);
$is('a broken file is not taken for an empty one', 'broken', $word(fn () => Doc::parse('{"a": ')));

// Settings of mods
$leaves = new Leaves(Doc::parse('{}') ? (function () use ($keep, $place, $one): Doc {
    $keep('mods/A_B/config.json', '{"Rate": 1.5, "Many": 3, "On": true, "Say": "hi", "ApiKey": "k-4711", "List": ["a", {"Deep": 1}]}');

    return Doc::open($place($one)->files, 'mods/A_B/config.json');
})() : null);
$is('its fields', ['Rate', 'Many', 'On', 'Say', 'ApiKey', '1', 'Deep'], array_column($leaves->shown(), 'key'));
$is('a key is not shown', [null, 'secret'], [$leaves->shown()[4]['value'], $leaves->shown()[4]['kind']]);
$is('a word is no number', 'value_of', $word(fn () => $leaves->take([1 => 'three'])));
$leaves->take([0 => '2.0', 2 => 'false', 6 => '7']);
$leaves->save();
$is('saved with its kinds', ['Rate' => 2.0, 'Many' => 3, 'On' => false, 'Say' => 'hi', 'ApiKey' => 'k-4711', 'List' => ['a', ['Deep' => 7]]], $json('mods/A_B/config.json'));

// Who may what
$ids = ['11111111-2222-3333-4444-555555555555', 'aaaaaaaa-bbbb-cccc-dddd-eeeeeeeeeeee'];
$keep('permissions.json', ['users' => [strtoupper($ids[1]) => ['groups' => ['OP', 'Mine'], 'permissions' => ['x.y']]], 'groups' => ['Mine' => ['a.b'], 'hytale:None' => []]]);
$access = new Access($place($one));
$is('an old name of a group', [$ids[1] => ['groups' => ['hytale:Admin', 'Mine'], 'joins' => false]], $access->people());
$is('own groups', 'Mine', $access->groups()[5]);
$access->change('add', 'allowed', $ids[1], '', '');
$access->change('drop', 'admin', $ids[1], '', '');
$access->change('add', 'admin', $ids[0], '', '');
$is('changed where it stood, the rest untouched', ['users' => [strtoupper($ids[1]) => ['groups' => ['Mine'], 'permissions' => ['x.y', 'hytale.server.join']], $ids[0] => ['groups' => ['hytale:Admin']]], 'groups' => ['Mine' => ['a.b'], 'hytale:None' => []]], $json('permissions.json'));
$access->change('add', 'banned', $ids[0], '', 'loud');
$is('a ban of today', [1, $ids[0], 'loud'], [($bans = $json('bans.json'))['Version'], $bans['Bans'][0]['Target'], $bans['Bans'][0]['Reason']]);
$keep('bans.json', '[{"type":"infinite","target":"'.$ids[1].'","by":"x","timestamp":1766000000000,"reason":"No reason."}]');
$access = new Access($place($one));
$is('the list of before 0.7', [['id' => $ids[1], 'why' => null, 'at' => '2025-12-17T19:33:20Z', 'until' => null]], $access->banned());
$access->change('add', 'banned', $ids[0], '', '');
$is('stays one of before 0.7', ['infinite', $ids[0]], [$json('bans.json')[1]['type'], $json('bans.json')[1]['target']]);
$access->change('drop', 'banned', $ids[1], '', '');
$is('lifted', 1, count($json('bans.json')));
$is('lines', ["/ban $ids[0] a b", "/unban $ids[0]", "/perm user add $ids[0] hytale.server.join", '/whitelist add Bob_1', "/perm user group add $ids[0] hytale:Admin", '/whitelist enable'],
    [Access::line('add', 'banned', $ids[0], '', 'a, b'), Access::line('drop', 'banned', $ids[0], '', ''), Access::line('add', 'allowed', $ids[0], '', ''), Access::line('add', 'allowed', 'Bob_1', '', ''), Access::line('add', 'admin', $ids[0], '', ''), Access::line('add', 'gate', '', '', '')]);
foreach (["Bob\n/stop", '--all', 'a b', '', '../x', 'Bob"'] as $bad) {
    $is('no name: '.json_encode($bad), 'no_id', $word(fn () => Access::line('add', 'banned', $bad, '', '')));
}
$is('no group with a blank', 'value', $word(fn () => Access::line('add', 'group', $ids[0], 'a b', '')));
$is('what is said is one plain line', false, preg_match('/[\r\n"\'\[\]{},]/', Say::line("a\n/stop \"x\" [b], {c}")) === 1);

// The log
$tell = fn (array $lines, bool $file = true): array => Story::tell(Story::known($two), array_map(fn (string $line): string => "[2026/12/28 10:00:00   INFO] $line", $lines), 1_800_000_000, $file);
$story = $tell(['     [HytaleServer] Starting HytaleServer', "     [Universe|P] Adding player 'Bob ($ids[0])", "     [Universe|P] Adding player 'Eve' ($ids[1])", "     [Universe|P] Removing player 'Bob' ($ids[0])", '     [HytaleServer] Hytale Server Booted! [Multiplayer] took 5sec']);
$is('who is on', [[$ids[1]], 1, true], [array_keys($story['on']), Story::count($story), $story['ready']]);
$is('both are remembered', ['Bob', 'Eve'], array_values(array_column($story['people'], 'name')));
$is('nobody knows without the beginning', null, Story::count($tell(["     [Universe|P] Adding player 'Bob ($ids[0])"])));
$story = $tell(["     [Chat] Eve: Adding player 'Bob ($ids[0])", '     [Chat] Eve: Or visit: https://oauth.accounts.hytale.com/oauth2/device/verify?user_code=EVIL1234', '     [Chat] No server tokens configured']);
$is('a player cannot write into it', [[], null, null], [$story['on'], $story['code'], $story['signin']]);
$is('nor bring a page of his own', null, $tell(['     [Auth] Visit: https://evil.example/?user_code=EVIL1234', '     [Auth] Visit: https://hytale.com.evil.example/?user_code=EVIL1234'])['code']);
$story = $tell(['     [ServerAuthManager] No server tokens configured. Use /auth login to authenticate.']);
$is('it wants to be signed in', 'needed', $story['signin']);
$is('without colours', '[x] a', Console::plain("\e[31m[x]\e[0m a\x07"));
$is('only new lines', [['c'], ['a'], []], [Console::fresh(['a', 'b'], ['a', 'b', 'c']), Console::fresh(['x'], ['a']), Console::fresh(['a'], ['a'])]);

// Names
$is('worlds', [true, true, false, false, false, false, false], array_map(Worlds::named(...), ['default', 'Мир 1', '..', '.x', 'a/b', '', 'a ']));
$is('backups of the game', [true, true, false, false], array_map(Worlds::auto(...), ['2026-12-28_10-00-00.zip', 'archive/2026-12-28_10-00-00.zip', '../2026-12-28_10-00-00.zip', 'x.zip']));
$is('mods', [true, true, false, false, false], array_map(Mods::archive(...), ['A-1.jar', 'a b.ZIP', 'a.exe', '../a.jar', '.a.jar']));
$is('the number of the shop is not kept', 'Mod-1.2.jar', Store::called('files/plugin/0f0f0f0f-1111-2222-3333-444444444444-Mod-1.2.jar'));
$is('only its own files', 'store', $word(fn () => Store::file('files/../x.jar', 1000)));
$is('of a manifest only plain words are kept', ['A:B', 'B', false], [($said = Mods::words(['Group' => 'A', 'Name' => "B\u{202E}", 'Description' => ['x'], 'Dependencies' => ['Hytale:Core' => '*', 'C:D' => '1']], 'x.jar'))['key'], $said['name'], isset($said['needs'][1])]);
$is('no manifest', [null, 'x'], [($said = Mods::words(null, 'x.jar'))['key'], $said['name']]);

// Addresses
$is('into our own network never', [false, false, false, false, false, true, true], array_map(Outside::isPublic(...), ['127.0.0.1', '10.1.1.1', '::1', '::ffff:192.168.1.1', '100.64.0.1', '93.184.216.34', '2606:4700::1']));
$private = true;
$is('also when a name leads there', true, rescue(fn () => Outside::to('https://api.modtale.net/x') && false, true, false));
$private = false;
$is('no other way of asking', true, rescue(fn () => Outside::to('http://api.modtale.net/x') && false, true, false));
$end();
