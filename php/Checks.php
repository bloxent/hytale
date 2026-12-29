<?php

declare(strict_types=1);

namespace Hytale;

/** What stands in the way of this server, each as a word with a sentence in every language. */
final class Checks
{
    /**
     * @param  array<string, mixed>  $story
     * @param  bool  $reads  whether this person may read the files
     * @return list<array{word: string, level: string, about: array<string, string|int>, to: ?string}>
     */
    public static function find(Place $place, string $state, array $story, bool $reads, ?string $now, ?string $newest, array $ahead): array
    {
        $all = [];
        $say = function (string $word, string $level, array $about = [], ?string $to = null) use (&$all): void {
            $all[] = ['word' => $word, 'level' => $level, 'about' => $about, 'to' => $to];
        };
        if ($state !== 'offline') {
            $story['signin'] === 'needed' && $say('signin', 'bad');
            $story['signin'] === 'memory' && $say('signin_memory', 'note');
        }
        // Told to stop any other way the game does not save.
        $stop = (string) rescue(fn (): ?string => $place->server->egg->inherit_config_stop, '', false);
        in_array(strtoupper($stop), ['^K', 'SIGKILL'], true) && $say('stop', 'bad', ['name' => $stop]);
        ($place->option('allow-op') !== null || $place->flag('HYTALE_ALLOW_OP') || $place->flag('ALLOW_OP')) && $say('allow_op', 'bad');
        $mode = strtolower($place->option('auth-mode') ?? $place->said('HYTALE_AUTH_MODE') ?? $place->said('AUTH_MODE') ?? '');
        in_array($mode, ['offline', 'insecure'], true) && $say('auth_mode', 'bad', ['name' => $mode]);
        $story['trouble'] === 'backup_failed' && $say('backup_failed', 'bad', [], 'worlds');
        if ($ahead['breaks'] !== []) {
            $say('mods_break', 'bad', ['count' => count($ahead['breaks']), 'version' => (string) $ahead['new']], 'mods');
        } elseif (Installed::newer($newest, $now)) {
            $say(in_array($place->way(), ['always', 'on'], true) ? 'newer_next' : 'newer', 'note', ['version' => (string) $newest], 'version');
        }
        if (! $reads) {
            return $all;
        }
        foreach (['config.json', 'permissions.json', 'bans.json'] as $file) {
            try {
                Doc::read($place->files, $place->at($file));
            } catch (Refused $problem) {
                $say($problem->getMessage() === 'broken' ? 'broken' : 'unreadable', 'bad', ['name' => $file]);
            }
        }
        if (in_array('broken', array_column($all, 'word'), true)) {
            return $all;
        }
        try {
            $sheet = new Sheet($place);
            $worlds = new Worlds($place, $sheet);
            $sheet->there() || $say('fresh', 'note');
            $sheet->there() && ! $worlds->there($sheet->used()) && $say('no_world', 'note', ['name' => $sheet->used()], 'worlds');
            $access = new Access($place);
            $access->old() && $say('old_list', 'note', [], 'players');
            $access->gate() && ! array_any($access->people(), fn (array $one): bool => $one['joins'] || in_array(Access::ADMIN, $one['groups'], true)) && $say('gate_empty', 'bad', [], 'players');
        } catch (Refused $problem) {
            $say($problem->getMessage() === 'outside' ? 'outside' : 'unreadable', 'bad', ['name' => 'universe']);
        }

        return $all;
    }
}
