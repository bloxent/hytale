<?php

declare(strict_types=1);

namespace Hytale;

/** Versions of the game since 0.4, and the ranges in which a mod says for which of them it was made. */
final class Semver
{
    private const string ONE = '/^v?(\d{1,6})\.(\d{1,6})\.(\d{1,6})(?:-([0-9A-Za-z.-]{1,60}))?(?:\+[0-9A-Za-z.-]{1,60})?$/D';

    /** @return array{int, int, int, list<string>}|null null: another way of counting, such as the dates of before 0.4 */
    public static function parse(string $version): ?array
    {
        // 2026.03.26-89796e57b was a date.
        return preg_match(self::ONE, trim($version), $part) === 1 && (int) $part[1] < 2000 ? [(int) $part[1], (int) $part[2], (int) $part[3], ($part[4] ?? '') === '' ? [] : explode('.', $part[4])] : null;
    }

    /** Null: one of them is no such version. */
    public static function compare(string $one, string $other): ?int
    {
        [$a, $b] = [self::parse($one), self::parse($other)];

        return $a === null || $b === null ? null : self::order($a, $b);
    }

    private static function order(array $a, array $b): int
    {
        $by = [$a[0], $a[1], $a[2]] <=> [$b[0], $b[1], $b[2]];
        if ($by !== 0) {
            return $by;
        }
        // A version comes after its own previews.
        if ($a[3] === [] || $b[3] === []) {
            return ($a[3] === [] ? 1 : 0) <=> ($b[3] === [] ? 1 : 0);
        }
        foreach ($a[3] as $n => $part) {
            if (! isset($b[3][$n])) {
                return 1;
            }
            $by = match ([ctype_digit($part), ctype_digit($b[3][$n])]) {
                [true, true] => (int) $part <=> (int) $b[3][$n],
                [true, false] => -1,
                [false, true] => 1,
                default => strcmp($part, $b[3][$n]) <=> 0,
            };
            if ($by !== 0) {
                return $by;
            }
        }

        return count($a[3]) <=> count($b[3]);
    }

    /** "any" for "*", "unknown" for a mod that says nothing or nothing that can be read, else "yes" or "no". */
    public static function fits(?string $range, ?string $version): string
    {
        $range = trim((string) $range);
        if ($range === '') {
            return 'unknown';
        }
        if (in_array($range, ['*', 'x', 'X'], true)) {
            return 'any';
        }
        $want = $version === null ? null : self::parse($version);
        if ($want === null || strlen($range) > 300) {
            return 'unknown';
        }
        foreach (explode('||', $range) as $some) {
            $all = self::bounds(trim($some));
            if ($all === null) {
                return 'unknown';
            }
            if (array_all($all, fn (array $one): bool => self::holds($want, $one[0], $one[1]))) {
                return 'yes';
            }
        }

        return 'no';
    }

    private static function holds(array $version, string $sign, array $bound): bool
    {
        $by = self::order($version, $bound);

        return match ($sign) {
            '>=' => $by >= 0, '>' => $by > 0, '<=' => $by <= 0, '<' => $by < 0, default => $by === 0,
        };
    }

    /** @return list<array{string, array}>|null */
    private static function bounds(string $text): ?array
    {
        if (preg_match('/^(\S+)\s+-\s+(\S+)$/D', $text, $part) === 1) {
            [$from, $to] = [self::loose($part[1]), self::loose($part[2])];

            return $from === null || $to === null ? null : [['>=', $from[0]], $to[1] === 3 ? ['<=', $to[0]] : ['<', self::after($to[0], $to[1])]];
        }
        // ">= 0.7.0" and ">=0.7.0, <0.8.0" are the same as ">=0.7.0 <0.8.0".
        $text = (string) preg_replace(['/([<>=^~])\s+/', '/\s*[,&]+\s*/'], ['$1', ' '], $text);
        $all = [];
        foreach (preg_split('/\s+/', trim($text), -1, PREG_SPLIT_NO_EMPTY) ?: [] as $one) {
            if (in_array($one, ['*', 'x', 'X'], true)) {
                continue;
            }
            if (preg_match('/^(>=|<=|>|<|=|\^|~>?|)(.+)$/D', $one, $part) !== 1 || ($found = self::loose($part[2])) === null) {
                return null;
            }
            [$bound, $said] = $found;
            $all = [...$all, ...match (true) {
                $part[1] === '^' => [['>=', $bound], ['<', $bound[0] > 0 || $said === 1 ? [$bound[0] + 1, 0, 0, []] : ($bound[1] > 0 || $said === 2 ? [0, $bound[1] + 1, 0, []] : [0, 0, $bound[2] + 1, []])]],
                $part[1] !== '' && $part[1][0] === '~' => [['>=', $bound], ['<', self::after($bound, min($said, 2))]],
                $said === 3 => [[$part[1] === '' ? '=' : $part[1], $bound]],
                // 0.8 and 0.8.x mean all of 0.8.
                in_array($part[1], ['', '='], true) => [['>=', $bound], ['<', self::after($bound, $said)]],
                $part[1] === '>' => [['>=', self::after($bound, $said)]],
                $part[1] === '<=' => [['<', self::after($bound, $said)]],
                default => [[$part[1], $bound]],
            }];
        }

        return $all;
    }

    /** The first version after all that begin like this one. */
    private static function after(array $bound, int $said): array
    {
        return $said === 1 ? [$bound[0] + 1, 0, 0, []] : ($said === 2 ? [$bound[0], $bound[1] + 1, 0, []] : [$bound[0], $bound[1], $bound[2] + 1, []]);
    }

    /** @return array{array, int}|null the version, and how many of its three numbers were said */
    private static function loose(string $text): ?array
    {
        $whole = self::parse($text);
        if ($whole !== null) {
            return [$whole, 3];
        }
        if (preg_match('/^v?(\d{1,4})(?:\.(\d{1,6}|[xX*]))?(?:\.[xX*])?$/D', $text, $part) !== 1 || (int) $part[1] >= 2000) {
            return null;
        }

        return ctype_digit($part[2] ?? 'x') ? [[(int) $part[1], (int) $part[2], 0, []], 2] : [[(int) $part[1], 0, 0, []], 1];
    }
}
