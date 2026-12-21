<?php

declare(strict_types=1);

namespace App\Modules\Inbox\MailProviders;

use App\Modules\Inbox\Data\FetchBatch;
use App\Modules\Inbox\Data\FetchedEmail;
use App\Modules\Inbox\Models\Mailbox;

/**
 * Google Workspace / Gmail through the Gmail API. New mail: history since the
 * last sync (inbox only); each message is read as raw MIME. Replies are sent
 * into the same Gmail thread.
 */
final class GoogleMail extends OAuthMailProvider
{
    private const API = 'https://gmail.googleapis.com/gmail/v1/users/me';

    private const SCOPES = 'https://www.googleapis.com/auth/gmail.readonly https://www.googleapis.com/auth/gmail.send';

    public function key(): string
    {
        return Mailbox::KIND_GOOGLE;
    }

    public function authorizationUrl(string $state): string
    {
        return 'https://accounts.google.com/o/oauth2/v2/auth?'.http_build_query([
            'client_id' => $this->clientId(),
            'response_type' => 'code',
            'redirect_uri' => $this->redirectUri(),
            'scope' => self::SCOPES,
            'state' => $state,
            'access_type' => 'offline',
            'prompt' => 'consent select_account',
            'include_granted_scopes' => 'true',
        ]);
    }

    public function connect(string $code): array
    {
        $credentials = $this->exchange($code);
        $profile = $this->http()->withToken((string) $credentials['access_token'])->get(self::API.'/profile')->throw();

        return ['address' => strtolower((string) $profile->json('emailAddress')), 'credentials' => $credentials];
    }

    public function fetch(Mailbox $mailbox): FetchBatch
    {
        $cursor = $mailbox->sync_cursor;
        if ($cursor === null) {
            return $this->firstSync($mailbox);
        }
        [$history, $pageToken] = array_pad(explode(':', $cursor, 2), 2, null);
        $response = $this->api($mailbox)->get(self::API.'/history', array_filter([
            'startHistoryId' => $history,
            'historyTypes' => 'messageAdded',
            'labelId' => 'INBOX',
            'maxResults' => 50,
            'pageToken' => $pageToken,
        ]));
        if ($response->status() === 404) {
            return $this->firstSync($mailbox); // history too old: start again (duplicates are skipped)
        }
        $this->check($response);

        $ids = [];
        foreach ((array) $response->json('history', []) as $entry) {
            foreach ((array) ($entry['messagesAdded'] ?? []) as $added) {
                $message = $added['message'] ?? [];
                if (is_string($message['id'] ?? null) && in_array('INBOX', (array) ($message['labelIds'] ?? []), true)) {
                    $ids[$message['id']] = true;
                }
            }
        }
        $next = $response->json('nextPageToken');
        $newHistory = (string) ($response->json('historyId') ?? $history);

        return new FetchBatch(
            $this->download($mailbox, array_keys($ids)),
            is_string($next) ? "{$history}:{$next}" : $newHistory,
            is_string($next),
        );
    }

    public function send(Mailbox $mailbox, string $mime, ?string $threadKey): ?string
    {
        $response = $this->check($this->api($mailbox)->post(self::API.'/messages/send', array_filter([
            'raw' => rtrim(strtr(base64_encode($mime), '+/', '-_'), '='),
            'threadId' => $threadKey,
        ])));

        return is_string($response->json('id')) ? $response->json('id') : null;
    }

    private function firstSync(Mailbox $mailbox): FetchBatch
    {
        $history = (string) $this->check($this->api($mailbox)->get(self::API.'/profile'))->json('historyId');
        $list = $this->check($this->api($mailbox)->get(self::API.'/messages', [
            'labelIds' => 'INBOX',
            'q' => 'newer_than:'.(int) config('uwh.inbox.initial_sync_days').'d',
            'maxResults' => 50,
        ]));
        $ids = [];
        foreach ((array) $list->json('messages', []) as $message) {
            if (is_string($message['id'] ?? null)) {
                $ids[] = $message['id'];
            }
        }

        return new FetchBatch($this->download($mailbox, array_reverse($ids)), $history, false);
    }

    /**
     * @param  list<string>  $ids
     * @return list<FetchedEmail>
     */
    private function download(Mailbox $mailbox, array $ids): array
    {
        $emails = [];
        foreach ($ids as $id) {
            $message = $this->check($this->api($mailbox)->get(self::API.'/messages/'.rawurlencode($id), ['format' => 'raw']));
            $raw = base64_decode(strtr((string) $message->json('raw'), '-_', '+/'), true);
            if ($raw === false) {
                continue;
            }
            $thread = $message->json('threadId');
            $emails[] = new FetchedEmail($raw, is_string($thread) ? $thread : null, $id);
        }

        return $emails;
    }

    protected function tokenUrl(): string
    {
        return 'https://oauth2.googleapis.com/token';
    }

    protected function clientId(): string
    {
        return (string) config('uwh.inbox.google.client_id');
    }

    protected function clientSecret(): string
    {
        return (string) config('uwh.inbox.google.client_secret');
    }
}
