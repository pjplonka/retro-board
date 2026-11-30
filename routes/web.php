<?php

use App\Http\Controllers\AccessController;
use App\Http\Controllers\ActionItemController;
use App\Http\Controllers\ActionItemIndexController;
use App\Http\Controllers\BoardArchiveController;
use App\Http\Controllers\BoardController;
use App\Http\Controllers\BoardExportController;
use App\Http\Controllers\BoardSettingsController;
use App\Http\Controllers\CardController;
use App\Http\Controllers\CardLockController;
use App\Http\Controllers\ClusterController;
use App\Http\Controllers\DiscussedTopicController;
use App\Http\Controllers\FacilitatorController;
use App\Http\Controllers\JoinController;
use App\Http\Controllers\PhaseController;
use App\Http\Controllers\QuickAddController;
use App\Http\Controllers\ReleaseItemController;
use App\Http\Controllers\TimerController;
use App\Http\Controllers\TopicOutcomeController;
use App\Http\Controllers\VoteController;
use App\Http\Controllers\ZoneController;
use Illuminate\Support\Facades\Route;

Route::get('/access', [AccessController::class, 'show'])->name('access');
Route::post('/access', [AccessController::class, 'store'])->middleware('throttle:10,1')->name('access.store');

Route::get('/join', [JoinController::class, 'show'])->name('join');
Route::post('/join', [JoinController::class, 'store'])->name('join.store');

Route::middleware('auth')->group(function () {
    Route::get('/', [BoardController::class, 'index'])->name('boards.index');
    Route::post('/boards', [BoardController::class, 'store'])->name('boards.store');
    Route::get('/action-items', ActionItemIndexController::class)->name('action-items.index');

    Route::get('/releases', [ReleaseItemController::class, 'index'])->name('releases.index');
    Route::get('/releases/slack.txt', [ReleaseItemController::class, 'slack'])->name('releases.slack');
    Route::post('/releases', [ReleaseItemController::class, 'store'])->name('releases.store');
    Route::patch('/releases/{releaseItem}', [ReleaseItemController::class, 'update'])->name('releases.update');
    Route::delete('/releases/{releaseItem}', [ReleaseItemController::class, 'destroy'])->name('releases.destroy');
    Route::get('/boards/{board}', [BoardController::class, 'show'])->name('boards.show');
    Route::get('/boards/{board}/quick', [QuickAddController::class, 'show'])->name('boards.quick');
    Route::get('/boards/{board}/export.md', [BoardExportController::class, 'show'])->name('boards.export');
    Route::get('/boards/{board}/action-items.slack.txt', [BoardExportController::class, 'slack'])->name('boards.export.slack');
    Route::post('/boards/{board}/archive', [BoardArchiveController::class, 'store'])->name('boards.archive');
    Route::delete('/boards/{board}/archive', [BoardArchiveController::class, 'destroy'])->name('boards.unarchive');
    Route::patch('/boards/{board}/settings', [BoardSettingsController::class, 'update'])->name('boards.settings');

    Route::post('/boards/{board}/facilitator', [FacilitatorController::class, 'claim'])->name('facilitator.claim');
    Route::put('/boards/{board}/facilitator', [FacilitatorController::class, 'handOver'])->name('facilitator.hand-over');
    Route::post('/boards/{board}/facilitator/heartbeat', [FacilitatorController::class, 'heartbeat'])->name('facilitator.heartbeat');

    Route::put('/boards/{board}/phase', [PhaseController::class, 'update'])->name('phase.update');
    Route::put('/boards/{board}/timer', [TimerController::class, 'update'])->name('timer.update');
    Route::delete('/boards/{board}/timer', [TimerController::class, 'destroy'])->name('timer.destroy');

    Route::post('/boards/{board}/clusters', [ClusterController::class, 'store'])->name('clusters.store');
    Route::patch('/clusters/{cluster}', [ClusterController::class, 'update'])->name('clusters.update');
    Route::delete('/clusters/{cluster}', [ClusterController::class, 'destroy'])->name('clusters.destroy');

    Route::post('/boards/{board}/votes', [VoteController::class, 'store'])->name('votes.store');
    Route::delete('/boards/{board}/votes', [VoteController::class, 'destroy'])->name('votes.destroy');

    Route::put('/boards/{board}/discussed', [DiscussedTopicController::class, 'update'])->name('discussed.update');
    Route::put('/boards/{board}/topic-outcomes', [TopicOutcomeController::class, 'update'])->name('topic-outcomes.update');
    Route::post('/boards/{board}/action-items', [ActionItemController::class, 'store'])->name('action-items.store');
    Route::patch('/action-items/{actionItem}', [ActionItemController::class, 'update'])->name('action-items.update');
    Route::delete('/action-items/{actionItem}', [ActionItemController::class, 'destroy'])->name('action-items.destroy');

    Route::post('/boards/{board}/zones', [ZoneController::class, 'store'])->name('zones.store');
    Route::patch('/zones/{zone}', [ZoneController::class, 'update'])->name('zones.update');
    Route::delete('/zones/{zone}', [ZoneController::class, 'destroy'])->name('zones.destroy');

    Route::post('/boards/{board}/cards', [CardController::class, 'store'])->name('cards.store');
    Route::patch('/cards/{card}', [CardController::class, 'update'])->name('cards.update');
    Route::put('/cards/{card}/position', [CardController::class, 'move'])->name('cards.move');
    Route::delete('/cards/{card}', [CardController::class, 'destroy'])->name('cards.destroy');

    Route::post('/cards/{card}/lock', [CardLockController::class, 'store'])->name('cards.lock');
    Route::delete('/cards/{card}/lock', [CardLockController::class, 'destroy'])->name('cards.unlock');
});
