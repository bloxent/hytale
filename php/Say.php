<?php

declare(strict_types=1);

namespace Hytale;

use Pterodactyl\Models\Server;

/** What people hear through Zrzur Bot, and the names people give. */
final class Say
{
    public static function clean(string $text): string
    {
        return mb_substr(trim((string) preg_replace('/[\p{Cc}\p{Cf}\s\x{fffe}\x{ffff}]+/u', ' ', mb_scrub($text))), 0, 60);
    }

    /** A text the console takes as plain words: quotes, brackets, commas, backslashes and words with two dashes mean something else to it. */
    public static function line(string $text, int $most = 200): string
    {
        $text = (string) preg_replace(['/[\\p{Cc}\\p{Cf}\\s\\x{fffe}\\x{ffff}]+/u', '/["\'`\\\\\\[\\]{},]+/u', '~(^|\\s)[-/]+(?=\\S)~u', '/\\s+/u'], [' ', ' ', '$1', ' '], mb_scrub($text));

        return trim(mb_substr(trim($text), 0, $most));
    }

    /** @param array<string, string|int> $facts */
    public static function event(string $kind, Server $server, array $facts = []): void
    {
        $facts += ['server' => $server->name];
        $url = url("/server/{$server->uuidShort}/hytale");
        if ($server->user !== null) {
            Zrzur::person($server->user, $kind, $facts, $url);
        }
        Zrzur::event($kind, $server, $facts, $url);
    }
}
