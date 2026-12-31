<?php

declare(strict_types=1);

namespace App\Modules\Inbox\Http\Controllers;

use App\Modules\Inbox\Http\Presenters\InboxPresenter;
use App\Modules\Inbox\MailProviders\MailProviders;
use App\Modules\Inbox\Models\Mailbox;
use App\Modules\Inbox\Permissions;
use App\Modules\Inbox\Services\InboxAccess;
use App\Modules\Inbox\Services\MailboxConnections;
use App\Modules\Inbox\Services\Mailboxes;
use App\Modules\Inbox\Services\WhatsAppTemplates;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

/** Setting up shared inboxes: forwarding addresses and connected mailboxes. */
final readonly class MailboxController
{
    /**
     * Mailboxes the person can see (`?manage=1`: those they can set up),
     * and which providers can be connected.
     *
     * @response array{data: list<array<string, mixed>>, providers: array<string, bool>}
     */
    public function index(Request $request, Mailboxes $mailboxes, MailProviders $providers, InboxPresenter $presenter): JsonResponse
    {
        $list = $mailboxes->list($request->boolean('manage') ? Permissions::MANAGE : Permissions::VIEW);

        return response()->json([
            'data' => $list->map(fn (Mailbox $m): array => $presenter->mailbox($m))->values()->all(),
            'providers' => $providers->available(),
            'spam_keep_days' => (int) config('uwh.inbox.spam_keep_days'), // Possible spam is deleted after this (57H)
        ]);
    }

    /**
     * Add a forwarding address. Point an existing address (e.g.
     * info@yourcompany.co.za) at it with a forwarding rule.
     */
    public function store(Request $request, Mailboxes $mailboxes, InboxPresenter $presenter): JsonResponse
    {
        $data = $request->validate([
            'company_id' => ['present', 'nullable', 'uuid'],
            'name' => ['required', 'string', 'max:80'],
            'public_address' => ['nullable', 'email:rfc', 'max:254'],
            // Sprint 57D: a word for the address, e.g. "support" → ekasi-it-solutions-support@in.…
            'label' => ['nullable', 'string', 'max:30', 'regex:/^[A-Za-z0-9 -]+$/'],
        ]);
        $mailbox = $mailboxes->createForwarding($data['company_id'], $data['name'], $data['public_address'] ?? null, $data['label'] ?? null);

        return response()->json(['data' => $presenter->mailbox($mailbox)], 201);
    }

    /**
     * Start connecting a Microsoft 365 or Google mailbox. Send the browser to
     * the returned address; it comes back to the inbox settings page.
     *
     * @response array{url: string}
     */
    public function connect(Request $request, MailboxConnections $connections): JsonResponse
    {
        $data = $request->validate([
            'provider' => ['required', 'in:microsoft,google'],
            'company_id' => ['present', 'nullable', 'uuid'],
            'name' => ['required', 'string', 'max:80'],
        ]);

        return response()->json(['url' => $connections->start($data['provider'], $data['company_id'], $data['name'])]);
    }

    /**
     * Connect a WhatsApp Business number (Cloud API). From Meta Business
     * Manager: the phone number id, the WhatsApp Business Account id and a
     * permanent (system user) access token.
     */
    /**
     * Connects any email account with IMAP and SMTP (website hosts, Gmail or
     * Yahoo with an app password). Both servers are signed in to first.
     */
    public function connectImap(Request $request, Mailboxes $mailboxes, InboxPresenter $presenter): JsonResponse
    {
        $data = $request->validate([
            'company_id' => ['present', 'nullable', 'uuid'],
            'values' => ['required', 'array'],
            'values.name' => ['required', 'string', 'max:80'],
            'values.address' => ['required', 'email:strict', 'max:200'],
            'values.password' => ['required', 'string', 'max:500'],
            'values.imap_host' => ['required', 'string', 'max:253'],
            'values.imap_port' => ['required', 'in:993,143'],
            'values.smtp_host' => ['required', 'string', 'max:253'],
            'values.smtp_port' => ['required', 'in:465,587'],
        ]);
        $v = (array) $data['values'];
        $mailbox = $mailboxes->connectImap(isset($data['company_id']) ? (string) $data['company_id'] : null, [
            'name' => (string) $v['name'], 'address' => (string) $v['address'], 'password' => (string) $v['password'],
            'imap_host' => trim((string) $v['imap_host']), 'imap_port' => (int) $v['imap_port'],
            'smtp_host' => trim((string) $v['smtp_host']), 'smtp_port' => (int) $v['smtp_port'],
        ]);

        return response()->json(['data' => $presenter->mailbox($mailbox)], 201);
    }

    public function connectWhatsApp(Request $request, Mailboxes $mailboxes, InboxPresenter $presenter): JsonResponse
    {
        $data = $request->validate([
            'company_id' => ['present', 'nullable', 'uuid'],
            'name' => ['required', 'string', 'max:80'],
            'phone_number_id' => ['required', 'string', 'regex:/^\d{5,30}$/'],
            'account_id' => ['required', 'string', 'regex:/^\d{5,30}$/'],
            'access_token' => ['required', 'string', 'min:20', 'max:1000'],
        ]);
        $mailbox = $mailboxes->connectWhatsApp($data['company_id'], $data['name'], $data['phone_number_id'], $data['account_id'], $data['access_token']);

        return response()->json(['data' => $presenter->mailbox($mailbox)], 201);
    }

    /**
     * Approved WhatsApp templates for a number (for messages after the
     * 24-hour window, and job updates).
     *
     * @response array{data: list<array{name: string, language: string, category: string, body: string, variables: int}>}
     */
    public function templates(string $mailbox, InboxAccess $access, WhatsAppTemplates $templates): JsonResponse
    {
        return response()->json(['data' => $templates->for($access->mailbox($mailbox, Permissions::REPLY))]);
    }

    /**
     * Tell WhatsApp clients when their job moves on, with an approved
     * template ({{1}} = job number, {{2}} = status). `when`: done or every.
     * Send null to switch off.
     */
    public function jobUpdates(Request $request, string $mailbox, Mailboxes $mailboxes, InboxAccess $access, InboxPresenter $presenter): JsonResponse
    {
        $data = $request->validate([
            'job_updates' => ['present', 'nullable', 'array'],
            'job_updates.template' => ['required_with:job_updates', 'string', 'max:512'],
            'job_updates.language' => ['required_with:job_updates', 'string', 'max:15'],
            'job_updates.when' => ['required_with:job_updates', 'in:done,every'],
        ]);
        $updates = $data['job_updates'] === null ? null : [
            'template' => (string) $data['job_updates']['template'],
            'language' => (string) $data['job_updates']['language'],
            'when' => (string) $data['job_updates']['when'],
        ];

        return response()->json(['data' => $presenter->mailbox($mailboxes->setJobUpdates($access->mailbox($mailbox), $updates))]);
    }

    /** Microsoft and Google return here (shared app address); bounces to the workspace. */
    public function relay(Request $request): RedirectResponse|Response
    {
        $target = MailboxConnections::relayTarget((string) $request->query('state', ''), $request->query());

        return $target !== null ? redirect()->away($target) : response('This link is not valid. Start connecting the mailbox again.', 400);
    }

    /** Finishes connecting a mailbox in the workspace, then shows the settings page. */
    public function callback(Request $request, MailboxConnections $connections): RedirectResponse
    {
        $code = $request->query('code');
        $error = $request->query('error');

        return redirect()->away($connections->finish(
            (string) $request->query('state', ''),
            is_string($code) ? $code : null,
            is_string($error) ? $error : null,
        ));
    }

    public function update(Request $request, string $mailbox, Mailboxes $mailboxes, InboxAccess $access, InboxPresenter $presenter): JsonResponse
    {
        $data = $request->validate([
            'name' => ['sometimes', 'string', 'max:80'],
            'public_address' => ['sometimes', 'nullable', 'email:rfc', 'max:254'],
            'paused' => ['sometimes', 'boolean'],
        ]);
        $model = $mailboxes->update(
            $access->mailbox($mailbox),
            $data['name'] ?? null,
            array_key_exists('public_address', $data),
            $data['public_address'] ?? null,
            isset($data['paused']) ? (bool) $data['paused'] : null,
        );

        return response()->json(['data' => $presenter->mailbox($model)]);
    }

    /** Stop receiving email here. Conversations so far stay in the inbox. */
    public function destroy(string $mailbox, Mailboxes $mailboxes, InboxAccess $access): Response
    {
        $mailboxes->disconnect($access->mailbox($mailbox));

        return response()->noContent();
    }

    /** Sprint 57G: a new address for a forwarding mailbox; the old one stops working. */
    public function newAddress(Request $request, string $mailbox, Mailboxes $mailboxes, InboxAccess $access, InboxPresenter $presenter): JsonResponse
    {
        $data = $request->validate(['hard_to_guess' => ['sometimes', 'boolean']]);

        return response()->json(['data' => $presenter->mailbox($mailboxes->newAddress($access->mailbox($mailbox), (bool) ($data['hard_to_guess'] ?? false)))]);
    }
}
