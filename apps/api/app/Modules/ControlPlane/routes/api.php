<?php

declare(strict_types=1);

use App\Modules\ControlPlane\Http\Controllers\WorkspaceFinderController;
use Illuminate\Support\Facades\Route;

Route::post('workspaces/find', WorkspaceFinderController::class)->middleware('throttle:workspace-finder')->name('workspaces.find');
