<?php

declare(strict_types=1);

namespace Hytale;

/**
 * The settings of the game that have a field here, with the place in its file and the value it has when the file does not say. Names and values as the
 * files of version 0.8 have them (README, "Sources"). Everything else in the files stays untouched.
 */
final class Facts
{
    /** group => id => [path, kind, usual, more]. For "whole" more is [least, most], for "choice" the words of the game. */
    public const array SERVER = [
        'server' => [
            'name' => [['ServerName'], 'text', 'Hytale Server', 100],
            'motd' => [['MOTD'], 'text', '', 250],
            'password' => [['Password'], 'secret', '', 100],
            'players' => [['MaxPlayers'], 'whole', 100, [1, 100_000]],
            'view' => [['MaxViewRadius'], 'whole', 32, [1, 32]],
        ],
        'rules' => [
            'mode' => [['Defaults', 'GameMode'], 'choice', 'Adventure', self::MODES],
            'hardcore' => [['Defaults', 'HardcoreMode'], 'choice', 'None', ['None', 'PerPlayer', 'Global']],
            'lives' => [['Defaults', 'HardcoreLives'], 'whole', null, [1, 1000]],
        ],
        'backups' => [
            'backup' => [['Backup', 'Enabled'], 'switch', false, null],
            'backup_every' => [['Backup', 'FrequencyMinutes'], 'whole', 30, [1, 10_080]],
            'backup_most' => [['Backup', 'MaxCount'], 'whole', 5, [1, 1000]],
            'backup_old' => [['Backup', 'ArchiveMaxCount'], 'whole', 5, [1, 1000]],
        ],
        'limits' => [
            'flood' => [['RateLimit', 'Enabled'], 'switch', null, null],
            'packets' => [['RateLimit', 'PacketsPerSecond'], 'whole', 2000, [1, 1_000_000]],
            'burst' => [['RateLimit', 'BurstCapacity'], 'whole', 500, [1, 1_000_000]],
        ],
    ];

    public const array WORLD = [
        'world' => [
            'title' => [['DisplayName'], 'text', '', 100],
            'world_mode' => [['GameMode'], 'choice', '', ['', ...self::MODES]],
            'pvp' => [['IsPvpEnabled'], 'switch', false, null],
            'fall' => [['IsFallDamageEnabled'], 'switch', true, null],
        ],
        'time' => [
            'still' => [['IsGameTimePaused'], 'switch', false, null],
            'day' => [['DaytimeDurationSeconds'], 'whole', null, [1, 1_000_000]],
            'night' => [['NighttimeDurationSeconds'], 'whole', null, [1, 1_000_000]],
        ],
        'life' => [
            'creatures' => [['IsSpawningNPC'], 'switch', true, null],
            'markers' => [['IsSpawnMarkersEnabled'], 'switch', true, null],
            'spawners' => [['IsBlockSpawnersEnabled'], 'switch', true, null],
            'frozen' => [['IsAllNPCFrozen'], 'switch', false, null],
            'ticking' => [['IsTicking'], 'switch', true, null],
            'blocks' => [['IsBlockTicking'], 'switch', true, null],
        ],
        'help' => [
            'compass' => [['IsCompassUpdating'], 'switch', true, null],
            'goals' => [['IsObjectiveMarkersEnabled'], 'switch', true, null],
        ],
    ];

    /** What the start command or a variable of the egg decides instead of the file. id => [option, variable] */
    public const array STARTED = [
        'backup' => ['backup', 'ENABLE_WORLD_BACKUP'], 'backup_every' => ['backup-frequency', 'BACKUP_FREQUENCY'], 'backup_most' => ['backup-max-count', 'BACKUP_MAX_COUNT'], 'backup_old' => ['backup-archive-max-count', 'BACKUP_ARCHIVE_MAX_COUNT'],
    ];

    /** The first world, when the file names none. */
    public const array MODES = ['Adventure', 'Creative'];

    public const string FIRST = 'default';
}
