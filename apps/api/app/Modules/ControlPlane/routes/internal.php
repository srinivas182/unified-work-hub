<?php

declare(strict_types=1);

use App\Modules\ControlPlane\Http\Controllers\DirectoryController;
use Illuminate\Support\Facades\Route;

Route::put('directory/groups/{group}', [DirectoryController::class, 'syncGroup'])->whereUuid('group')->name('directory.groups.sync');
Route::put('directory/groups/{group}/people', [DirectoryController::class, 'syncPeople'])->whereUuid('group')->name('directory.people.sync');
