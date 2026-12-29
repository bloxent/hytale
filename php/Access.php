<?php

declare(strict_types=1);

namespace Hytale;

use stdClass;

/**
 * Who may join, who is banned and who has which rights. While the server is off its files are changed; while it runs it keeps all this in its memory
 * and would write over the files, so then its own commands do it.
 */
final class Access
{
    public const string ID = '/^[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}$/D';

    /** Starts with no dash: the console would read that as an option. */
    public const string NAME = '/^[A-Za-z0-9_][A-Za-z0-9_-]{0,31}$/D';

    public const string GROUP = '/^[A-Za-z0-9][A-Za-z0-9_:-]{0,63}$/D';

    private const string JOIN = 'hytale.server.join';

    public const string ADMIN = 'hytale:Admin';

    /** The groups the game brings, from the least to the most. Each has what the one before has. */
    public const array GROUPS = ['hytale:Adventurer', 'hytale:Builder', 'hytale:WorldEditor', 'hytale:ServerEditor', self::ADMIN];

    /** What older versions called them. */
    private const array OLD = ['op' => self::ADMIN, 'adventure' => 'hytale:Adventurer', 'adventurer' => 'hytale:Adventurer', 'default' => 'hytale:Adventurer', 'creative' => 'hytale:WorldEditor'];

    private const string CONSOLE = '00000000-0000-0000-0000-000000000000';

    private const int MOST = 5000;

    private readonly Doc $rights;

    private readonly Doc $bans;

    private readonly Doc $config;

    public function __construct(private readonly Place $place)
    {
        $this->config = Doc::open($place->files, $place->at('config.json'));
        $said = $this->config->get(['BanStorage', 'Path']);
        $this->rights = Doc::open($place->files, $place->at('permissions.json'));
        $this->bans = Doc::open($place->files, is_string($said) && $said !== '' ? $place->inside($said) ?? throw new Refused('outside') : $place->at('bans.json'));
    }

    public function mark(): string
    {
        return md5($this->rights->mark.$this->bans->mark.($this->gate() ? '1' : '0'));
    }

    /** Before version 0.7 the list had a file of its own; the game takes it over at its next start and puts it aside. */
    public function old(): bool
    {
        return $this->place->files->has($this->place->at('whitelist.json'));
    }

    /** Only people on the list may join. */
    public function gate(): bool
    {
        return $this->config->get(['RequireJoinPermission']) === true;
    }

    private static function group(string $name): string
    {
        return self::OLD[strtolower($name)] ?? (array_find(self::GROUPS, fn (string $one): bool => strcasecmp($one, $name) === 0) ?? $name);
    }

    /** @return list<string> */
    private static function words(mixed $from): array
    {
        return array_values(array_filter(is_array($from) ? $from : [], is_string(...)));
    }

    /** @return array<string, array{groups: list<string>, joins: bool}> */
    public function people(): array
    {
        $all = [];
        foreach ((array) ($this->rights->get(['users']) ?? []) as $id => $one) {
            $id = strtolower((string) $id);
            if (preg_match(self::ID, $id) !== 1 || ! $one instanceof stdClass) {
                continue;
            }
            throw_if(count($all) >= self::MOST, new Refused('crowded'));
            $all[$id] = ['groups' => array_values(array_unique(array_map(self::group(...), self::words($one->groups ?? null)))), 'joins' => in_array(self::JOIN, self::words($one->permissions ?? null), true)];
        }

        return $all;
    }

    /** The groups of the game, and those somebody made. @return list<string> */
    public function groups(): array
    {
        $own = array_filter(array_map(strval(...), array_keys((array) ($this->rights->get(['groups']) ?? []))), fn (string $name): bool => preg_match(self::GROUP, $name) === 1 && $name !== 'hytale:None' && ! in_array(self::group($name), self::GROUPS, true));

        return [...self::GROUPS, ...array_values(array_slice($own, 0, 100))];
    }

    /** @return list<array{id: string, why: ?string, at: ?string, until: ?string}> those that count now */
    public function banned(): array
    {
        $all = [];
        foreach ($this->bans->root() instanceof stdClass ? (array) ($this->bans->get(['Bans']) ?? []) : $this->bans->root() as $one) {
            $id = strtolower((string) (is_string($one->Target ?? $one->target ?? null) ? $one->Target ?? $one->target : ''));
            $until = self::time($one->ExpiresOn ?? $one->expiresOn ?? null);
            if (preg_match(self::ID, $id) !== 1 || ($until !== null && strtotime($until) < time())) {
                continue;
            }
            throw_if(count($all) >= self::MOST, new Refused('crowded'));
            $why = $one->Reason ?? $one->reason ?? null;
            $all[$id] = ['id' => $id, 'why' => is_string($why) && $why !== '' && $why !== 'No reason.' ? Store::plain($why, 300) : null, 'at' => self::time($one->Timestamp ?? $one->timestamp ?? null), 'until' => $until];
        }

        return array_values($all);
    }

    /** Milliseconds before version 0.7, a written time since then. */
    private static function time(mixed $from): ?string
    {
        $time = is_int($from) || is_float($from) ? (int) ($from / 1000) : (is_string($from) ? strtotime($from) : false);

        return $time === false || $time <= 0 ? null : gmdate('Y-m-d\TH:i:s\Z', $time);
    }

    /** Whether it is like that already. */
    public function is(string $act, string $list, string $id, string $group): bool
    {
        $there = match ($list) {
            'gate' => $this->gate(),
            'allowed' => $this->people()[$id]['joins'] ?? false,
            'banned' => in_array($id, array_column($this->banned(), 'id'), true),
            default => in_array($list === 'admin' ? self::ADMIN : self::group($group), $this->people()[$id]['groups'] ?? [], true),
        };

        return $there === ($act === 'add');
    }

    /** The change in the files. Only while the server is off. */
    public function change(string $act, string $list, string $id, string $group, string $why): void
    {
        $add = $act === 'add';
        if ($list === 'gate') {
            $this->config->set(['RequireJoinPermission'], $add);
            $this->config->save(Doc::copies($this->config->path));

            return;
        }
        throw_unless(preg_match(self::ID, $id) === 1, new Refused('no_id', 422));
        if ($list === 'banned') {
            $this->ban($add, $id, $why);
            $this->bans->save(Doc::copies($this->bans->path));

            return;
        }
        [$key, $word] = $list === 'allowed' ? ['permissions', self::JOIN] : ['groups', $list === 'admin' ? self::ADMIN : self::group($group)];
        // The file may spell the ID in capitals.
        $as = array_find(array_map(strval(...), array_keys((array) ($this->rights->get(['users']) ?? []))), fn (string $one): bool => strtolower($one) === $id) ?? $id;
        $had = self::words($this->rights->get(['users', $as, $key]));
        $same = fn (string $one): bool => $key === 'groups' ? self::group($one) === $word : $one === $word;
        $now = array_values(array_filter($had, fn (string $one): bool => ! $same($one)));
        $this->rights->set(['users', $as, $key], $add ? [...$now, $word] : $now);
        $this->rights->save(Doc::copies($this->rights->path));
    }

    private function ban(bool $add, string $id, string $why): void
    {
        $root = $this->bans->root();
        // A list by itself is the way of before 0.7. An empty place gets the new one, unless an older game lies here.
        $old = is_array($root) || (! $this->bans->there && ($now = Installed::of($this->place)['version']) !== null && (Semver::compare($now, '0.7.0') ?? -1) < 0);
        $key = $old ? 'target' : 'Target';
        $all = $old ? (is_array($root) ? $root : []) : (is_array($found = $this->bans->get(['Bans'])) ? $found : []);
        $all = array_values(array_filter($all, fn (mixed $one): bool => ! $one instanceof stdClass || strtolower((string) (is_string($one->{$key} ?? null) ? $one->{$key} : '')) !== $id));
        if ($add) {
            $why = $why === '' ? 'No reason.' : $why;
            $all[] = (object) ($old ? ['type' => 'infinite', 'target' => $id, 'by' => self::CONSOLE, 'timestamp' => time() * 1000, 'reason' => $why]
                : ['Target' => $id, 'By' => self::CONSOLE, 'Timestamp' => gmdate('Y-m-d\TH:i:s\Z'), 'Reason' => $why]);
        }
        if ($old) {
            $this->bans->replace($all);
        } else {
            $this->bans->get(['Version']) === null && $this->bans->set(['Version'], 1);
            $this->bans->set(['Bans'], $all);
        }
    }

    /** The same as a line for the console. $who is an ID, or the name of somebody whose ID nobody knows yet. */
    public static function line(string $act, string $list, string $who, string $group, string $why): string
    {
        $add = $act === 'add';
        if ($list === 'gate') {
            return '/whitelist '.($add ? 'enable' : 'disable');
        }
        $id = preg_match(self::ID, $who) === 1;
        throw_unless($id || preg_match(self::NAME, $who) === 1, new Refused('no_id', 422));
        // The rights know only IDs. Lists that take names ask the game who that is.
        throw_if(! $id && in_array($list, ['admin', 'group'], true), new Refused('no_id', 422));

        return match (true) {
            $list === 'banned' => $add ? rtrim("/ban $who ".Say::line($why)) : "/unban $who",
            $list === 'allowed' => $id ? '/perm user '.($add ? 'add' : 'remove')." $who ".self::JOIN : '/whitelist '.($add ? 'add' : 'remove')." $who",
            default => '/perm user group '.($add ? 'add' : 'remove')." $who ".($list === 'admin' ? self::ADMIN : (preg_match(self::GROUP, $group) === 1 ? self::group($group) : throw new Refused('value', 422))),
        };
    }
}
