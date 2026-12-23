<?php

declare(strict_types=1);

use App\Modules\Property\Http\Controllers\PropertyController;
use App\Modules\Property\Http\Controllers\PublicPropertyController;
use Illuminate\Support\Facades\Route;

// The contractor's, owner's and tenant's pages (no account; the private link is the key).
Route::middleware(['tenant', 'throttle:signing'])->group(function (): void {
    Route::get('repair-links/{token}', [PublicPropertyController::class, 'contractor'])->name('property.public.repair');
    Route::post('repair-links/{token}/quote', [PublicPropertyController::class, 'quote'])->middleware('throttle:uploads')->name('property.public.quote');
    Route::post('repair-links/{token}/fixed', [PublicPropertyController::class, 'fixed'])->middleware('throttle:uploads')->name('property.public.fixed');
    Route::get('owner-links/{token}', [PublicPropertyController::class, 'owner'])->name('property.public.owner');
    Route::post('owner-links/{token}/decide', [PublicPropertyController::class, 'ownerDecide'])->name('property.public.owner-decide');
    Route::get('inspection-links/{token}', [PublicPropertyController::class, 'inspection'])->name('property.public.inspection');
    Route::post('inspection-links/{token}/sign', [PublicPropertyController::class, 'signInspection'])->name('property.public.sign');
});
Route::middleware('tenant')->group(function (): void {
    Route::get('property/photo', [PropertyController::class, 'photo'])->middleware(['signed', 'throttle:120,1'])->name('property.photo');
});

Route::middleware(['tenant', 'auth:sanctum', 'member'])->group(function (): void {
    Route::get('property/units', [PropertyController::class, 'units'])->name('property.units.index');
    Route::post('property/units', [PropertyController::class, 'addUnit'])->name('property.units.store');
    Route::get('property/units/{unit}', [PropertyController::class, 'unit'])->whereUuid('unit')->name('property.units.show');
    Route::patch('property/units/{unit}', [PropertyController::class, 'saveUnit'])->whereUuid('unit')->name('property.units.update');
    Route::delete('property/units/{unit}', [PropertyController::class, 'removeUnit'])->whereUuid('unit')->name('property.units.destroy');
    Route::post('property/units/{unit}/leases', [PropertyController::class, 'addLease'])->whereUuid('unit')->name('property.leases.store');
    Route::patch('property/units/{unit}/leases/{lease}', [PropertyController::class, 'saveLease'])->whereUuid(['unit', 'lease'])->name('property.leases.update');
    Route::post('property/leases/{lease}/end', [PropertyController::class, 'endLease'])->whereUuid('lease')->name('property.leases.end');
    Route::get('property/leases/{lease}/inspection-template', [PropertyController::class, 'inspectionTemplate'])->whereUuid('lease')->name('property.inspections.template');
    Route::post('property/leases/{lease}/inspections', [PropertyController::class, 'startInspection'])->whereUuid('lease')->name('property.inspections.store');
    Route::post('property/leases/{lease}/inspections/offline', [PropertyController::class, 'offlineInspection'])->whereUuid('lease')->middleware('throttle:uploads')->name('property.inspections.offline');
    Route::get('property/inspections/{inspection}', [PropertyController::class, 'inspection'])->whereUuid('inspection')->name('property.inspections.show');
    Route::post('property/inspections/{inspection}/save', [PropertyController::class, 'saveInspection'])->whereUuid('inspection')->middleware('throttle:uploads')->name('property.inspections.save');
    Route::post('property/inspections/{inspection}/sign', [PropertyController::class, 'signInspection'])->whereUuid('inspection')->name('property.inspections.sign');
    Route::post('property/inspections/{inspection}/tenant-sign', [PropertyController::class, 'tenantSignsHere'])->whereUuid('inspection')->name('property.inspections.tenant-sign');
    Route::get('jobs/{job}/repair', [PropertyController::class, 'repair'])->whereUuid('job')->name('property.repairs.show');
    Route::post('jobs/{job}/repair', [PropertyController::class, 'askContractor'])->whereUuid('job')->name('property.repairs.ask');
    Route::post('property/repairs/{repair}/owner-link', [PropertyController::class, 'ownerLink'])->whereUuid('repair')->name('property.repairs.owner-link');
    Route::post('property/repairs/{repair}/approve', [PropertyController::class, 'approveRepair'])->whereUuid('repair')->name('property.repairs.approve');
});
