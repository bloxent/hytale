<?php

declare(strict_types=1);

namespace Hytale;

use Throwable;
use ZipArchive;

/** Reads the few words we need out of an archive on the server: what a mod says about itself, and which version the game is. Nothing in it is run. */
final class Jar
{
    private const int LARGEST = 250_000_000;

    private const int WORDS = 400_000;

    /** The manifest.json at the top of a mod. Null: there is none. @return array<string, mixed>|null */
    public static function manifest(ServerFiles $files, string $path, int $seconds = 20): ?array
    {
        $size = $files->size($path) ?? throw new Refused('gone', 404);
        throw_if($size > self::LARGEST, new Refused('too_large_mod', 422));
        $here = tempnam(sys_get_temp_dir(), 'hytale');
        try {
            $file = fopen($here, 'wb');
            $got = 0;
            $files->pour($path, function (string $more) use ($file, &$got): void {
                throw_if(($got += strlen($more)) > self::LARGEST, new Refused('too_large_mod', 422));
                throw_if(fwrite($file, $more) !== strlen($more), new Refused('trouble'));
            }, $seconds);
            fclose($file);
            $zip = new ZipArchive;
            if ($zip->open($here, ZipArchive::RDONLY) !== true) {
                throw new Refused('archive');
            }
            $entry = $zip->statName('manifest.json');
            $text = $entry === false || $entry['size'] > self::WORDS ? null : $zip->getFromName('manifest.json', self::WORDS);
            $zip->close();

            return is_string($text) ? self::words($text) : null;
        } finally {
            is_resource($file ?? null) && fclose($file);
            @unlink($here);
        }
    }

    /** @return array<string, mixed>|null */
    public static function words(string $text): ?array
    {
        $found = json_decode((string) preg_replace('/^\x{feff}/u', '', $text), true, 24);

        return is_array($found) && ! array_is_list($found) ? $found : null;
    }

    /** The version of the game: a program for Java says it at the very beginning of its archive, so the rest need not be fetched. */
    public static function version(ServerFiles $files, string $path): ?string
    {
        try {
            $head = $files->head($path, 131_072);
        } catch (Throwable) {
            return null;
        }

        return $head === null ? null : self::front($head);
    }

    public static function front(string $head): ?string
    {
        $at = 0;
        for ($n = 0; $n < 12 && substr($head, $at, 4) === "PK\x03\x04"; $n++) {
            $part = @unpack('vneeds/vflags/vway/vtime/vdate/Vsum/Vpacked/Vsize/vname/vextra', substr($head, $at + 4, 26));
            if ($part === false) {
                return null;
            }
            $name = substr($head, $at + 30, $part['name']);
            $body = $at + 30 + $part['name'] + $part['extra'];
            if ($part['way'] === 8) {
                $engine = inflate_init(ZLIB_ENCODING_RAW);
                $text = @inflate_add($engine, substr($head, $body), ZLIB_SYNC_FLUSH);
                if ($text === false) {
                    return null;
                }
                $long = $part['packed'] > 0 ? $part['packed'] : inflate_get_read_len($engine);
            } else {
                $long = $part['packed'];
                $text = substr($head, $body, $long);
            }
            if ($name === 'META-INF/MANIFEST.MF') {
                return preg_match('/^Implementation-Version:\s*([\w.+-]{1,60})\s*$/mi', $text, $found) === 1 ? $found[1] : null;
            }
            $at = $body + $long;
            // With this mark the sizes stand behind the content, with or without a sign of their own in front.
            if (($part['flags'] & 8) !== 0) {
                $at += substr($head, $at, 4) === "PK\x07\x08" ? 16 : 12;
            }
        }

        return null;
    }
}
