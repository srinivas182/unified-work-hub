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
        ]);
        $mailbox = $mailboxes->createForwarding($data['company_id'], $data['name'], $data['public_address'] ?? null);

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
}
