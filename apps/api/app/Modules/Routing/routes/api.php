<?php

declare(strict_types=1);

use App\Modules\Routing\Http\Controllers\RoutingController;
use App\Modules\Routing\Http\Controllers\SkillController;
use App\Modules\Routing\Http\Controllers\TriageController;
use Illuminate\Support\Facades\Route;

Route::middleware(['tenant', 'auth:sanctum', 'member'])->group(function (): void {
    Route::get('routing/rules', [RoutingController::class, 'index'])->name('routing.rules.index');
    Route::post('routing/rules', [RoutingController::class, 'store'])->name('routing.rules.store');
    Route::put('routing/rules/{rule}', [RoutingController::class, 'update'])->whereUuid('rule')->name('routing.rules.update');
    Route::post('routing/rules/{rule}/approve', [RoutingController::class, 'approve'])->whereUuid('rule')->name('routing.rules.approve');
    Route::delete('routing/rules/{rule}', [RoutingController::class, 'destroy'])->whereUuid('rule')->name('routing.rules.destroy');
    Route::put('routing/settings', [RoutingController::class, 'settings'])->name('routing.settings.update');
    Route::post('routing/test', [RoutingController::class, 'test'])->name('routing.test');

    Route::get('routing/requests', [TriageController::class, 'index'])->name('routing.requests.index');
    Route::post('routing/requests/{routed}/sort', [TriageController::class, 'sort'])->whereUuid('routed')->name('routing.requests.sort');
    Route::post('routing/requests/{routed}/dismiss', [TriageController::class, 'dismiss'])->whereUuid('routed')->name('routing.requests.dismiss');

    Route::get('companies/{company}/skills', [SkillController::class, 'index'])->whereUuid('company')->name('routing.skills.index');
    Route::put('companies/{company}/skills/{user}', [SkillController::class, 'update'])->whereUuid('company')->whereUuid('user')->name('routing.skills.update');
});
