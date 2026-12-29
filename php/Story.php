<?php

declare(strict_types=1);

namespace Hytale;

use Illuminate\Support\Facades\Cache;
use Pterodactyl\Models\Server;

/**
 * What the log of the game says: who is on, whether it wants somebody to sign in, when it made its last backup. The node keeps only the last hundred lines,
 * so what they say is remembered here, and what came before the first look is read from the game's own log file. A name and an ID stand in one line there.
 */
final class Story
{
    /** So many people are remembered, the ones seen last. */
    private const int PEOPLE = 500;

    /** Not asked of the node more often, however many look at the page. */
    private const int EVERY = 5;

    /** A code to sign in is good for a quarter of an hour. */
    private const int CODE = 900;

    private const int FILE = 8_000_000;

    /** What belongs to one run of the server and is forgotten with it. "whole": everything since its start was read. */
    private const array RUN = ['on' => [], 'whole' => false, 'ready' => false, 'signin' => null, 'code' => null, 'saved' => null, 'trouble' => null, 'hashes' => [], 'boot' => null];

    /**
     * Reads what is new and gives back everything known. With the server off only the people stay.
     *
     * @param  array{state: string, up: int, memory: int}|null  $now
     * @return array<string, mixed>
     */
    public static function look(Place $place, ?array $now = null): array
    {
        $server = $place->server;
        $console = new Console($server);
        $now ??= $console->now();
        $known = self::known($server);
        if ($now['state'] === 'offline') {
            return ['people' => $known['people'] ?? []] + self::RUN;
        }
        if (! Cache::add('hytale:read:'.$server->id, true, self::EVERY)) {
            return $known;
        }

        return Refused::locked('hytale:story:'.$server->id, 30, 5, function () use ($place, $server, $console, $now): array {
            $known = self::known($server);
            $boot = time() - $now['up'];
            // Another start than the one this was read from: nobody is on yet.
            if ($known['boot'] !== null && $now['up'] > 0 && abs($known['boot'] - $boot) > 45) {
                $known = array_diff_key($known, self::RUN) + self::RUN;
            }
            $lines = $console->lines();
            $hashes = array_map(fn (string $line): string => hash('crc32b', $line), $lines);
            $new = count(Console::fresh($known['hashes'], $hashes));
            // Nothing in common with the last look: there may be more in between than the node still has.
            $after = $known['hashes'] === [] || $new === count($hashes) ? rescue(fn (): ?array => self::file($place, $known, $boot), null, false) : null;
            $after ??= self::tell(['whole' => $known['whole'] && $new < count($hashes)] + $known, $new === 0 ? [] : array_slice($lines, -$new), time());
            $after['hashes'] = $hashes;
            $after['boot'] = $now['up'] > 0 ? $boot : $known['boot'];
            if ($after !== $known) {
                Seen::query()->updateOrCreate(['server_id' => $server->id], ['data' => $after]);
            }

            return $after;
        });
    }

    /** The log file of this run, from its first line. Null: there is none, or it is too long to be read here. @param array<string, mixed> $known @return array<string, mixed>|null */
    private static function file(Place $place, array $known, int $boot): ?array
    {
        $all = array_filter(array_map(strval(...), array_keys($place->files->in($place->at('logs')))), fn (string $name): bool => preg_match('/^\d{4}-\d\d-\d\d_\d\d-\d\d-\d\d_server\.log$/D', $name) === 1);
        rsort($all);
        $name = $all[0] ?? null;
        // One of an earlier run says nothing about this one. The image may fetch a new version before the game itself begins, so later is fine.
        if ($name === null || strtotime(substr($name, 0, 10).' '.str_replace('-', ':', substr($name, 11, 8)).' UTC') < $boot - 120) {
            return null;
        }
        $path = $place->at("logs/$name");
        if (($place->files->size($path) ?? PHP_INT_MAX) > self::FILE) {
            return null;
        }
        $text = $place->files->text($path, self::FILE);

        return $text === null ? null : self::tell(['whole' => true] + array_diff_key($known, self::RUN) + self::RUN, array_map(Console::plain(...), explode("\n", $text)), time(), true);
    }

    /** @return array<string, mixed> what was read last, without asking */
    public static function known(Server $server): array
    {
        return (Seen::query()->find($server->id)?->data ?? []) + self::RUN + ['people' => []];
    }

    /**
     * @param  array<string, mixed>  $s
     * @param  list<string>  $lines
     * @return array<string, mixed>
     */
    public static function tell(array $s, array $lines, int $time, bool $file = false): array
    {
        foreach ($lines as $line) {
            // "[2026/12/28 10:00:00   INFO]     [Universe|P] message", and the time is in UTC.
            $by = '';
            $at = $time;
            if (preg_match('~^\[(\d{4})/(\d\d)/(\d\d) (\d\d:\d\d:\d\d)\s+\w+\]\s+\[([^\]]{1,80})\]\s?(.*)$~Ds', trim($line), $part) === 1) {
                $at = min($time, strtotime("$part[1]-$part[2]-$part[3] $part[4] UTC") ?: $time);
                [$by, $line] = [$part[5], $part[6]];
            }
            $s = self::one($s, $by, trim($line), $at, $file);
        }
        if (count($s['people']) > self::PEOPLE) {
            uasort($s['people'], fn (array $one, array $other): int => ($other['last'] ?? 0) <=> ($one['last'] ?? 0));
            $s['people'] = array_slice($s['people'], 0, self::PEOPLE, true);
        }

        return $s;
    }

    /** @param array<string, mixed> $s @return array<string, mixed> */
    private static function one(array $s, string $by, string $line, int $time, bool $file): array
    {
        $id = '[0-9a-fA-F]{8}(?:-[0-9a-fA-F]{4}){3}-[0-9a-fA-F]{12}';
        if ($by === 'HytaleServer' && str_starts_with($line, 'Starting HytaleServer')) {
            // The first thing it says: all before belongs to another run, but for the code of the program that fetched the game.
            return ['whole' => true] + self::RUN + $s;
        }
        // Only what the game itself says about the door counts: a player could write the same words into the chat.
        if (str_starts_with($by, 'Universe')) {
            if (preg_match("/^Adding player '([^']{1,64}?)'? \(($id)\)/u", $line, $part) === 1) {
                $s['on'][strtolower($part[2])] = ['name' => $part[1], 'since' => $time];
                $s['people'][strtolower($part[2])] = ['name' => $part[1], 'last' => $time];
            } elseif (preg_match("/^Removing player '([^']{1,64}?)'? \(($id)\)/u", $line, $part) === 1) {
                unset($s['on'][strtolower($part[2])]);
                $s['people'][strtolower($part[2])] = ['name' => $part[1], 'last' => $time];
            }

            return $s;
        }
        if (stripos($by, 'chat') !== false) {
            return $s;
        }
        // From the beginning of the line only, so that no text of somebody else can put a code of theirs here.
        if (preg_match('/^Hytale Server Booted/', $line) === 1) {
            $s['ready'] = true;
        } elseif (preg_match('~^(?:Or visit:\s*|Visit:\s*)?https://[a-z0-9.-]+\.hytale\.com/\S*[?&]user_code=([A-Za-z0-9-]{4,20})(?:&\S*)?$~D', $line, $part) === 1 || preg_match('/^(?:Enter|Authorization) code:\s*([A-Za-z0-9]{4,12}(?:-[A-Za-z0-9]{4,12})?)$/D', $line, $part) === 1) {
            $s['code'] = ['word' => $part[1], 'until' => $time + self::CODE];
            $s['signin'] = 'code';
        } elseif (preg_match('/no server tokens configured/i', $line) === 1) {
            $s['signin'] === 'code' || $s['signin'] = 'needed';
        } elseif (preg_match('/authentication successful/i', $line) === 1) {
            $s['signin'] = 'done';
            $s['code'] = null;
        } elseif (preg_match('/credentials stored in memory only/i', $line) === 1) {
            $s['signin'] = 'memory';
        } elseif (preg_match('/^(?:Backup completed!|Successfully created backup)/i', $line) === 1) {
            $s['saved'] = $time;
            $s['trouble'] = null;
        } elseif (preg_match('/error has occurred while creating a backup|^Backup failed/i', $line) === 1) {
            $s['trouble'] = 'backup_failed';
        }

        return $s;
    }

    /** The code to sign in, as long as it is good. @param array<string, mixed> $s @return array{word: string, until: int}|null */
    public static function code(array $s): ?array
    {
        return ($s['code']['until'] ?? 0) > time() ? $s['code'] : null;
    }

    /** How many are on. Null: the log was not read from its beginning, and that is not the same as nobody. @param array<string, mixed> $s */
    public static function count(array $s): ?int
    {
        return $s['whole'] ? count($s['on']) : null;
    }
}
