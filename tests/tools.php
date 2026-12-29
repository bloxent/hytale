<?php

// What every part of the tests needs: people, eggs, servers, a clock that can be turned, and a node that keeps real files in a folder of this container.
// Behind the node stands a game that only pretends: it answers the commands we send as the manual and the files of version 0.8 say.
declare(strict_types=1);

namespace Hytale {
    /** The clock of the extension. Waiting takes minutes; here they pass at once. */
    function time(): int
    {
        return \time() + ($GLOBALS['later'] ?? 0);
    }

    function usleep(int $micro): void {}

    /** No name is looked up here: every host lies at a public address. */
    function dns_get_record(string $host, int $kind): array
    {
        return $kind === DNS_A ? [['ip' => $GLOBALS['private'] ?? false ? '10.0.0.7' : '93.184.216.34']] : [];
    }
}

namespace {
    use Hytale\Job;
    use Hytale\Refused;
    use Hytale\Steps;
    use Hytale\Work;
    use Illuminate\Contracts\Http\Kernel;
    use Illuminate\Http\Request;
    use Illuminate\Support\Facades\Auth;
    use Illuminate\Support\Facades\Bus;
    use Illuminate\Support\Facades\Cache;
    use Illuminate\Support\Facades\DB;
    use Illuminate\Support\Facades\Http;
    use Illuminate\Support\Facades\Mail;
    use Illuminate\Support\Facades\Notification;
    use Illuminate\Support\Str;
    use Pterodactyl\Models\Server;
    use Pterodactyl\Models\User;

    require __DIR__.'/base.php';
    Notification::fake();
    Mail::fake();
    Bus::fake([Work::class]);

    $later = 0;
    /** One node with one server at a time on it: "root" is its folder. */
    $node = (object) ['state' => 'offline', 'up' => 0, 'log' => [], 'root' => '/tmp/node', 'dead' => false, 'signals' => [], 'said' => [], 'fails' => [], 'pulls' => [], 'full' => false, 'stubborn' => false, 'asked' => [], 'shop' => []];
    $web = [];
    /** The line of the game's log. */
    $logs = function (string $by, string $line) use ($node): void {
        $node->log[] = '['.gmdate('Y/m/d H:i:s').'   INFO] '.sprintf('%20s', "[$by]")." $line";
        $file = glob("$node->root/logs/*_server.log");
        $file && file_put_contents(end($file), end($node->log)."\n", FILE_APPEND);
        $node->log = array_slice($node->log, -100);
    };
    $json = fn (string $path): mixed => json_decode((string) @file_get_contents("$node->root/$path"), true);
    $keep = function (string $path, mixed $what) use ($node): void {
        @mkdir(dirname("$node->root/$path"), 0777, true);
        file_put_contents("$node->root/$path", is_string($what) ? $what : json_encode($what, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES));
    };
    /** The commands of the game. */
    $game = function (string $line) use ($node, $logs, $json, $keep): void {
        $node->said[] = $line;
        $config = $json('config.json') ?? [];
        $rights = $json('permissions.json') ?? ['users' => [], 'groups' => []];
        $words = explode(' ', ltrim($line, '/'));
        switch (implode(' ', array_slice($words, 0, 2))) {
            case 'whitelist enable': case 'whitelist disable':
                $config['RequireJoinPermission'] = $words[1] === 'enable';
                $keep('config.json', $config);
                break;
            case 'perm user':
                [$key, $act, $id, $word] = $words[2] === 'group' ? ['groups', $words[3], $words[4], $words[5]] : ['permissions', $words[2], $words[3], $words[4]];
                $had = $rights['users'][$id][$key] ?? [];
                $rights['users'][$id][$key] = $act === 'add' ? array_values(array_unique([...$had, $word])) : array_values(array_diff($had, [$word]));
                $keep('permissions.json', $rights);
                break;
            case 'auth login':
                $logs('AbstractCommand', 'Or visit: https://oauth.accounts.hytale.com/oauth2/device/verify?user_code=ABCD2345');
                break;
        }
        if ($words[0] === 'ban') {
            $bans = $json('bans.json') ?? ['Version' => 1, 'Bans' => []];
            $bans['Bans'][] = ['Target' => $words[1], 'By' => '00000000-0000-0000-0000-000000000000', 'Timestamp' => gmdate('Y-m-d\TH:i:s\Z'), 'Reason' => implode(' ', array_slice($words, 2)) ?: 'No reason.'];
            $keep('bans.json', $bans);
        }
    };
    $under = function (string $path) use ($node): string {
        $parts = [];
        foreach (explode('/', $path) as $one) {
            $one === '..' ? array_pop($parts) : ($one === '' || $one === '.' || $parts[] = $one);
        }

        return rtrim("$node->root/".implode('/', $parts), '/');
    };
    Http::fake(function ($request) use ($node, &$web, $game, $under, $logs) {
        $url = $request->url();
        $host = parse_url($url, PHP_URL_HOST);
        if ($host !== 'node.test') {
            $node->asked[] = $request->method().' '.$url;
            foreach ($web as $begin => $answer) {
                if (str_starts_with($url, $begin)) {
                    return $answer instanceof Closure ? $answer($request) : Http::response($answer);
                }
            }

            return Http::response('', 404);
        }
        $path = parse_url($url, PHP_URL_PATH);
        parse_str((string) parse_url($url, PHP_URL_QUERY), $query);
        $does = preg_replace('~^/api/servers/[0-9a-f-]{36}/?~', '', $path);
        if ($node->dead || (($node->fails[$does] ?? 0) > 0 && $node->fails[$does]-- > 0)) {
            return Http::response('', 502);
        }
        if ($node->full && in_array($does, ['files/write', 'files/compress', 'files/decompress'], true)) {
            return Http::response(['error' => 'not enough disk space available'], 409);
        }
        $data = $does === 'files/write' ? [] : $request->data();
        $at = $under($data['root'] ?? $query['directory'] ?? $query['file'] ?? '');
        switch ($does) {
            case '':
                return Http::response(['state' => $node->state, 'is_suspended' => false, 'utilization' => ['memory_bytes' => 1_048_576 * 900, 'cpu_absolute' => 0.5, 'disk_bytes' => 1, 'uptime' => $node->state === 'offline' ? 0 : $node->up * 1000, 'network' => ['rx_bytes' => 1, 'tx_bytes' => 1]]]);
            case 'power':
                $node->signals[] = $data['action'];
                if ($data['action'] === 'stop') {
                    $node->state = $node->stubborn ? 'stopping' : 'offline';
                } elseif ($data['action'] === 'start') {
                    [$node->state, $node->up, $node->log] = ['running', 3, []];
                }

                return Http::response('', 202);
            case 'commands':
                if ($node->state === 'offline') {
                    return Http::response(['error' => 'Cannot send commands to a stopped server instance.'], 502);
                }
                array_map($game, (array) $data['commands']);

                return Http::response('', 204);
            case 'logs':
                return Http::response(['data' => $node->log]);
            case 'files/list-directory':
                if (! is_dir($at)) {
                    return Http::response(['error' => 'not found'], 404);
                }
                clearstatcache();

                return Http::response(array_map(fn (string $name): array => ['name' => $name, 'created' => '2026-01-01T00:00:00Z', 'modified' => gmdate('Y-m-d\TH:i:s\Z', filemtime("$at/$name") ?: 0), 'mode' => '-rw-r--r--', 'mode_bits' => '644',
                    'size' => is_dir("$at/$name") ? 4096 : (int) @filesize("$at/$name"), 'directory' => is_dir("$at/$name"), 'file' => is_file("$at/$name"), 'symlink' => is_link("$at/$name"), 'mime' => 'x/y'], array_values(array_diff(scandir($at), ['.', '..']))));
            case 'files/contents':
                // The game is just writing it: half of it, as often as was said.
                if (is_file($at) && ($node->torn ?? 0) > 0 && str_ends_with($at, '/config.json')) {
                    $node->torn--;

                    return Http::response(substr((string) file_get_contents($at), 0, 20), 200, ['Content-Length' => '20']);
                }

                return is_file($at) ? Http::response((string) file_get_contents($at), 200, ['Content-Length' => (string) filesize($at)]) : Http::response(['error' => 'not found'], 404);
            case 'files/write':
                @mkdir(dirname($at), 0777, true);
                file_put_contents($at, $request->body());

                return Http::response('', 204);
            case 'files/create-directory':
                @mkdir($under($data['path'].'/'.$data['name']), 0777, true);

                return Http::response('', 204);
            case 'files/rename':
                foreach ($data['files'] as ['from' => $from, 'to' => $to]) {
                    [$from, $to] = [$under("{$data['root']}/$from"), $under("{$data['root']}/$to")];
                    if (! file_exists($from)) {
                        return Http::response(['error' => 'not found'], 404);
                    }
                    if (file_exists($to)) {
                        return Http::response(['error' => 'Cannot move or rename file, destination already exists.'], 422);
                    }
                    @mkdir(dirname($to), 0777, true);
                    rename($from, $to);
                }

                return Http::response('', 204);
            case 'files/delete':
                foreach ($data['files'] as $one) {
                    $gone = $under("{$data['root']}/$one");
                    str_starts_with($gone, "$node->root/") && exec('rm -rf '.escapeshellarg($gone));
                }

                return Http::response('', 204);
            case 'files/compress':
                $name = 'archive-'.gmdate('Y-m-d').'T'.count($node->signals).random_int(1000, 9999).'Z.tar.gz';
                exec('tar -C '.escapeshellarg($at).' -czf '.escapeshellarg("$at/$name").' '.implode(' ', array_map(escapeshellarg(...), $data['files'])).' 2>&1', $out, $code);

                return $code === 0 ? Http::response(['name' => $name, 'size' => filesize("$at/$name"), 'file' => true]) : Http::response(['error' => implode("\n", $out)], 500);
            case 'files/decompress':
                $file = $under("{$data['root']}/{$data['file']}");
                exec(str_ends_with($file, '.zip') ? 'unzip -oq '.escapeshellarg($file).' -d '.escapeshellarg($at).' 2>&1' : 'tar -C '.escapeshellarg($at).' -xzf '.escapeshellarg($file).' 2>&1', $out, $code);

                return $code === 0 ? Http::response('', 204) : Http::response(['error' => 'unknown archive format'], 400);
            case 'files/pull':
                if ($request->method() === 'GET') {
                    return Http::response(['downloads' => []]);
                }
                $node->pulls[] = $data['url'];
                $body = $node->shop[basename($data['url'])] ?? null;
                is_string($body) && file_put_contents("$at/{$data['file_name']}", $body);

                return Http::response(['identifier' => (string) Str::uuid()], 202);
        }

        return Http::response('', 404);
    });

    $asked = $wrong = 0;
    set_exception_handler(function (Throwable $trouble) use (&$asked): void {
        $here = collect($trouble->getTrace())->first(fn (array $step): bool => str_contains($step['file'] ?? '', '/tests/'));
        echo "STOPPED after $asked, at line ", $here['line'] ?? '?', ': ', $trouble::class, ' ', mb_substr($trouble->getMessage(), 0, 500), ' ', $trouble->getFile(), ':', $trouble->getLine(), "\n";
        exit(1);
    });
    $is = function (string $what, mixed $want, mixed $got) use (&$asked, &$wrong): void {
        $asked++;
        if ($want !== $got) {
            $wrong++;
            echo "WRONG $what (line ", debug_backtrace()[0]['line'], ")\n  want ", json_encode($want, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), "\n  got  ", mb_substr((string) json_encode($got, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), 0, 900), "\n";
        }
    };
    $word = function (callable $do): ?string {
        try {
            $do();

            return null;
        } catch (Refused $no) {
            return $no->getMessage();
        }
    };
    $person = function (string $name, bool $admin = false, string $language = 'en'): User {
        $user = new User;
        $user->forceFill(['uuid' => (string) Str::uuid(), 'username' => $name, 'email' => "$name@people.test", 'name_first' => $name, 'name_last' => 'x', 'password' => bcrypt('password'), 'language' => $language, 'root_admin' => $admin])->saveQuietly();

        return $user->fresh();
    };
    DB::table('locations')->insert(['id' => 1, 'short' => 'x', 'long' => 'x']);
    DB::table('nodes')->insert(['id' => 1, 'uuid' => (string) Str::uuid(), 'public' => 1, 'name' => 'node', 'location_id' => 1, 'fqdn' => 'node.test', 'scheme' => 'http', 'behind_proxy' => 0, 'maintenance_mode' => 0, 'memory' => 1, 'memory_overallocate' => 0, 'disk' => 1, 'disk_overallocate' => 0, 'upload_size' => 100, 'daemon_token_id' => Str::random(16), 'daemon_token' => encrypt(Str::random(64)), 'daemonListen' => 8080, 'daemonSFTP' => 2022, 'daemonBase' => '/x']);
    DB::table('nests')->insert(['id' => 1, 'uuid' => (string) Str::uuid(), 'author' => 'a@b.test', 'name' => 'n']);
    $egg = function (int $id, string $name, string $startup, array $variables = [], string $stop = '/stop'): void {
        DB::table('eggs')->insert(['id' => $id, 'uuid' => (string) Str::uuid(), 'nest_id' => 1, 'author' => 'a@b.test', 'name' => $name, 'features' => null, 'docker_images' => json_encode(['Java 25' => 'ghcr.io/pterodactyl/games:hytale']), 'startup' => $startup, 'config_files' => '{}', 'config_startup' => '{}', 'config_stop' => $stop, 'script_is_privileged' => 1, 'script_entry' => 'x', 'script_container' => 'x', 'script_install' => 'x', 'force_outgoing_ip' => 0]);
        foreach ($variables as $env => [$default, $edit, $rules]) {
            DB::table('egg_variables')->insert(['egg_id' => $id, 'name' => ucfirst(strtolower($env)), 'description' => '', 'env_variable' => $env, 'default_value' => $default, 'user_viewable' => 1, 'user_editable' => $edit, 'rules' => $rules, 'created_at' => now(), 'updated_at' => now()]);
        }
    };
    // As the two public eggs have it (README, "Sources").
    $egg(1, 'Hytale', 'java -Xms128M -jar Server/HytaleServer.jar --assets Assets.zip --bind 0.0.0.0:{{SERVER_PORT}}', ['HYTALE_PATCHLINE' => ['release', 1, 'required|string'], 'HYTALE_ALLOW_OP' => ['0', 1, 'required|boolean'], 'HYTALE_AUTH_MODE' => ['authenticated', 1, 'required|in:authenticated,offline']]);
    $egg(2, 'Hytale', 'java -jar HytaleServer.jar --assets ../Assets.zip --bind 0.0.0.0:{{SERVER_PORT}}', ['AUTO_UPDATE' => ['1', 1, 'required|boolean'], 'SERVER_VERSION' => ['latest', 1, 'required|string|max:40'], 'PATCHLINE' => ['release', 1, 'required|string'], 'ENABLE_WORLD_BACKUP' => ['1', 1, 'required|boolean'], 'BACKUP_DIR' => ['./backups', 1, 'string'], 'BACKUP_FREQUENCY' => ['30', 1, 'integer']]);
    $egg(3, 'Paper', 'java -jar server.jar', []);
    $server = function (string $name, User $owner, int $egg = 1): Server {
        static $port = 5520;
        $allocation = DB::table('allocations')->insertGetId(['node_id' => 1, 'ip' => '1.1.1.1', 'port' => $port++]);
        $of = DB::table('eggs')->find($egg);
        $new = new Server;
        $new->forceFill(['uuid' => $id = (string) Str::uuid(), 'uuidShort' => substr($id, 0, 8), 'name' => $name, 'description' => '', 'owner_id' => $owner->id, 'node_id' => 1, 'allocation_id' => $allocation, 'egg_id' => $egg, 'memory' => 4096, 'swap' => 0, 'disk' => 10_000, 'io' => 500, 'cpu' => 0, 'startup' => $of->startup, 'image' => 'ghcr.io/pterodactyl/games:hytale', 'allocation_limit' => 5, 'database_limit' => 5, 'backup_limit' => 5, 'skip_scripts' => 0, 'oom_disabled' => 1, 'status' => null, 'installed_at' => now()]);
        Server::withoutEvents(fn () => $new->save());
        DB::table('allocations')->where('id', $allocation)->update(['server_id' => $new->id]);

        return $new->fresh();
    };
    $guest = function (Server $server, User $user, array $rights): void {
        DB::table('subusers')->updateOrInsert(['server_id' => $server->id, 'user_id' => $user->id], ['permissions' => json_encode($rights), 'created_at' => now(), 'updated_at' => now()]);
    };
    /** One question through the whole panel, as a browser asks it. @return array{int, mixed} */
    $ask = function (User $who, string $method, string $path, array $data = []): array {
        Cache::flush();
        app('session')->driver()->flush();
        Auth::forgetGuards();
        app()->forgetScopedInstances();
        Auth::guard('web')->setUser($who->fresh());
        $answer = app(Kernel::class)->handle(Request::create($path, $method, $method === 'GET' ? $data : [], [], [], ['HTTP_ACCEPT' => 'application/json', 'CONTENT_TYPE' => 'application/json', 'HTTP_REFERER' => 'http://panel.test/', 'HTTP_HOST' => 'panel.test'], $method === 'GET' ? null : json_encode((object) $data)));
        Auth::forgetGuards();

        return [$answer->getStatusCode(), json_decode((string) $answer->getContent(), true)];
    };
    /** The queue, until nothing waits any more. The clock moves on by what each step waits for. */
    $done = 0;
    $work = function (?int $steps = null) use (&$done, &$later): ?Job {
        for ($turn = 0; $turn < ($steps ?? 400) && ($next = Bus::dispatched(Work::class)->values()->get($done)) !== null; $turn++) {
            $done++;
            $later += (int) ($next->delay ?? 0);
            Cache::flush();
            $next->handle(app(Steps::class));
        }
        if ($steps === null && $turn >= 400) {
            throw new RuntimeException('The queue does not come to an end.');
        }

        return Job::query()->latest('id')->first();
    };
    /** An archive as a mod or a world comes in one. @param array<string, string> $files */
    $zip = function (array $files): string {
        $at = tempnam('/tmp', 'zip');
        $zip = new ZipArchive;
        $zip->open($at, ZipArchive::OVERWRITE);
        foreach ($files as $name => $text) {
            $zip->addFromString($name, $text);
        }
        $zip->close();

        return (string) file_get_contents($at);
    };
    /** Everything on the server, as path => hash. */
    $all = function (string $below = '') use ($node): array {
        $found = [];
        $at = rtrim("$node->root/$below", '/');
        foreach (is_dir($at) ? new RecursiveIteratorIterator(new RecursiveDirectoryIterator($at, FilesystemIterator::SKIP_DOTS)) : [] as $file) {
            $path = substr($file->getPathname(), strlen($at) + 1);
            str_starts_with($path, '.hytale-bloxent') || $found[$path] = md5_file($file->getPathname());
        }
        ksort($found);

        return $found;
    };
    $end = function () use (&$asked, &$wrong): never {
        echo basename($GLOBALS['argv'][0], '.php').": $asked asked, $wrong wrong\n";
        exit($wrong ? 1 : 0);
    };
}
