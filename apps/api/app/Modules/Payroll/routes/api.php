<?php

declare(strict_types=1);

use App\Modules\Payroll\Http\Controllers\PayrollController;
use Illuminate\Support\Facades\Route;

Route::middleware(['tenant', 'auth:sanctum', 'member'])->group(function (): void {
    Route::get('payroll/settings', [PayrollController::class, 'settings'])->name('payroll.settings.show');
    Route::put('payroll/settings', [PayrollController::class, 'updateSettings'])->name('payroll.settings.update');
    Route::get('payroll/items', [PayrollController::class, 'items'])->name('payroll.items.index');
    Route::post('payroll/items', [PayrollController::class, 'createItem'])->name('payroll.items.store');
    Route::put('payroll/items/{item}', [PayrollController::class, 'updateItem'])->whereUuid('item')->name('payroll.items.update');
    Route::get('payroll/employees', [PayrollController::class, 'employees'])->name('payroll.employees.index');
    Route::post('payroll/employees', [PayrollController::class, 'addEmployee'])->name('payroll.employees.store');
    Route::get('payroll/employees/{employee}', [PayrollController::class, 'employee'])->whereUuid('employee')->name('payroll.employees.show');
    Route::put('payroll/employees/{employee}', [PayrollController::class, 'updateEmployee'])->whereUuid('employee')->name('payroll.employees.update');
    Route::post('payroll/employees/{employee}/preview', [PayrollController::class, 'preview'])->whereUuid('employee')->name('payroll.employees.preview');
    Route::put('payroll/employees/{employee}/items', [PayrollController::class, 'setItems'])->whereUuid('employee')->name('payroll.employees.items');
});
