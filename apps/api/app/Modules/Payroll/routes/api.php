<?php

declare(strict_types=1);

use App\Modules\Payroll\Http\Controllers\PayrollController;
use App\Modules\Payroll\Http\Controllers\PayRunController;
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
    Route::post('payroll/employees/{employee}/bank/approve', [PayrollController::class, 'approveBank'])->whereUuid('employee')->middleware('recent-auth')->name('payroll.employees.bank.approve');
    Route::post('payroll/employees/{employee}/bank/decline', [PayrollController::class, 'declineBank'])->whereUuid('employee')->name('payroll.employees.bank.decline');
    Route::post('payroll/employees/{employee}/preview', [PayrollController::class, 'preview'])->whereUuid('employee')->name('payroll.employees.preview');
    Route::put('payroll/employees/{employee}/items', [PayrollController::class, 'setItems'])->whereUuid('employee')->name('payroll.employees.items');
    Route::get('payroll/runs', [PayRunController::class, 'index'])->name('payroll.runs.index');
    Route::post('payroll/runs', [PayRunController::class, 'store'])->middleware('throttle:jobs')->name('payroll.runs.store');
    Route::get('payroll/runs/{run}', [PayRunController::class, 'show'])->whereUuid('run')->name('payroll.runs.show');
    Route::post('payroll/runs/{run}/refresh', [PayRunController::class, 'refresh'])->whereUuid('run')->name('payroll.runs.refresh');
    Route::post('payroll/runs/{run}/finalise', [PayRunController::class, 'finalise'])->whereUuid('run')->middleware('recent-auth')->name('payroll.runs.finalise');
    Route::post('payroll/runs/{run}/undo', [PayRunController::class, 'undo'])->whereUuid('run')->middleware('recent-auth')->name('payroll.runs.undo');
    Route::post('payroll/runs/{run}/approval', [PayRunController::class, 'askApproval'])->whereUuid('run')->name('payroll.runs.approval');
    Route::delete('payroll/runs/{run}/approval', [PayRunController::class, 'withdrawApproval'])->whereUuid('run')->name('payroll.runs.approval.withdraw');
    Route::delete('payroll/runs/{run}', [PayRunController::class, 'destroy'])->whereUuid('run')->name('payroll.runs.destroy');
    Route::put('payroll/payslips/{line}', [PayRunController::class, 'updateLine'])->whereUuid('line')->name('payroll.payslips.update');
    Route::get('payroll/runs/{run}/bank-file', [PayRunController::class, 'bankSummary'])->whereUuid('run')->name('payroll.runs.bank-summary');
    Route::get('payroll/runs/{run}/bank-file.csv', [PayRunController::class, 'bankFile'])->whereUuid('run')->middleware('throttle:20,1')->name('payroll.runs.bank-file');
    Route::get('payroll/emp201', [PayRunController::class, 'emp201'])->name('payroll.emp201.index');
    Route::put('payroll/emp201/{period}', [PayRunController::class, 'emp201Submitted'])->name('payroll.emp201.submitted');
    Route::get('payroll/emp501', [PayRunController::class, 'emp501'])->name('payroll.emp501.index');
    Route::get('payroll/emp501/file', [PayRunController::class, 'emp501File'])->middleware('throttle:20,1')->name('payroll.emp501.file');
    Route::get('payroll/my-tax-certificates', [PayRunController::class, 'myCertificates'])->name('payroll.certificates.mine');
    Route::get('payroll/tax-certificates/{employee}/{year}', [PayRunController::class, 'certificatePdf'])->whereUuid('employee')->whereNumber('year')->middleware('throttle:60,1')
        ->name('payroll.certificates.pdf');
    Route::get('payroll/my-payslips', [PayRunController::class, 'mine'])->name('payroll.payslips.mine');
    Route::get('payroll/payslips/{line}', [PayRunController::class, 'payslip'])->whereUuid('line')->name('payroll.payslips.show');
    Route::get('payroll/payslips/{line}/pdf', [PayRunController::class, 'pdf'])->whereUuid('line')->middleware('throttle:60,1')->name('payroll.payslips.pdf');
});
