<?php

declare(strict_types=1);

use App\Modules\Work\Http\Controllers\JobController;
use App\Modules\Work\Http\Controllers\JobConversationController;
use App\Modules\Work\Http\Controllers\JobImportController;
use App\Modules\Work\Http\Controllers\JobTaskController;
use App\Modules\Work\Http\Controllers\KeyDateController;
use App\Modules\Work\Http\Controllers\RecurringWorkController;
use App\Modules\Work\Http\Controllers\TimelineController;
use App\Modules\Work\Http\Controllers\WorkBetweenCompaniesController;
use App\Modules\Work\Http\Controllers\WorkSettingsController;
use Illuminate\Support\Facades\Route;

Route::middleware('tenant')->group(function (): void {
    // The signature is the permission (minted only for people who can see the file).
    Route::get('work/attachments/{attachment}/download', [JobConversationController::class, 'download'])
        ->whereUuid('attachment')->middleware(['signed', 'throttle:60,1'])->name('work.attachments.download');

    Route::middleware(['auth:sanctum', 'member'])->group(function (): void {
        Route::get('jobs', [JobController::class, 'index'])->name('jobs.index');
        Route::patch('jobs/bulk', [JobController::class, 'bulk'])->name('jobs.bulk');
        Route::get('jobs/board', [JobController::class, 'board'])->name('jobs.board');
        Route::post('jobs/import', JobImportController::class)->middleware('throttle:uploads')->name('jobs.import');
        Route::post('jobs', [JobController::class, 'store'])->middleware('throttle:jobs')->name('jobs.store');
        Route::get('jobs/{job}', [JobController::class, 'show'])->whereUuid('job')->name('jobs.show');
        Route::get('projects', [TimelineController::class, 'projects'])->name('projects.index');
        // Sprint 27A: key dates (SARS, prescription, court, filings) with reminders.
        Route::get('key-dates', [KeyDateController::class, 'upcoming'])->name('key-dates.index');
        Route::get('key-dates/sars', [KeyDateController::class, 'sars'])->name('key-dates.sars');
        Route::get('key-dates/prescription', [KeyDateController::class, 'prescription'])->name('key-dates.prescription');
        Route::patch('key-dates/{date}', [KeyDateController::class, 'update'])->whereUuid('date')->name('key-dates.update');
        Route::delete('key-dates/{date}', [KeyDateController::class, 'destroy'])->whereUuid('date')->name('key-dates.destroy');
        Route::get('jobs/{job}/key-dates', [KeyDateController::class, 'index'])->whereUuid('job')->name('jobs.key-dates.index');
        Route::post('jobs/{job}/key-dates', [KeyDateController::class, 'store'])->whereUuid('job')->middleware('throttle:jobs')->name('jobs.key-dates.store');
        Route::get('jobs/{job}/timeline', [TimelineController::class, 'show'])->whereUuid('job')->name('jobs.timeline');
        Route::post('jobs/{job}/timeline/move', [TimelineController::class, 'move'])->whereUuid('job')->middleware('throttle:120,1')->name('jobs.timeline.move');
        Route::post('jobs/{job}/waits-for', [TimelineController::class, 'link'])->whereUuid('job')->name('jobs.waits-for');
        Route::delete('job-dependencies/{dependency}', [TimelineController::class, 'unlink'])->whereUuid('dependency')->name('job-dependencies.destroy');
        Route::put('jobs/{job}/project', [TimelineController::class, 'project'])->whereUuid('job')->name('jobs.project');
        Route::post('jobs/{job}/baseline', [TimelineController::class, 'baseline'])->whereUuid('job')->name('jobs.baseline');
        Route::patch('jobs/{job}', [JobController::class, 'update'])->whereUuid('job')->name('jobs.update');
        Route::post('jobs/{job}/archive', [JobController::class, 'archive'])->whereUuid('job')->name('jobs.archive');
        Route::post('jobs/{job}/restore', [JobController::class, 'restore'])->whereUuid('job')->name('jobs.restore');
        Route::put('jobs/{job}/watch', [JobController::class, 'watch'])->whereUuid('job')->name('jobs.watch');
        Route::get('jobs/{job}/links', [WorkBetweenCompaniesController::class, 'links'])->whereUuid('job')->name('jobs.links');
        Route::post('jobs/{job}/work-orders', [WorkBetweenCompaniesController::class, 'order'])->whereUuid('job')->middleware('throttle:jobs')->name('jobs.work-orders.store');
        Route::post('jobs/{job}/transfer', [WorkBetweenCompaniesController::class, 'transfer'])->whereUuid('job')->name('jobs.transfer');

        Route::get('me/tasks', [JobTaskController::class, 'mine'])->name('tasks.mine');

        Route::get('task-templates', [RecurringWorkController::class, 'templates'])->name('task-templates.index');
        Route::post('task-templates', [RecurringWorkController::class, 'storeTemplate'])->middleware('throttle:jobs')->name('task-templates.store');
        Route::put('task-templates/{template}', [RecurringWorkController::class, 'updateTemplate'])->whereUuid('template')->name('task-templates.update');
        Route::delete('task-templates/{template}', [RecurringWorkController::class, 'destroyTemplate'])->whereUuid('template')->name('task-templates.destroy');
        Route::post('jobs/{job}/task-templates', [RecurringWorkController::class, 'apply'])->whereUuid('job')->middleware('throttle:jobs')->name('jobs.task-templates.apply');
        Route::get('recurring-jobs', [RecurringWorkController::class, 'recurring'])->name('recurring-jobs.index');
        Route::post('recurring-jobs', [RecurringWorkController::class, 'storeRecurring'])->middleware('throttle:jobs')->name('recurring-jobs.store');
        Route::put('recurring-jobs/{recurring}', [RecurringWorkController::class, 'updateRecurring'])->whereUuid('recurring')->name('recurring-jobs.update');
        Route::delete('recurring-jobs/{recurring}', [RecurringWorkController::class, 'destroyRecurring'])->whereUuid('recurring')->name('recurring-jobs.destroy');
        Route::post('jobs/{job}/tasks', [JobTaskController::class, 'store'])->whereUuid('job')->middleware('throttle:jobs')->name('jobs.tasks.store');
        Route::put('jobs/{job}/tasks/order', [JobTaskController::class, 'reorder'])->whereUuid('job')->name('jobs.tasks.reorder');
        Route::patch('job-tasks/{task}', [JobTaskController::class, 'update'])->whereUuid('task')->name('job-tasks.update');
        Route::delete('job-tasks/{task}', [JobTaskController::class, 'destroy'])->whereUuid('task')->name('job-tasks.destroy');

        Route::post('jobs/{job}/comments', [JobConversationController::class, 'comment'])->whereUuid('job')->middleware('throttle:jobs')->name('jobs.comments.store');
        Route::patch('job-comments/{comment}', [JobConversationController::class, 'editComment'])->whereUuid('comment')->name('job-comments.update');
        Route::delete('job-comments/{comment}', [JobConversationController::class, 'deleteComment'])->whereUuid('comment')->name('job-comments.destroy');
        Route::post('jobs/{job}/attachments', [JobConversationController::class, 'upload'])->whereUuid('job')->middleware('throttle:uploads')->name('jobs.attachments.store');
        Route::get('job-attachments/{attachment}/link', [JobConversationController::class, 'link'])->whereUuid('attachment')->name('job-attachments.link');
        Route::delete('job-attachments/{attachment}', [JobConversationController::class, 'deleteAttachment'])->whereUuid('attachment')->name('job-attachments.destroy');
        Route::post('jobs/{job}/guests', [JobConversationController::class, 'share'])->whereUuid('job')->middleware('throttle:invitations')->name('jobs.guests.store');
        Route::delete('jobs/{job}/guests/{user}', [JobConversationController::class, 'unshare'])->whereUuid('job')->whereUuid('user')->name('jobs.guests.destroy');

        Route::get('companies/{company}/assignable', [JobController::class, 'assignable'])->whereUuid('company')->name('companies.assignable');
        Route::get('companies/{company}/job-types', [WorkSettingsController::class, 'types'])->whereUuid('company')->name('job-types.index');
        Route::post('job-types', [WorkSettingsController::class, 'saveType'])->name('job-types.store');
        Route::put('job-types/{type}', [WorkSettingsController::class, 'saveType'])->whereUuid('type')->name('job-types.update');

        Route::get('job-views', [WorkSettingsController::class, 'views'])->name('job-views.index');
        Route::post('job-views', [WorkSettingsController::class, 'saveView'])->name('job-views.store');
        Route::put('job-views/{view}', [WorkSettingsController::class, 'saveView'])->whereUuid('view')->name('job-views.update');
        Route::delete('job-views/{view}', [WorkSettingsController::class, 'deleteView'])->whereUuid('view')->name('job-views.destroy');
    });
});
