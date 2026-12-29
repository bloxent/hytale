<?php

// What the panel really answers, as page.json for the tests of the page: "bash tests/dump.sh" writes it anew after a change of an answer.
declare(strict_types=1);

require __DIR__.'/tools.php';
$anna = $person('anna');
$one = $server('one', $anna, 2);
require __DIR__.'/filled.php';
$node->root = '/tmp/one';
$fill('Server');
$at = "/api/client/servers/$one->uuid/extensions/hytale";
$ids = ['11111111-2222-3333-4444-555555555555', 'aaaaaaaa-bbbb-cccc-dddd-eeeeeeeeeeee'];
$ask($anna, 'POST', "$at/players", ['list' => 'banned', 'act' => 'add', 'id' => $ids[1], 'why' => 'too loud']);
$work();
$ask($anna, 'POST', "$at/players", ['list' => 'admin', 'act' => 'add', 'id' => $ids[0]]);
$work();
$ask($anna, 'POST', "$at/worlds/copy");
$work();
[$node->state, $node->up] = ['running', 30];
$keep('Server/logs/'.gmdate('Y-m-d_H-i-s', time() + $later - 29).'_server.log', '');
$name = basename(glob("$node->root/Server/logs/*")[0]);
foreach ([['HytaleServer', 'Starting HytaleServer'], ['Universe|P', "Adding player 'Bob ($ids[0])"]] as [$by, $line]) {
    $logs($by, $line);
}
$keep("Server/logs/$name", implode("\n", $node->log)."\n");
$all = [];
foreach (['here', 'overview', 'now', 'settings', 'players', 'worlds', 'mods', 'version', 'plan'] as $what) {
    [$code, $said] = $ask($anna, 'GET', "$at/$what");
    $code === 200 || exit("$what: $code");
    $all[$what] = $said;
}
echo str_replace($one->uuid, 'server-uuid', json_encode($all, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR)), "\n";
