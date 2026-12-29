<?php

declare(strict_types=1);

namespace Hytale;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Pterodactyl\Models\Server;

/** The settings of the server, or of one world when "world" names it. */
final class SettingsController extends Controller
{
    use Guards;

    /** @return array{Place, Sheet, ?string, string} the place, the form, the world and the right it takes */
    private function sheet(Request $request, Server $server, bool $write): array
    {
        $world = $request->validate(['world' => ['nullable', 'string', 'max:100']])['world'] ?? null;
        $right = $world === null ? 'settings' : 'worlds';
        $place = $this->may($request, $server, $right, ...($write ? self::WRITE : self::READ));
        throw_if($world !== null && ! Worlds::named($world), new Refused('gone', 404));

        return [$place, new Sheet($place, $world), $world, $right];
    }

    public function index(Request $request, Server $server): JsonResponse
    {
        [, $sheet] = $this->sheet($request, $server, false);

        return new JsonResponse(['state' => (new Console($server))->state(), 'rows' => $sheet->rows(), 'mark' => $sheet->mark, 'before' => $sheet->before(), 'there' => $sheet->there()]);
    }

    public function save(Request $request, Server $server): JsonResponse
    {
        [, $sheet, $world, $right] = $this->sheet($request, $server, true);
        $sent = $request->input('values');
        throw_unless(is_array($sent) && $sent !== [] && count($sent) <= 50, new Refused('value', 422));
        // The page was read before somebody else changed something: what they did is looked at first.
        throw_unless($request->input('mark') === $sheet->mark, new Refused('changed'));
        $values = [];
        foreach ($sent as $id => $value) {
            $values[(string) $id] = $sheet->turn((string) $id, $value);
        }

        return $this->put($request, $server, $sheet, $values, $world, $right);
    }

    /** The settings as they were before one of the last changes. */
    public function back(Request $request, Server $server): JsonResponse
    {
        [, $sheet, $world, $right] = $this->sheet($request, $server, true);
        $values = $sheet->back((string) $request->validate(['id' => ['required', 'string', 'regex:'.Keep::STAMP]])['id']);
        if ($request->boolean('look')) {
            return new JsonResponse(['changes' => (object) $sheet->display($values)]);
        }
        throw_if($values === [], new Refused('nothing'));

        return $this->put($request, $server, $sheet, $values, $world, $right);
    }

    /** @param array<string, mixed> $values */
    private function put(Request $request, Server $server, Sheet $sheet, array $values, ?string $world, string $right): JsonResponse
    {
        return $this->change($request, $server, $right, $world === null ? 'settings' : 'world', [$sheet->task($values)], ['name' => $world ?? Sheet::names($values), 'count' => count($values)], self::WRITE);
    }
}
