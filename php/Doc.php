<?php

declare(strict_types=1);

namespace Hytale;

use stdClass;

/**
 * A file of the game in JSON. Only what is asked for changes: names nobody here knows, empty lists and empty groups, whole numbers with nineteen digits
 * and a number like 1.0 stay as they were written. The game does not start with a file it cannot read, so what is broken is never written over.
 */
final class Doc
{
    private function __construct(private readonly ServerFiles $files, public readonly string $path, public readonly bool $there, private stdClass|array $root, public readonly string $mark) {}

    /** Null: the file is not there. */
    public static function read(ServerFiles $files, string $path, bool $wait = true): ?self
    {
        $doc = self::open($files, $path, $wait);

        return $doc->there ? $doc : null;
    }

    /** The file, or an empty one in its place. Lists do not wait for a file the game is just writing. */
    public static function open(ServerFiles $files, string $path, bool $wait = true): self
    {
        throw_if($files->linked($path), new Refused('link'));
        $text = $files->text($path, 5_000_000);
        while ($wait && $text !== null && ! self::whole($text) && app(Patience::class)->again($files, $path)) {
            $text = $files->text($path, 5_000_000);
        }

        return new self($files, $path, $text !== null, $text === null ? new stdClass : self::parse($text, $path), self::mark((string) $text));
    }

    /** Goes to the page, so nobody may guess from it what stands in a file, such as a password. */
    public static function mark(string $text): string
    {
        return hash_hmac('md5', $text, (string) config('app.key'));
    }

    private static function whole(string $text): bool
    {
        return json_validate((string) preg_replace('/^\x{feff}/u', '', $text), 64);
    }

    public static function parse(string $text, string $path = ''): stdClass|array
    {
        $root = json_decode((string) preg_replace('/^\x{feff}/u', '', $text), false, 64);
        throw_unless($root instanceof stdClass || is_array($root), new Refused('broken', 409, ['name' => basename($path)]));

        return $root;
    }

    public function root(): stdClass|array
    {
        return $this->root;
    }

    /** @param list<string|int> $path */
    public function get(array $path): mixed
    {
        $at = $this->root;
        foreach ($path as $key) {
            if ($at instanceof stdClass && property_exists($at, (string) $key)) {
                $at = $at->{$key};
            } elseif (is_array($at) && array_key_exists($key, $at)) {
                $at = $at[$key];
            } else {
                return null;
            }
        }

        return $at;
    }

    /** Null takes the name out, so that the game uses its own value again. @param list<string|int> $path */
    public function set(array $path, mixed $value): void
    {
        $last = array_pop($path);
        $at = &$this->root;
        foreach ($path as $key) {
            if (is_array($at)) {
                throw_unless(array_key_exists($key, $at), new Refused('gone', 404));
                $at = &$at[$key];
            } else {
                if (! (($at->{$key} ?? null) instanceof stdClass || is_array($at->{$key} ?? null))) {
                    if ($value === null) {
                        return;
                    }
                    $at->{$key} = new stdClass;
                }
                $at = &$at->{$key};
            }
        }
        if ($at instanceof stdClass) {
            if ($value === null) {
                unset($at->{$last});
            } else {
                $at->{$last} = $value;
            }
        } elseif (is_array($at)) {
            $at[$last] = $value;
        }
    }

    /** @param list<mixed> $all */
    public function replace(array $all): void
    {
        $this->root = $all;
    }

    public function text(): string
    {
        return json_encode($this->root, JSON_THROW_ON_ERROR | JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_PRESERVE_ZERO_FRACTION)."\n";
    }

    /** @param string $folder where the states before are kept */
    public function save(string $folder): void
    {
        Keep::put($this->files, $this->path, $this->text(), $folder);
    }

    /** Our folder with the earlier states of this file. */
    public static function copies(string $path): string
    {
        return ServerFiles::OURS.'/before/'.md5($path);
    }
}
