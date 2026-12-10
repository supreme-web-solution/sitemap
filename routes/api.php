<?php

use App\Http\Controllers\Agent\AgentWorkflowController;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| Agent API
|--------------------------------------------------------------------------
|
| Used by an outside agent. Every route needs an agent key issued by a platform
| admin, and only reaches the workspace that key belongs to.
*/

Route::prefix('agent')
    ->middleware(['agent.token', 'throttle:60,1'])
    ->name('agent.')
    ->group(function () {
        Route::post('lead-searches', [AgentWorkflowController::class, 'startSearch'])->name('lead-searches.store');
        Route::get('lead-searches/{leadSearch}', [AgentWorkflowController::class, 'showSearch'])->whereNumber('leadSearch')->name('lead-searches.show');
        Route::get('leads/{lead}', [AgentWorkflowController::class, 'showLead'])->whereNumber('lead')->name('leads.show');
        Route::post('leads/{lead}/audit', [AgentWorkflowController::class, 'audit'])->whereNumber('lead')->name('leads.audit');
        Route::post('leads/{lead}/generate-site', [AgentWorkflowController::class, 'generateSite'])->whereNumber('lead')->name('leads.generate-site');
        Route::post('leads/{lead}/pitch', [AgentWorkflowController::class, 'pitch'])->whereNumber('lead')->name('leads.pitch');
    });
