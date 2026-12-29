<?php

declare(strict_types=1);

use Hytale\ModsController;
use Hytale\OverviewController;
use Hytale\PlanController;
use Hytale\PlayersController;
use Hytale\SettingsController;
use Hytale\VersionController;
use Hytale\WorldsController;
use Illuminate\Support\Facades\Route;

// /api/client/servers/{server}/extensions/hytale. The panel lets every person of a server through: each action checks its own rights.
Route::get('/here', [OverviewController::class, 'here']);
Route::get('/overview', [OverviewController::class, 'overview'])->middleware('throttle:60,1,hytale-overview');
Route::get('/now', [OverviewController::class, 'now']);
Route::get('/settings', [SettingsController::class, 'index']);
Route::get('/players', [PlayersController::class, 'index'])->middleware('throttle:60,1,hytale-people');
Route::get('/worlds', [WorldsController::class, 'index'])->middleware('throttle:40,1,hytale-list');
Route::get('/worlds/link', [WorldsController::class, 'link'])->middleware('throttle:20,1,hytale-link');
Route::get('/worlds/inside', [WorldsController::class, 'inside'])->middleware('throttle:10,1,hytale-inside');
Route::get('/mods', [ModsController::class, 'index'])->middleware('throttle:40,1,hytale-modlist');
Route::get('/mods/config', [ModsController::class, 'config']);
Route::get('/version', [VersionController::class, 'index'])->middleware('throttle:40,1,hytale-version');
Route::get('/plan', [PlanController::class, 'index']);
Route::middleware('throttle:40,1,hytale-store')->group(function (): void {
    Route::get('/store', [ModsController::class, 'search']);
    Route::get('/store/plan', [ModsController::class, 'plan']);
    Route::get('/store/news', [ModsController::class, 'news']);
});

// The panel counts a limit without a name of its own for all extensions together: used up here, it would shut the pages of others. So each kind has its own.
Route::middleware('throttle:30,1,hytale-server')->group(function (): void {
    Route::post('/restart', [OverviewController::class, 'restart']);
    Route::post('/calloff', [OverviewController::class, 'callOff']);
    Route::post('/signin', [OverviewController::class, 'signin']);
    Route::post('/version/update', [VersionController::class, 'update']);
    Route::post('/version/hold', [VersionController::class, 'hold']);
    Route::put('/plan/restart', [PlanController::class, 'restart']);
});
Route::middleware('throttle:30,1,hytale-settings')->group(function (): void {
    Route::post('/settings', [SettingsController::class, 'save']);
    Route::post('/settings/back', [SettingsController::class, 'back']);
});
Route::middleware('throttle:30,1,hytale-players')->group(function (): void {
    Route::post('/players', [PlayersController::class, 'act']);
    Route::post('/players/kick', [PlayersController::class, 'kick']);
    Route::post('/players/say', [PlayersController::class, 'say']);
    Route::put('/players/keep', [PlayersController::class, 'keep']);
    Route::post('/players/forget', [PlayersController::class, 'forget']);
});
Route::middleware('throttle:30,1,hytale-worlds')->group(function (): void {
    Route::post('/worlds/copy', [WorldsController::class, 'copy']);
    Route::post('/worlds/auto', [WorldsController::class, 'auto']);
    Route::post('/worlds/bring', [WorldsController::class, 'bring']);
    Route::post('/worlds/rename', [WorldsController::class, 'rename']);
    Route::post('/worlds/choose', [WorldsController::class, 'choose']);
    Route::post('/worlds/fresh', [WorldsController::class, 'fresh']);
    Route::post('/worlds/drop', [WorldsController::class, 'drop']);
    Route::post('/worlds/upload', [WorldsController::class, 'upload']);
    Route::post('/worlds/forget', [WorldsController::class, 'forget']);
});
Route::middleware('throttle:30,1,hytale-mods')->group(function (): void {
    Route::put('/mods', [ModsController::class, 'turn']);
    Route::post('/mods/install', [ModsController::class, 'install']);
    Route::post('/mods/upload', [ModsController::class, 'upload']);
    Route::post('/mods/take', [ModsController::class, 'take']);
    Route::post('/mods/drop', [ModsController::class, 'drop']);
    Route::post('/mods/gone', [ModsController::class, 'gone']);
    Route::post('/mods/config', [ModsController::class, 'write']);
});
