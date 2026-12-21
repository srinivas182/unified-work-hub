<?php

declare(strict_types=1);

use App\Modules\Inbox\Http\Controllers\ConversationController;
use App\Modules\Inbox\Http\Controllers\MailboxController;
use Illuminate\Support\Facades\Route;

// Microsoft and Google return to one shared address; it only bounces to the workspace.
Route::get('inbox/oauth/relay', [MailboxController::class, 'relay'])->middleware('throttle:30,1')->name('inbox.oauth.relay');

Route::middleware('tenant')->group(function (): void {
    Route::get('inbox/attachments/{attachment}/download', [ConversationController::class, 'download'])
        ->whereUuid('attachment')->middleware(['signed', 'throttle:60,1'])->name('inbox.attachments.download');

    Route::middleware(['auth:sanctum', 'member'])->group(function (): void {
        Route::get('inbox/oauth/callback', [MailboxController::class, 'callback'])->middleware('throttle:30,1')->name('inbox.oauth.callback');

        Route::get('inbox/mailboxes', [MailboxController::class, 'index'])->name('inbox.mailboxes.index');
        Route::post('inbox/mailboxes', [MailboxController::class, 'store'])->middleware('throttle:20,1')->name('inbox.mailboxes.store');
        Route::post('inbox/mailboxes/connect', [MailboxController::class, 'connect'])->middleware('throttle:20,1')->name('inbox.mailboxes.connect');
        Route::patch('inbox/mailboxes/{mailbox}', [MailboxController::class, 'update'])->whereUuid('mailbox')->name('inbox.mailboxes.update');
        Route::delete('inbox/mailboxes/{mailbox}', [MailboxController::class, 'destroy'])->whereUuid('mailbox')->name('inbox.mailboxes.destroy');

        Route::get('inbox/conversations', [ConversationController::class, 'index'])->name('inbox.conversations.index');
        Route::get('inbox/conversations/{conversation}', [ConversationController::class, 'show'])->whereUuid('conversation')->name('inbox.conversations.show');
        Route::patch('inbox/conversations/{conversation}', [ConversationController::class, 'update'])->whereUuid('conversation')->name('inbox.conversations.update');
        Route::post('inbox/conversations/{conversation}/replies', [ConversationController::class, 'reply'])->whereUuid('conversation')->middleware('throttle:jobs')->name('inbox.conversations.reply');
        Route::post('inbox/conversations/{conversation}/job', [ConversationController::class, 'createJob'])->whereUuid('conversation')->middleware('throttle:jobs')->name('inbox.conversations.job');
        Route::get('inbox/attachments/{attachment}/link', [ConversationController::class, 'attachmentLink'])->whereUuid('attachment')->name('inbox.attachments.link');
    });
});
