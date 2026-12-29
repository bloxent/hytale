<?php

// A server that has been played on, for panel.php and dump.php.
declare(strict_types=1);

$manifest = fn (string $name, string $version, ?string $range = null, array $needs = []): string => json_encode(array_filter(['Group' => 'Oak', 'Name' => $name, 'Version' => $version, 'ServerVersion' => $range, 'Dependencies' => $needs ?: null, 'Authors' => [['Name' => 'Mia']]]));
$jar = fn (string $version): string => $zip(['META-INF/MANIFEST.MF' => "Manifest-Version: 1.0\r\nImplementation-Version: $version\r\n"]);

/** A server that has been played on. */
$fill = function (string $base = '') use ($node, $keep, $jar, $manifest, $zip, &$later): void {
    exec('rm -rf '.escapeshellarg($node->root).'; mkdir -p '.escapeshellarg($node->root));
    [$node->state, $node->log, $node->signals, $node->said] = ['offline', [], [], []];
    $b = $base === '' ? '' : "$base/";
    $keep($base === '' ? 'Server/HytaleServer.jar' : "{$b}HytaleServer.jar", $jar('0.8.0'));
    $keep("{$b}config.json", ['Version' => 3, 'ServerName' => 'Oak', 'MOTD' => 'Hi', 'Password' => 'geheim-4711', 'MaxPlayers' => 20, 'Defaults' => ['World' => 'default', 'GameMode' => 'Adventure'], 'Mods' => (object) []]);
    $keep("{$b}permissions.json", ['users' => (object) [], 'groups' => (object) []]);
    $keep("{$b}auth.enc", 'sealed-4711');
    foreach (['default', 'Caves'] as $n => $name) {
        $keep("{$b}universe/worlds/$name/config.json", ['UUID' => ['$binary' => "id-$n", '$type' => '04'], 'Seed' => 100 + $n, 'IsPvpEnabled' => $n === 1, 'IsTicking' => true]);
        $keep("{$b}universe/worlds/$name/chunks/0.0.region.bin", str_repeat("$name", 1000));
    }
    $keep("{$b}universe/players/a.json", '{"p":1}');
    $keep("{$b}mods/Lamps-1.0.jar", $zip(['manifest.json' => $manifest('Lamps', '1.0.0', '>=0.7.0 <0.8.2')]));
    $keep("{$b}mods/Oak_Lamps/config.json", '{"Bright": 3}');
};
$web['https://maven.hytale.com/release/'] = '<metadata><versioning><versions><version>0.7.5</version><version>0.8.0</version><version>0.8.3</version></versions><lastUpdated>20261217183000</lastUpdated></versioning></metadata>';
