<?php

declare(strict_types=1);

namespace Hytale;

use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Str;

/** Settings as a form: those of the server in config.json, or those of one world in its own config.json. */
final class Sheet
{
    private readonly Doc $doc;

    /** Changes when somebody changes one of the settings. The game writes the file anew at every start, with the same settings in it: that is no change. */
    public readonly string $mark;

    /** @param string|null $world null: the server itself */
    public function __construct(private readonly Place $place, private readonly ?string $world = null)
    {
        $path = $world === null ? $place->at('config.json') : $place->worlds()."/$world/config.json";
        $this->doc = Doc::open($place->files, $path);
        throw_if($world !== null && ! $this->doc->there, new Refused('gone', 404));
        $ids = array_merge(...array_map(array_keys(...), array_values($this->groups())));
        $this->mark = Doc::mark(serialize(array_map(fn (string $id): string => (string) json_encode($this->raw($id)), $ids)));
    }

    /** @return array<string, array<string, array{0: list<string>, 1: string, 2: mixed, 3: mixed}>> */
    private function groups(): array
    {
        return $this->world === null ? Facts::SERVER : Facts::WORLD;
    }

    /** @return array{0: list<string>, 1: string, 2: mixed, 3: mixed}|null */
    private function fact(string $id): ?array
    {
        return array_merge(...array_values($this->groups()))[$id] ?? null;
    }

    public function there(): bool
    {
        return $this->doc->there;
    }

    public function raw(string $id): mixed
    {
        $fact = $this->fact($id) ?? throw new Refused('unknown', 422, ['name' => mb_substr($id, 0, 60)]);

        return $this->doc->get($fact[0]);
    }

    /** What the game goes by: the file, or its own value. */
    public function value(string $id): mixed
    {
        return $this->shown($id, $this->raw($id));
    }

    private function shown(string $id, mixed $raw): mixed
    {
        [, $kind, $usual, $more] = $this->fact($id);

        return match ($kind) {
            'switch' => is_bool($raw) ? $raw : $usual,
            'whole' => is_int($raw) ? $raw : (is_float($raw) ? (int) $raw : $usual),
            // The game reads its words with any case.
            'choice' => is_string($raw) ? (array_find($more, fn (string $one): bool => strcasecmp($one, $raw) === 0) ?? $raw) : $usual,
            default => is_string($raw) ? $raw : $usual,
        };
    }

    /** The world people come into. */
    public function used(): string
    {
        $said = $this->doc->get(['Defaults', 'World']);

        return is_string($said) && $said !== '' ? $said : Facts::FIRST;
    }

    /** Whether the start of the server decides this one, not the file. */
    private function started(string $id): bool
    {
        [$option, $variable] = Facts::STARTED[$id] ?? [null, null];

        return $this->world === null && $option !== null && ($this->place->option($option) !== null || $this->place->said($variable) !== null);
    }

    /** What the start says. Null: it is there, but nobody can read it. */
    private function begun(string $id, string $kind): int|bool|null
    {
        [$option, $variable] = Facts::STARTED[$id];
        $said = $this->place->option($option);
        if ($kind === 'switch') {
            // An option without a value is a yes.
            return $said === null ? $this->place->flag($variable) : strtolower($said) !== 'false';
        }
        $said ??= $this->place->said($variable) ?? '';

        return preg_match('/^\d{1,9}$/D', $said) === 1 ? (int) $said : null;
    }

    /** @return list<array<string, mixed>> */
    public function rows(): array
    {
        $rows = [];
        foreach ($this->groups() as $group => $facts) {
            foreach ($facts as $id => [, $kind, $usual, $more]) {
                $raw = $this->raw($id);
                $value = $this->started($id) ? $this->begun($id, $kind) ?? $this->shown($id, $raw) : $this->shown($id, $raw);
                $choices = $kind === 'choice' ? $more : [];
                // A word that is there and nobody here has heard of stays possible.
                $kind !== 'choice' || ! is_string($value) || in_array($value, $choices, true) || $choices[] = $value;
                $rows[] = ['id' => $id, 'group' => $group, 'kind' => $kind, 'value' => $kind === 'secret' ? null : $value, 'set' => $raw !== null && $raw !== '', 'usual' => $kind === 'whole' ? $usual : null,
                    'min' => $kind === 'whole' ? $more[0] : null, 'max' => $kind === 'whole' ? $more[1] : ($kind === 'text' || $kind === 'secret' ? $more : null), 'choices' => $choices, 'open' => ! $this->started($id)];
            }
        }

        return $rows;
    }

    /** From the form to the file, or a refusal. Null: the game's own value again. */
    public function turn(string $id, mixed $value): string|int|bool|null
    {
        $fact = $this->fact($id) ?? throw new Refused('unknown', 422, ['name' => mb_substr($id, 0, 60)]);
        throw_if($this->started($id), new Refused('started', 422, ['name' => $id]));
        [, $kind, $usual, $more] = $fact;
        $wrong = new Refused('value_of', 422, ['name' => $id]);
        switch ($kind) {
            case 'switch':
                throw_unless(is_bool($value), $wrong);

                return $value;
            case 'choice':
                // "Nothing chosen" is sent as an empty text, and the panel makes null of that.
                $value ??= '';
                throw_unless(is_string($value) && in_array($value, $more, true), $wrong);

                return $value === '' ? null : $value;
            case 'whole':
                if ($value === null && $usual === null) {
                    return null;
                }
                throw_unless(is_int($value), $wrong);
                throw_if($value < $more[0] || $value > $more[1], new Refused('range', 422, ['name' => $id, 'min' => $more[0], 'max' => $more[1]]));

                return $value;
            default:
                $value ??= '';
                throw_unless(is_string($value) && mb_check_encoding($value, 'UTF-8') && mb_strlen($value) <= $more && preg_match('/[\p{Cc}\x{202a}-\x{202e}\x{2066}-\x{2069}\x{fffe}\x{ffff}]/u', $value) === 0, $wrong);
                throw_if($id === 'name' && trim($value) === '', $wrong);

                return $value;
        }
    }

    /** The world people come into, as a change like any other. @return array<string, mixed> */
    public function enter(string $world): array
    {
        return $this->task(['Defaults.World' => $world]);
    }

    /** @return list<string> */
    private function path(string $id): array
    {
        return $id === 'Defaults.World' ? ['Defaults', 'World'] : $this->fact($id)[0] ?? throw new Refused('unknown', 422, ['name' => mb_substr($id, 0, 60)]);
    }

    /** Work for a job, with what stood there when it was asked for. @param array<string, mixed> $values @return array<string, mixed> */
    public function task(array $values): array
    {
        $was = [];
        foreach (array_keys($values) as $id) {
            $was[$id] = $this->doc->get($this->path((string) $id));
        }

        // There may be a password among them, and jobs lie in the database of the panel.
        return ['type' => 'settings', 'world' => $this->world, 'sealed' => Crypt::encryptString(json_encode([$values, $was], JSON_THROW_ON_ERROR | JSON_INVALID_UTF8_SUBSTITUTE | JSON_PRESERVE_ZERO_FRACTION))];
    }

    /** @param array{sealed: string, world?: ?string} $do */
    public static function carry(Place $place, array $do): void
    {
        $path = ($do['world'] ?? null) === null ? $place->at('config.json') : $place->worlds()."/{$do['world']}/config.json";
        Keep::mend($place->files, $path, Doc::copies($path));
        $sheet = new self($place, $do['world'] ?? null);
        [$values, $was] = json_decode(Crypt::decryptString($do['sealed']), true, 8, JSON_THROW_ON_ERROR);
        $changed = false;
        foreach ($values as $id => $value) {
            $now = $sheet->doc->get($sheet->path((string) $id));
            if ($now === $value) {
                continue;
            }
            // Somebody else changed the same setting meanwhile: theirs is not written over unseen.
            throw_unless($now == $was[$id], new Refused('changed'));
            $sheet->doc->set($sheet->path((string) $id), $value);
            $changed = true;
            // Backups without a place for them stop the server.
            if ($id === 'backup' && $value === true && ! is_string($sheet->doc->get(['Backup', 'Directory']))) {
                $sheet->doc->set(['Backup', 'Directory'], 'backups');
            }
        }
        $changed && $sheet->doc->save(Doc::copies($path));
    }

    /** @return list<array{id: string, at: string}> */
    public function before(): array
    {
        return Keep::all($this->place->files, Doc::copies($this->doc->path));
    }

    /** What would change if an earlier state came back. The password stays as it is. @return array<string, mixed> */
    public function back(string $stamp): array
    {
        $old = Doc::parse(Keep::text($this->place->files, Doc::copies($this->doc->path), $stamp), $this->doc->path);
        $changes = [];
        foreach ($this->groups() as $facts) {
            foreach ($facts as $id => [$path, $kind]) {
                $raw = $old;
                foreach ($path as $key) {
                    $raw = $raw instanceof \stdClass ? $raw->{$key} ?? null : null;
                }
                if ($kind !== 'secret' && ! $this->started($id) && (is_scalar($raw) || $raw === null) && $this->shown($id, $raw) !== $this->value($id)) {
                    $changes[$id] = $raw;
                }
            }
        }

        return $changes;
    }

    /** @param array<string, mixed> $raws @return array<string, mixed> */
    public function display(array $raws): array
    {
        return array_combine(array_keys($raws), array_map(fn (string $id, mixed $raw): mixed => $this->shown($id, $raw), array_keys($raws), $raws));
    }

    /** The names of settings, for the log. @param array<string, mixed> $raws */
    public static function names(array $raws): string
    {
        return Str::limit(implode(', ', array_keys($raws)), 150);
    }
}
