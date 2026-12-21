<?php

declare(strict_types=1);

use App\Modules\Organisation\Http\Controllers\WorkspaceController;
use Illuminate\Support\Facades\Route;

Route::middleware('tenant')->group(function (): void {
    Route::get('workspace', [WorkspaceController::class, 'show'])->name('workspace.show');
});
