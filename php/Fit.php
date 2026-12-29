<?php

declare(strict_types=1);

namespace Hytale;

/** Whether a mod was made for a version of the game, by what it says itself, and by what its page at Modtale says. */
final class Fit
{
    /**
     * "yes" and "no" stand in the mod itself. "unlisted": it says nothing against it, but its maker names other versions only. "any": it says it fits
     * every version, which nobody checked. "unknown": nothing can be said.
     *
     * @param  array<string, mixed>  $mod
     */
    public static function of(array $mod, ?string $version): string
    {
        $own = Semver::fits($mod['range'] ?? null, $version);
        if ($own === 'yes' || $own === 'no' || $version === null || ! ($mod['read'] ?? true)) {
            return ($mod['read'] ?? true) && $version !== null ? $own : 'unknown';
        }
        $listed = $mod['games'] ?? [];

        return $listed === [] ? $own : (in_array($version, $listed, true) ? 'yes' : 'unlisted');
    }

    /** Mods that are on and say they were not made for it. @param list<array<string, mixed>> $mods @return list<string> */
    public static function breaks(array $mods, ?string $version): array
    {
        return $version === null ? [] : array_values(array_map(fn (array $one): string => (string) $one['name'], array_filter($mods, fn (array $one): bool => $one['on'] && self::of($one, $version) === 'no')));
    }

    /**
     * What a restart would do to the mods. "new" is a version that comes with it and is not here yet.
     *
     * @return array{new: ?string, breaks: list<string>, sure: bool} sure: every mod could be read
     */
    public static function ahead(Place $place, float $seconds): array
    {
        $now = Installed::of($place)['version'];
        $next = Installed::next($place, $now);
        $mods = new Mods($place)->all($seconds);
        $new = $next !== null && $next !== $now ? $next : null;

        return ['new' => $new, 'breaks' => $new === null ? [] : array_values(array_diff(self::breaks($mods, $new), self::breaks($mods, $now))), 'sure' => array_all($mods, fn (array $one): bool => $one['read'])];
    }
}
