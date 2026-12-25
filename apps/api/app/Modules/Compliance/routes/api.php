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
    Route::post('compliance/certificates/{certificate}/file', [ComplianceController::class, 'attach'])->whereUuid('certificate')->middleware('throttle:30,1')->name('compliance.certificates.file');
});
