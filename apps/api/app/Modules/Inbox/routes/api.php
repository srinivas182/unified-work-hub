<?php

declare(strict_types=1);

use App\Modules\Inbox\Http\Controllers\BlockedSenderController;
use App\Modules\Inbox\Http\Controllers\ConversationController;
use App\Modules\Inbox\Http\Controllers\MailboxController;
use App\Modules\Inbox\Http\Controllers\SavedReplyController;
use App\Modules\Inbox\Http\Controllers\WhatsAppWebhookController;
use Illuminate\Support\Facades\Route;

// Microsoft and Google return to one shared address; it only bounces to the workspace.
Route::get('inbox/oauth/relay', [MailboxController::class, 'relay'])->middleware('throttle:30,1')->name('inbox.oauth.relay');

Route::middleware('tenant')->group(function (): void {
    // WhatsApp webhooks (Meta signs each POST; checked in the controller).
    Route::get('whatsapp/webhook', [WhatsAppWebhookController::class, 'verify'])->middleware('throttle:30,1')->name('whatsapp.webhook.verify');
    Route::post('whatsapp/webhook', [WhatsAppWebhookController::class, 'receive'])->middleware('throttle:600,1')->name('whatsapp.webhook');

    Route::get('inbox/attachments/{attachment}/download', [ConversationController::class, 'download'])
        ->whereUuid('attachment')->middleware(['signed', 'throttle:60,1'])->name('inbox.attachments.download');

    Route::middleware(['auth:sanctum', 'member'])->group(function (): void {
        Route::get('inbox/oauth/callback', [MailboxController::class, 'callback'])->middleware('throttle:30,1')->name('inbox.oauth.callback');

        Route::get('inbox/mailboxes', [MailboxController::class, 'index'])->name('inbox.mailboxes.index');
        Route::post('inbox/mailboxes', [MailboxController::class, 'store'])->middleware('throttle:20,1')->name('inbox.mailboxes.store');
        Route::post('inbox/mailboxes/connect', [MailboxController::class, 'connect'])->middleware('throttle:20,1')->name('inbox.mailboxes.connect');
        Route::post('inbox/mailboxes/imap', [MailboxController::class, 'connectImap'])->middleware('throttle:10,1')->name('inbox.mailboxes.imap');
        Route::post('inbox/mailboxes/whatsapp', [MailboxController::class, 'connectWhatsApp'])->middleware('throttle:20,1')->name('inbox.mailboxes.whatsapp');
        Route::get('inbox/mailboxes/{mailbox}/templates', [MailboxController::class, 'templates'])->whereUuid('mailbox')->name('inbox.mailboxes.templates');
        Route::put('inbox/mailboxes/{mailbox}/job-updates', [MailboxController::class, 'jobUpdates'])->whereUuid('mailbox')->name('inbox.mailboxes.job-updates');
        Route::patch('inbox/mailboxes/{mailbox}', [MailboxController::class, 'update'])->whereUuid('mailbox')->name('inbox.mailboxes.update');
        Route::post('inbox/mailboxes/{mailbox}/new-address', [MailboxController::class, 'newAddress'])->whereUuid('mailbox')->middleware('throttle:10,1')->name('inbox.mailboxes.new-address');
        Route::get('inbox/blocked-senders', [BlockedSenderController::class, 'index'])->name('inbox.blocked-senders.index');
        Route::delete('inbox/blocked-senders/{blocked}', [BlockedSenderController::class, 'destroy'])->whereUuid('blocked')->name('inbox.blocked-senders.destroy');
        Route::delete('inbox/mailboxes/{mailbox}', [MailboxController::class, 'destroy'])->whereUuid('mailbox')->name('inbox.mailboxes.destroy');

        Route::get('inbox/saved-replies', [SavedReplyController::class, 'index'])->name('inbox.saved-replies.index');
        Route::post('inbox/saved-replies', [SavedReplyController::class, 'store'])->middleware('throttle:30,1')->name('inbox.saved-replies.store');
        Route::patch('inbox/saved-replies/{reply}', [SavedReplyController::class, 'update'])->whereUuid('reply')->name('inbox.saved-replies.update');
        Route::delete('inbox/saved-replies/{reply}', [SavedReplyController::class, 'destroy'])->whereUuid('reply')->name('inbox.saved-replies.destroy');
        Route::post('inbox/saved-replies/{reply}/used', [SavedReplyController::class, 'used'])->whereUuid('reply')->middleware('throttle:120,1')->name('inbox.saved-replies.used');

        Route::get('inbox/conversations', [ConversationController::class, 'index'])->name('inbox.conversations.index');
        Route::post('inbox/conversations', [ConversationController::class, 'store'])->middleware('throttle:jobs')->name('inbox.conversations.store');
        Route::get('inbox/conversations/{conversation}', [ConversationController::class, 'show'])->whereUuid('conversation')->name('inbox.conversations.show');
        Route::patch('inbox/conversations/{conversation}', [ConversationController::class, 'update'])->whereUuid('conversation')->name('inbox.conversations.update');
        Route::post('inbox/conversations/{conversation}/messages/{message}/report-phishing', [ConversationController::class, 'reportPhishing'])->whereUuid('conversation')->whereUuid('message')->middleware('throttle:30,1')->name('inbox.messages.report-phishing');
        Route::post('inbox/conversations/{conversation}/block-sender', [ConversationController::class, 'blockSender'])->whereUuid('conversation')->middleware('throttle:30,1')->name('inbox.conversations.block-sender');
        Route::post('inbox/conversations/{conversation}/replies', [ConversationController::class, 'reply'])->whereUuid('conversation')->middleware('throttle:jobs')->name('inbox.conversations.reply');
        Route::post('inbox/conversations/{conversation}/template', [ConversationController::class, 'template'])->whereUuid('conversation')->middleware('throttle:jobs')->name('inbox.conversations.template');
        Route::post('inbox/conversations/{conversation}/job', [ConversationController::class, 'createJob'])->whereUuid('conversation')->middleware('throttle:jobs')->name('inbox.conversations.job');
        Route::get('inbox/conversations/{conversation}/lead-draft', [ConversationController::class, 'leadDraft'])->whereUuid('conversation')->middleware('throttle:ai')->name('inbox.conversations.lead-draft');
        Route::post('inbox/conversations/{conversation}/lead', [ConversationController::class, 'createLead'])->whereUuid('conversation')->name('inbox.conversations.lead');
        Route::get('inbox/attachments/{attachment}/link', [ConversationController::class, 'attachmentLink'])->whereUuid('attachment')->name('inbox.attachments.link');
    });
});
