<?php

declare(strict_types=1);

namespace Hytale;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Validator;
use Pterodactyl\Contracts\Servers\UpdatesServerVariable;
use Pterodactyl\Models\EggVariable;
use Pterodactyl\Models\Server;
use Pterodactyl\Models\User;
use Pterodactyl\Services\Extensions\ExtensionSettings;

/**
 * Whether a server runs Hytale, and where on it things lie. Paths are seen from the root of the server, without a slash in front.
 * Some eggs start the game in the root, others in the folder "Server"; the game keeps everything beside the place it was started in.
 */
final class Place
{
    private ?string $base = null;

    /** @var array<string, string> */
    private array $values = [];

    /** @var array<string, EggVariable> */
    private array $variables = [];

    private function __construct(public readonly Server $server, public readonly ServerFiles $files)
    {
        $this->values = ['SERVER_PORT' => (string) $server->allocation?->port, 'SERVER_IP' => (string) $server->allocation?->ip];
        foreach ($server->resolvedVariables() as $variable) {
            $this->values[$variable->env_variable] = (string) ($variable->server_value ?? $variable->default_value);
            $this->variables[$variable->env_variable] = $variable;
        }
    }

    public static function fits(Server $server): bool
    {
        $chosen = array_filter(array_map(fn (mixed $name): string => mb_strtolower(trim((string) $name)), (array) (new ExtensionSettings('hytale')->get('eggs') ?? [])));
        if ($chosen !== []) {
            return in_array(mb_strtolower($server->egg->name), $chosen, true);
        }

        return preg_match('/HytaleServer/i', $server->startup) === 1 || preg_match('/\bhytale\b/i', $server->egg->name) === 1
            // The menu asks this for every server, so an egg is only looked at now and then.
            || Cache::remember('hytale:egg:'.$server->egg_id, 600, fn (): bool => $server->egg->variables()->where('env_variable', 'like', 'HYTALE\_%')->exists());
    }

    public static function of(Server $server, ?ServerFiles $files = null): self
    {
        throw_unless(self::fits($server), new Refused('game', 404));

        return new self($server, $files ?? new ServerFiles($server));
    }

    /** Where the game was started. */
    public function base(): string
    {
        if ($this->base !== null) {
            return $this->base;
        }
        $age = function (string $folder): string {
            $in = $this->files->in($folder);

            return max('', ...array_map(fn (string $name): string => $in[$name]['changed'] ?? '', ['config.json', 'universe', 'permissions.json']));
        };
        [$root, $below] = [$age(''), $age('Server')];
        if ($root === '' && $below === '') {
            // Never started: the egg of Pelican goes into the folder, the one of Pterodactyl stays in the root.
            return $this->base = $this->said('AUTO_UPDATE') !== null && $this->said('HYTALE_PATCHLINE') === null ? 'Server' : '';
        }

        return $this->base = strcmp($below, $root) > 0 ? 'Server' : '';
    }

    public function at(string $path): string
    {
        return ltrim($this->base()."/$path", '/');
    }

    /** A folder as the game names it, seen from the root of the server. Null: outside of the server. */
    public function inside(string $path): ?string
    {
        $path = rtrim(trim(str_replace('\\', '/', $path)), '/');
        $path = preg_match('~^(?:/home/container|/mnt/server)(?:/(.+))?$~D', $path, $part) === 1 ? ($part[1] ?? '') : ($path === '' || $path[0] === '/' ? '/' : $this->at((string) preg_replace('~^(?:\./)+~', '', $path)));
        $parts = [];
        foreach (explode('/', $path) as $one) {
            if ($one === '..') {
                if ($parts === []) {
                    return null;
                }
                array_pop($parts);
            } elseif ($one !== '.' && $one !== '') {
                $parts[] = $one;
            }
        }
        $clean = implode('/', $parts);

        return $clean === '' || $path[0] === '/' || preg_match('~[\x00-\x1f]|^[A-Za-z]:~', $clean) === 1 || str_starts_with($clean, ServerFiles::OURS) ? null : $clean;
    }

    /** An option the start command itself gives to the game, "--universe x". Null: it does not. */
    public function option(string $name): ?string
    {
        if (preg_match('/(?:^|\s)--'.preg_quote($name, '/').'(?:[=\s]+(?:"([^"]*)"|\'([^\']*)\'|((?!--)[^\s"\']+)))?(?=\s|$)/', (string) $this->server->startup, $part, PREG_UNMATCHED_AS_NULL) !== 1) {
            return null;
        }

        return (string) preg_replace_callback('/\{\{\s*(\w+)\s*\}\}|\$\{?(\w+)\}?/', fn (array $one): string => $this->values[($one[1] ?? '') ?: $one[2]] ?? '', $part[1] ?? $part[2] ?? $part[3] ?? '');
    }

    public function universe(): string
    {
        $said = $this->option('universe');

        return $said === null || $said === '' ? $this->at('universe') : $this->inside($said) ?? throw new Refused('outside');
    }

    public function worlds(): string
    {
        return $this->universe().'/worlds';
    }

    public function mods(): string
    {
        return $this->at('mods');
    }

    public function said(string $name): ?string
    {
        return $this->values[$name] ?? null;
    }

    /** A switch of the egg. Null: it has none of this name. */
    public function flag(string $name): ?bool
    {
        $said = $this->said($name);

        return $said === null ? null : in_array(strtolower($said), ['1', 'true', 'yes', 'on'], true);
    }

    /**
     * How a new version of the game comes to this server. "always": the image asks at every start and nothing can hold it back. "on" and "off": the egg
     * has a switch. "held": the egg stays at one version. "none": nobody can tell from here.
     */
    public function way(): string
    {
        if ($this->said('HYTALE_PATCHLINE') !== null) {
            return ($this->said('HYTALE_SERVER_SESSION_TOKEN') ?? '') === '' ? 'always' : 'none';
        }
        $auto = $this->flag('AUTO_UPDATE');
        if ($auto === null) {
            return 'none';
        }

        return ! $auto ? 'off' : (in_array(strtolower(trim($this->said('SERVER_VERSION') ?? '')), ['', 'latest'], true) ? 'on' : 'held');
    }

    /** release or pre-release */
    public function line(): string
    {
        return str_starts_with(strtolower($this->said('HYTALE_PATCHLINE') ?? $this->said('PATCHLINE') ?? ''), 'pre') ? 'pre-release' : 'release';
    }

    /** May this person change this variable of the egg? */
    public function turns(string $name, ?User $user): bool
    {
        $variable = $this->variables[$name] ?? null;

        return $variable !== null && $user !== null && $user->can('startup.update', $this->server) && ($user->root_admin || $variable->user_editable);
    }

    public function takes(string $name, string $value): bool
    {
        return isset($this->variables[$name]) && ! Validator::make(['value' => $value], ['value' => $this->variables[$name]->rules])->fails();
    }

    public function turn(string $name, string $value): void
    {
        throw_unless($this->takes($name, $value), new Refused('variable', 422, ['name' => $name]));
        $this->said($name) === $value || app(UpdatesServerVariable::class)->update($this->server, $this->variables[$name]->id, $value);
    }

    /** Where the game itself puts its backups. Null: it was told no place. */
    public function backups(): ?string
    {
        $said = $this->option('backup-dir') ?: ($this->flag('ENABLE_WORLD_BACKUP') ? $this->said('BACKUP_DIR') : null) ?: null;
        if ($said === null) {
            $doc = rescue(fn (): ?Doc => Doc::read($this->files, $this->at('config.json')), null, false);
            $said = is_string($found = $doc?->get(['Backup', 'Directory'])) && $found !== '' ? $found : null;
        }

        return $said === null ? null : $this->inside($said);
    }
}
