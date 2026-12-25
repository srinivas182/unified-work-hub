<?php

declare(strict_types=1);

use App\Modules\Compliance\Http\Controllers\ComplianceController;
use Illuminate\Support\Facades\Route;

Route::middleware('tenant')->group(function (): void {
    Route::get('compliance/file', [ComplianceController::class, 'file'])->middleware(['signed', 'throttle:120,1'])->name('compliance.file');
});

Route::middleware(['tenant', 'auth:sanctum', 'member'])->group(function (): void {
    Route::get('compliance/overview', [ComplianceController::class, 'overview'])->name('compliance.overview');
    Route::get('compliance/library', [ComplianceController::class, 'library'])->name('compliance.library');
    Route::get('compliance/checklists', [ComplianceController::class, 'checklists'])->name('compliance.checklists');
    Route::post('compliance/checklists', [ComplianceController::class, 'storeChecklist'])->name('compliance.checklists.store');
    Route::patch('compliance/checklists/{checklist}', [ComplianceController::class, 'updateChecklist'])->whereUuid('checklist')->name('compliance.checklists.update');
    Route::post('compliance/checklists/{checklist}/runs', [ComplianceController::class, 'submit'])->whereUuid('checklist')->middleware('throttle:60,1')->name('compliance.runs.store');
    Route::get('compliance/due', [ComplianceController::class, 'due'])->name('compliance.due');
    Route::post('compliance/photos', [ComplianceController::class, 'photo'])->middleware('throttle:60,1')->name('compliance.photos');
    Route::get('compliance/runs', [ComplianceController::class, 'runs'])->name('compliance.runs');
    Route::get('compliance/runs/{run}', [ComplianceController::class, 'run'])->whereUuid('run')->name('compliance.runs.show');
    Route::get('compliance/certificates', [ComplianceController::class, 'certificates'])->name('compliance.certificates');
    Route::post('compliance/certificates', [ComplianceController::class, 'storeCertificate'])->name('compliance.certificates.store');
    Route::patch('compliance/certificates/{certificate}', [ComplianceController::class, 'updateCertificate'])->whereUuid('certificate')->name('compliance.certificates.update');
    Route::get('compliance/popia', [ComplianceController::class, 'popia'])->name('compliance.popia');
    Route::put('compliance/popia', [ComplianceController::class, 'popiaProfile'])->name('compliance.popia.profile');
    Route::get('compliance/popia/register', [ComplianceController::class, 'register'])->name('compliance.popia.register');
    Route::post('compliance/popia/register', [ComplianceController::class, 'storeActivity'])->name('compliance.popia.register.store');
    Route::patch('compliance/popia/register/{activity}', [ComplianceController::class, 'updateActivity'])->whereUuid('activity')->name('compliance.popia.register.update');
    Route::get('compliance/popia/requests', [ComplianceController::class, 'requests'])->name('compliance.popia.requests');
    Route::post('compliance/popia/requests', [ComplianceController::class, 'storeRequest'])->name('compliance.popia.requests.store');
    Route::post('compliance/popia/requests/{popiaRequest}/extend', [ComplianceController::class, 'extendRequest'])->whereUuid('popiaRequest')->name('compliance.popia.requests.extend');
    Route::post('compliance/popia/requests/{popiaRequest}/close', [ComplianceController::class, 'closeRequest'])->whereUuid('popiaRequest')->name('compliance.popia.requests.close');
    Route::get('compliance/popia/breaches', [ComplianceController::class, 'breaches'])->name('compliance.popia.breaches');
    Route::post('compliance/popia/breaches', [ComplianceController::class, 'storeBreach'])->name('compliance.popia.breaches.store');
    Route::patch('compliance/popia/breaches/{breach}', [ComplianceController::class, 'updateBreach'])->whereUuid('breach')->name('compliance.popia.breaches.update');
    Route::post('compliance/certificates/{certificate}/file', [ComplianceController::class, 'attach'])->whereUuid('certificate')->middleware('throttle:30,1')->name('compliance.certificates.file');
});
