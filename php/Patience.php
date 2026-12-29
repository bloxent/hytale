<?php

declare(strict_types=1);

namespace Hytale;

use Illuminate\Support\Sleep;

/**
 * A file read just while the game writes it comes as half a file, and a moment later it is whole. One request looks again twice in all, however many files
 * it opens: with many broken ones it would otherwise hold the panel up.
 */
final class Patience
{
    private int $left = 2;

    /** Seconds. The clocks of the node and of the panel may differ a little. */
    private const int JUST = 10;

    /** Whether to read it once more, after a moment. A file nobody touched lately stays as it is. */
    public function again(ServerFiles $files, string $path): bool
    {
        if ($this->left < 1) {
            return false;
        }
        $this->left--;
        $changed = strtotime($files->anew($path)['changed'] ?? '');
        if ($changed === false || abs(time() - $changed) > self::JUST) {
            return false;
        }
        Sleep::for(400)->milliseconds();

        return true;
    }
}
