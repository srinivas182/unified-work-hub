<?php

declare(strict_types=1);

namespace App\Modules\Inbox\Http\Controllers;

use App\Modules\Inbox\Http\Presenters\InboxPresenter;
use App\Modules\Inbox\Services\BlockedSenders;
use App\Modules\Inbox\Services\Conversations;
use App\Modules\Inbox\Services\InboxAccess;
use App\Modules\Inbox\Services\Replies;
use App\Modules\Inbox\Services\WhatsAppTemplates;
use App\Support\Http\ProblemException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** Working the shared inbox. */
final readonly class ConversationController
{
    /**
     * Conversations, newest first. `view`: all, mine or unassigned;
     * `status`: open (default), waiting, closed or any.
     *
     * @response array{data: list<array<string, mixed>>, next_cursor: string|null}
     */
    public function index(Request $request, Conversations $conversations, InboxPresenter $presenter): JsonResponse
    {
        $filters = $request->validate([
            'view' => ['nullable', 'in:all,mine,unassigned'],
            'status' => ['nullable', 'in:open,waiting,closed,spam,any'],
            'mailbox_id' => ['nullable', 'uuid'],
            'company_id' => ['nullable', 'string', 'max:36'],
            'q' => ['nullable', 'string', 'max:100'],
            'cursor' => ['nullable', 'string', 'max:500'],
        ]);
        $page = $conversations->list($filters);

        return response()->json([
            'data' => $presenter->list($page->items()),
            'next_cursor' => $page->nextCursor()?->encode(),
        ]);
    }

    /** @response array{data: array<string, mixed>} */
    public function show(string $conversation, Conversations $conversations, InboxPresenter $presenter): JsonResponse
    {
        ['conversation' => $c, 'messages' => $messages, 'job' => $job] = $conversations->open($conversation);

        return response()->json(['data' => $presenter->detail($c, $messages, $job)]);
    }

    /** Change status, or give the email to someone (`assignee_id`, null = nobody). */
    public function update(Request $request, string $conversation, Conversations $conversations, InboxAccess $access, InboxPresenter $presenter): JsonResponse
    {
        $data = $request->validate([
            'status' => ['sometimes', 'in:open,waiting,closed,spam'],
            'assignee_id' => ['sometimes', 'nullable', 'uuid'],
        ]);
        $c = $access->conversation($conversation);
        if (array_key_exists('assignee_id', $data)) {
            $c = $conversations->assign($c, $data['assignee_id']);
        }
        if (isset($data['status'])) {
            $c = $conversations->setStatus($c, $data['status']);
        }

        return response()->json(['data' => $presenter->summary($c)]);
    }

    /**
     * Reply to the customer. Pass `seen_message_id` (the newest message on
     * screen): if something newer arrived, you get 409 `new-message` and can
     * send again with `send_anyway`.
     */
    /** A new email from the Inbox (Sprint 57D). */
    public function store(Request $request, Replies $replies): JsonResponse
    {
        $data = $request->validate([
            'mailbox_id' => ['required', 'uuid'],
            'to' => ['required', 'email:rfc', 'max:254'],
            'to_name' => ['nullable', 'string', 'max:120'],
            'subject' => ['required', 'string', 'max:300'],
            'body' => ['required', 'string', 'max:50000'],
            'cc' => ['nullable', 'array', 'max:10'],
            'cc.*' => ['email:rfc', 'max:254'],
        ]);
        $conversation = $replies->compose($data['mailbox_id'], $data['to'], $data['to_name'] ?? null, $data['subject'], $data['body'], array_values($data['cc'] ?? []));

        return response()->json(['data' => ['id' => $conversation->id]], 201);
    }

    public function reply(Request $request, string $conversation, Replies $replies, InboxAccess $access): JsonResponse
    {
        $data = $request->validate([
            'body' => ['required', 'string', 'max:50000'],
            'cc' => ['nullable', 'array', 'max:10'],
            'cc.*' => ['email:rfc', 'max:254'],
            'seen_message_id' => ['nullable', 'uuid'],
            'send_anyway' => ['boolean'],
            'status' => ['nullable', 'in:open,waiting,closed'],
        ]);
        $message = $replies->reply(
            $access->conversation($conversation),
            $data['body'],
            array_values($data['cc'] ?? []),
            $data['seen_message_id'] ?? null,
            (bool) ($data['send_anyway'] ?? false),
            $data['status'] ?? null,
        );

        return response()->json(['data' => ['id' => $message->id, 'delivery' => $message->delivery]], 201);
    }

    /**
     * WhatsApp: send an approved template, with values for its {{1}}, {{2}}…
     * Works at any time, also after the 24-hour reply window.
     */
    public function template(Request $request, string $conversation, Replies $replies, InboxAccess $access, WhatsAppTemplates $templates): JsonResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:512'],
            'language' => ['required', 'string', 'max:15'],
            'parameters' => ['nullable', 'array', 'max:10'],
            'parameters.*' => ['string', 'max:1000'],
            'status' => ['nullable', 'in:open,waiting,closed'],
        ]);
        $c = $access->conversation($conversation);
        $template = $templates->find($c, $data['name'], $data['language']);
        $parameters = array_values($data['parameters'] ?? []);
        if (count($parameters) !== $template['variables']) {
            throw new ProblemException(422, 'validation', 'Some details need fixing', "This template needs {$template['variables']} values.",
                ['errors' => ['parameters' => ["Fill in all {$template['variables']} values."]]]);
        }
        $message = $replies->template($c, $template['name'], $template['language'], $parameters, $template['body'], $data['status'] ?? null);

        return response()->json(['data' => ['id' => $message->id, 'delivery' => $message->delivery]], 201);
    }

    /**
     * Turn the email into a job, linked both ways. For the group's inbox,
     * say which company the job belongs to.
     *
     * @response array{data: array{id: string, reference: string, title: string, status_name: string, status_category: string}}
     */
    public function createJob(Request $request, string $conversation, Conversations $conversations, InboxAccess $access): JsonResponse
    {
        $data = $request->validate([
            'company_id' => ['nullable', 'uuid'],
            'title' => ['nullable', 'string', 'max:200'],
            'owner_id' => ['nullable', 'uuid'],
            'as_ticket' => ['nullable', 'boolean'],
        ]);
        $job = $conversations->createJob($access->conversation($conversation), $data['company_id'] ?? null, $data['title'] ?? null, $data['owner_id'] ?? null, (bool) ($data['as_ticket'] ?? false));

        return response()->json(['data' => $job->toArray()], 201);
    }

    /**
     * A suggested lead from this conversation: what they need, who they are,
     * and a value if they mentioned one. AI drafts; nothing is saved.
     *
     * @response array{data: array{title: string, client_name: string, value_minor: int|null, from_ai: bool, company_id: string|null}}
     */
    public function leadDraft(string $conversation, Conversations $conversations, InboxAccess $access): JsonResponse
    {
        return response()->json(['data' => $conversations->leadDraft($access->conversation($conversation))]);
    }

    /**
     * Adds the confirmed lead to the sales board (first stage), finding or
     * adding the client by their email or number.
     *
     * @response 201 array{data: array{id: string, title: string, client_id: string|null}}
     */
    public function createLead(Request $request, string $conversation, Conversations $conversations, InboxAccess $access): JsonResponse
    {
        $data = $request->validate([
            'company_id' => ['nullable', 'uuid'],
            'title' => ['required', 'string', 'min:2', 'max:160'],
            'client_name' => ['required', 'string', 'min:2', 'max:120'],
            'value_minor' => ['nullable', 'integer', 'min:0', 'max:100000000000'],
        ]);
        $deal = $conversations->createLead($access->conversation($conversation), isset($data['company_id']) ? (string) $data['company_id'] : null, [
            'title' => trim(strip_tags((string) $data['title'])), 'client_name' => trim(strip_tags((string) $data['client_name'])), 'value_minor' => (int) ($data['value_minor'] ?? 0),
        ]);

        return response()->json(['data' => $deal], 201);
    }

    /** @response array{url: string} */
    public function attachmentLink(string $attachment, Conversations $conversations): JsonResponse
    {
        return response()->json(['url' => $conversations->attachmentLink($attachment)]);
    }

    /** Signed download (the signature is the permission). */
    public function download(Request $request, string $attachment, Conversations $conversations): StreamedResponse
    {
        $model = $conversations->forDownload((string) $request->attributes->get('uwh.group_id'), $attachment)
            ?? throw new ProblemException(404, 'not-found', 'Not found', 'This file is no longer available.');
        if (in_array($model->scan_status, ['infected', 'pending'], true) || $model->path === '') {
            throw new ProblemException(404, 'not-found', 'Not found', 'This file is no longer available.');
        }

        return Storage::disk((string) config('uwh.inbox.attachments_disk'))->download($model->path, $model->name, [
            'Content-Type' => 'application/octet-stream',
            'X-Content-Type-Options' => 'nosniff',
            'Cache-Control' => 'private, no-store',
        ]);
    }

    /**
     * Report an email as phishing (Sprint 54B).
     *
     * Marks it for colleagues, closes the conversation and records who reported it.
     */
    public function reportPhishing(string $conversation, string $message, Conversations $conversations, InboxAccess $access): JsonResponse
    {
        $conversations->reportPhishing($access->conversation($conversation), $message);

        return response()->json(['status' => 'reported']);
    }

    /** Sprint 57G: blocks this conversation's sender (or their domain) and moves it to Possible spam. */
    public function blockSender(Request $request, string $conversation, BlockedSenders $blocked, InboxAccess $access): JsonResponse
    {
        $data = $request->validate(['whole_domain' => ['sometimes', 'boolean']]);
        $b = $blocked->blockFrom($access->conversation($conversation), (bool) ($data['whole_domain'] ?? false));

        return response()->json(['data' => ['id' => $b->id, 'address' => $b->address, 'company_id' => $b->company_id]], 201);
    }
}
