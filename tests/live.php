<?php

// On a real panel with a real node and the pretended game (Dockerfile here): what only a real node, a real queue and a real database can show. Called by run.sh.
declare(strict_types=1);

use Hytale\Job;
use Hytale\Place;
use Hytale\Plan;
use Hytale\Seen;
use Illuminate\Contracts\Console\Kernel as Console;
use Illuminate\Contracts\Http\Kernel;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Pterodactyl\Contracts\Servers\SendsServerPower;
use Pterodactyl\Facades\Daemon;
use Pterodactyl\Models\Server;

require '/app/vendor/autoload.php';
(require '/app/bootstrap/app.php')->make(Console::class)->bootstrap();
// The questions here come from no page, so they carry no token of a form. Only in this process.
foreach (['ValidateCsrfToken', 'PreventRequestForgery'] as $guard) {
    app()->bind("Illuminate\\Foundation\\Http\\Middleware\\$guard", fn () => new class
    {
        public function handle(mixed $request, Closure $next): mixed
        {
            return $next($request);
        }
    });
}
$one = Server::query()->where('uuidShort', $argv[1] ?? '')->firstOrFail();
Place::fits($one) || exit("live: this server does not run Hytale\n");
ltrim($one->image, '~') === 'byteprint-hytale-test:1' || exit("live: only for a server with the pretended game, everything on it is changed\n");
$asked = $wrong = 0;
$is = function (string $what, mixed $want, mixed $got) use (&$asked, &$wrong): void {
    $asked++;
    $want === $got || ++$wrong && print("WRONG $what: want ".json_encode($want).', got '.mb_substr((string) json_encode($got), 0, 500)."\n");
};
$state = fn (): string => (string) (Daemon::server($one)->details()['state'] ?? '');
$until = function (callable $good, int $seconds): bool {
    for ($end = time() + $seconds; time() < $end; sleep(2)) {
        if ($good()) {
            return true;
        }
    }

    return false;
};
$power = function (string $signal, string $want) use ($one, $state, $until): bool {
    $state() === $want || app(SendsServerPower::class)->send($one, $signal);

    return $until(fn (): bool => $state() === $want, 90);
};
/** One question through the whole panel, as the owner of the server. */
$ask = function (string $method, string $path, array $data = []) use ($one): array {
    Auth::forgetGuards();
    app()->forgetScopedInstances();
    Auth::guard('web')->setUser($one->user->fresh());
    $url = rtrim((string) config('app.url'), '/');
    $answer = app(Kernel::class)->handle(Request::create("/api/client/servers/$one->uuid/extensions/hytale$path", $method, $method === 'GET' ? $data : [], [], [], ['HTTP_ACCEPT' => 'application/json', 'CONTENT_TYPE' => 'application/json', 'HTTP_REFERER' => "$url/", 'HTTP_HOST' => (string) parse_url($url, PHP_URL_HOST)], $method === 'GET' ? null : json_encode((object) $data)));

    return [$answer->getStatusCode(), json_decode((string) $answer->getContent(), true)];
};
/** The queue of the panel does it. How it ended. */
$ended = function (int $seconds = 180) use ($one, $until): string {
    $last = fn (): ?Job => Job::query()->where('server_id', $one->id)->latest('id')->first();
    $until(fn (): bool => $last()?->status !== 'running', $seconds);

    return $last()?->status.($last()?->note === null ? '' : ' '.$last()->note);
};
$text = fn (string $path): string => (string) rescue(fn (): string => Daemon::server($one)->files()->getContent("/$path"), '', false);
try {
    $power('stop', 'offline');
    // Begins with an empty server, so that every run finds the same.
    $files = new Hytale\ServerFiles($one);
    $files->remove(...array_map(strval(...), array_keys($files->in(''))));
    Seen::query()->where('server_id', $one->id)->delete();
    $is('it starts', true, $power('start', 'running'));
    sleep(6);
    [$code, $seen] = $ask('GET', '/overview');
    $is('the card, out of the real log', [200, 'running', 2, ['Bob', 'Eve'], 'default'], [$code, $seen['state'] ?? null, $seen['players']['count'] ?? null, $seen['players']['names'] ?? null, $seen['world']['name'] ?? null]);
    $is('a code through the real console', [200, true], [$ask('POST', '/signin', ['act' => 'begin'])[0], $until(function () use ($ask): bool {
        return ($ask('GET', '/overview')[1]['signin']['code']['word'] ?? null) === 'ABCD2345';
    }, 40)]);
    $bob = '11111111-2222-3333-4444-555555555555';
    $is('a ban while it runs', [200, 'done'], [($said = $ask('POST', '/players', ['list' => 'banned', 'act' => 'add', 'id' => $bob, 'why' => 'live test']))[0], $said[1]['how'] ?? null]);
    $is('and lifted', 'done', $ask('POST', '/players', ['list' => 'banned', 'act' => 'drop', 'id' => $bob])[1]['how'] ?? null);
    $form = $ask('GET', '/settings')[1];
    $is('settings with a restart', [200, 'done', 'Live'], [$ask('POST', '/settings', ['mark' => $form['mark'], 'values' => ['name' => 'Live'], 'restart' => true])[0], $ended(), json_decode($text(Place::of($one)->at('config.json')), true)['ServerName'] ?? null]);
    $is('it runs again', true, $until(fn (): bool => $state() === 'running', 60));
    $is('a copy of everything, packed by the node', [200, 'done'], [$ask('POST', '/worlds/copy', ['restart' => true])[0], $ended()]);
    $copy = $ask('GET', '/worlds')[1]['copies'][0];
    // A stop said while it still starts is lost.
    $until(fn (): bool => $state() === 'running', 60);
    sleep(3);
    $is('it stops', true, $power('stop', 'offline'));
    $name = 'Live '.time();
    $is('a new world', [200, 'done'], [$ask('POST', '/worlds/fresh', ['name' => $name, 'seed' => '7'])[0], $ended()]);
    $is('and everything back, unpacked by the node', [200, 'done', false], [$ask('POST', '/worlds/bring', ['from' => 'copy', 'id' => $copy['id'], 'replace' => true])[0], $ended(), in_array($name, array_column($ask('GET', '/worlds')[1]['worlds'], 'name'), true)]);
    $link = $ask('GET', '/worlds/link', ['from' => 'copy', 'id' => $copy['id']]);
    $is('a link to download it', [200, true], [$link[0], str_starts_with((string) ($link[1]['url'] ?? ''), 'http')]);
    if (($found = $ask('GET', '/store', ['order' => 'popular']))[0] === 200 && ($mod = $found[1]['results'][0] ?? null) !== null) {
        $is('a real mod, fetched by the node from Modtale', [200, 'done'], [$ask('POST', '/mods/install', ['project' => $mod['id']])[0], $ended(400)]);
        $mods = $ask('GET', '/mods')[1]['mods'];
        $is('what it says of itself was read', true, $mods !== [] && array_all($mods, fn (array $one): bool => $one['key'] !== null));
        foreach ($mods as $one_mod) {
            $ask('POST', '/mods/drop', ['id' => $one_mod['id']]);
            $ended();
        }
    } else {
        $is('Modtale answers', 200, $found[0]);
    }
    $power('start', 'running');
    sleep(6);
    $day = now('UTC')->addMinutes(2);
    $is('planned', 200, $ask('PUT', '/plan/restart', ['on' => true, 'times' => [$day->format('H:i')], 'days' => [1, 2, 3, 4, 5, 6, 7], 'zone' => 'UTC', 'wait' => 0, 'copy' => true, 'careful' => true, 'warn' => 1, 'text' => 'Restart in {minutes}'])[0]);
    $before = (int) Job::query()->where('server_id', $one->id)->max('id');
    $is('the scheduler begins it', true, $until(fn (): bool => Job::query()->where('server_id', $one->id)->where('kind', 'planned')->where('id', '>', $before)->exists(), 240));
    $is('and it ends', 'done', $ended(400));
    $is('people were told', true, str_contains($text(Place::of($one)->at('told.txt')), '/say Restart in 1'));
} finally {
    Plan::query()->whereKey($one->id)->delete();
    Seen::query()->where('server_id', $one->id)->delete();
    Auth::forgetGuards();
}
echo "live: $asked asked, $wrong wrong\n";
exit($wrong ? 1 : 0);
