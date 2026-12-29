<?php

declare(strict_types=1);

namespace Hytale;

use Illuminate\Database\Eloquent\Model;

/**
 * What the log of a server said so far.
 *
 * @property int $server_id
 * @property array<string, mixed> $data
 */
final class Seen extends Model
{
    protected $table = 'hytale_seen';

    protected $primaryKey = 'server_id';

    public $incrementing = false;

    protected $guarded = [];

    protected $casts = ['data' => 'array'];
}
