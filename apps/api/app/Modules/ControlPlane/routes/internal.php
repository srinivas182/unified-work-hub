<?php

declare(strict_types=1);

use App\Modules\ControlPlane\Http\Controllers\CustomHostnameController;
use App\Modules\ControlPlane\Http\Controllers\DirectoryController;
use Illuminate\Support\Facades\Route;

Route::put('directory/groups/{group}', [DirectoryController::class, 'syncGroup'])->whereUuid('group')->name('directory.groups.sync');
Route::put('directory/groups/{group}/usage', [DirectoryController::class, 'syncUsage'])->whereUuid('group')->name('directory.usage.sync');
Route::put('directory/groups/{group}/live', [DirectoryController::class, 'syncLive'])->whereUuid('group')->name('directory.live.sync');
Route::put('directory/groups/{group}/people', [DirectoryController::class, 'syncPeople'])->whereUuid('group')->name('directory.people.sync');

Route::post('custom-hostnames', [CustomHostnameController::class, 'store'])->name('custom-hostnames.store');
Route::get('custom-hostnames/{host}', [CustomHostnameController::class, 'show'])->name('custom-hostnames.show');
Route::delete('custom-hostnames/{host}', [CustomHostnameController::class, 'destroy'])->name('custom-hostnames.destroy');
