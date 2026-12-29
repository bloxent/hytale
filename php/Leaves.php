<?php

declare(strict_types=1);

namespace Hytale;

use stdClass;

/** The settings of a mod, whatever they are: every text, number and switch of its JSON file as a field of its own. Nothing else in the file changes. */
final class Leaves
{
    private const int MOST = 400;

    public readonly string $mark;

    /** @var list<array{path: list<string|int>, value: string|int|float|bool}> */
    private array $all = [];

    public bool $cut = false;

    public function __construct(private readonly Doc $doc)
    {
        $this->mark = $doc->mark;
        $this->walk($doc->root(), []);
    }

    /** @param list<string|int> $path */
    private function walk(mixed $at, array $path): void
    {
        if ($at instanceof stdClass || is_array($at)) {
            foreach ($at as $key => $one) {
                count($path) < 12 && $this->walk($one, [...$path, $key]);
            }
        } elseif ($at !== null) {
            if (count($this->all) >= self::MOST) {
                $this->cut = true;

                return;
            }
            $this->all[] = ['path' => $path, 'value' => $at];
        }
    }

    private static function secret(array $path): bool
    {
        return preg_match('/password|passwd|secret|token|api_?key|webhook|credential|private_?key/i', (string) end($path)) === 1;
    }

    private static function kind(mixed $value): string
    {
        return is_bool($value) ? 'switch' : (is_int($value) ? 'whole' : (is_float($value) ? 'number' : 'text'));
    }

    /** @return list<array<string, mixed>> */
    public function shown(): array
    {
        $rows = [];
        foreach ($this->all as $id => ['path' => $path, 'value' => $value]) {
            $secret = is_string($value) && self::secret($path);
            // Places in a list are counted from one, as people do.
            $names = array_map(fn (string|int $one): string => mb_substr(is_int($one) ? (string) ($one + 1) : $one, 0, 80), $path);
            $key = (string) array_pop($names);
            $rows[] = ['id' => $id, 'section' => implode(' / ', $names), 'key' => $key, 'kind' => $secret ? 'secret' : self::kind($value), 'value' => $secret ? null : (is_bool($value) ? ($value ? 'true' : 'false') : (is_float($value) ? json_encode($value, JSON_PRESERVE_ZERO_FRACTION) : mb_scrub((string) $value))),
                'set' => $value !== ''];
        }

        return $rows;
    }

    /** @param array<int|string, mixed> $sent number of the field => text */
    public function take(array $sent): void
    {
        foreach ($sent as $id => $text) {
            $one = $this->all[$id] ?? throw new Refused('changed');
            $name = (string) end($one['path']);
            $wrong = new Refused('value_of', 422, ['name' => mb_substr($name, 0, 60)]);
            $text ??= '';
            throw_unless(is_string($text) && strlen($text) <= 20_000 && mb_check_encoding($text, 'UTF-8'), $wrong);
            $value = match (self::kind($one['value'])) {
                'switch' => match ($text) { 'true' => true, 'false' => false, default => throw $wrong },
                'whole' => preg_match('/^-?\d{1,18}$/D', $text) === 1 ? (int) $text : throw $wrong,
                'number' => preg_match('/^-?\d{1,15}(?:\.\d{1,15})?$/D', $text) === 1 ? (float) $text : throw $wrong,
                default => $text,
            };
            $this->doc->set($one['path'], $value);
        }
    }

    public function save(): void
    {
        $this->doc->save(Doc::copies($this->doc->path));
    }
}
