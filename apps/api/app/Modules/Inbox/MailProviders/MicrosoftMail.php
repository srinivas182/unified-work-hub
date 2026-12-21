<?php

declare(strict_types=1);

namespace App\Modules\Inbox\MailProviders;

use App\Modules\Inbox\Data\FetchBatch;
use App\Modules\Inbox\Data\FetchedEmail;
use App\Modules\Inbox\Models\Mailbox;

/**
 * Microsoft 365 / Outlook.com through Microsoft Graph (delegated access).
 * New mail: the inbox delta query; each message is read as raw MIME.
 * Replies: sendMail with a MIME body, so threading headers are ours.
 */
final class MicrosoftMail extends OAuthMailProvider
{
    private const GRAPH = 'https://graph.microsoft.com/v1.0';

    private const SCOPES = 'offline_access openid email User.Read Mail.Read Mail.Send';

    public function key(): string
    {
        return Mailbox::KIND_MICROSOFT;
    }

    public function authorizationUrl(string $state): string
    {
        return $this->authority().'/authorize?'.http_build_query([
            'client_id' => $this->clientId(),
            'response_type' => 'code',
            'redirect_uri' => $this->redirectUri(),
            'response_mode' => 'query',
            'scope' => self::SCOPES,
            'state' => $state,
            'prompt' => 'select_account',
        ]);
    }

    public function connect(string $code): array
    {
        $credentials = $this->exchange($code);
        $me = $this->http()->withToken((string) $credentials['access_token'])->get(self::GRAPH.'/me', ['$select' => 'mail,userPrincipalName'])->throw();
        $address = $me->json('mail') ?? $me->json('userPrincipalName');

        return ['address' => strtolower((string) $address), 'credentials' => $credentials];
    }

    public function fetch(Mailbox $mailbox): FetchBatch
    {
        $url = $mailbox->sync_cursor;
        if ($url === null || ! str_starts_with($url, self::GRAPH.'/')) {
            $since = now()->subDays((int) config('uwh.inbox.initial_sync_days'))->utc()->format('Y-m-d\TH:i:s\Z');
            $url = self::GRAPH."/me/mailFolders('inbox')/messages/delta?".http_build_query([
                '$select' => 'id,conversationId',
                '$filter' => "receivedDateTime ge {$since}",
            ]);
        }
        $api = $this->api($mailbox)->withHeaders(['Prefer' => 'odata.maxpagesize=25']);
        $page = $this->check($api->get($url));

        $emails = [];
        foreach ((array) $page->json('value', []) as $item) {
            if (! is_array($item) || isset($item['@removed']) || ! is_string($item['id'] ?? null)) {
                continue;
            }
            $raw = $this->check($this->api($mailbox)->accept('*/*')->get(self::GRAPH.'/me/messages/'.rawurlencode($item['id']).'/$value'))->body();
            $emails[] = new FetchedEmail($raw, is_string($item['conversationId'] ?? null) ? $item['conversationId'] : null, $item['id']);
        }
        $next = $page->json('@odata.nextLink');

        return new FetchBatch($emails, is_string($next) ? $next : $page->json('@odata.deltaLink'), is_string($next));
    }

    public function send(Mailbox $mailbox, string $mime, ?string $threadKey): ?string
    {
        $this->check($this->api($mailbox)->withBody(base64_encode($mime), 'text/plain')->post(self::GRAPH.'/me/sendMail'));

        return null;
    }

    protected function tokenUrl(): string
    {
        return $this->authority().'/token';
    }

    protected function clientId(): string
    {
        return (string) config('uwh.inbox.microsoft.client_id');
    }

    protected function clientSecret(): string
    {
        return (string) config('uwh.inbox.microsoft.client_secret');
    }

    private function authority(): string
    {
        return 'https://login.microsoftonline.com/'.rawurlencode((string) config('uwh.inbox.microsoft.tenant', 'common')).'/oauth2/v2.0';
    }
}
