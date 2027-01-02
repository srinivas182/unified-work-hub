<?php

declare(strict_types=1);

namespace App\Modules\Inbox\MailProviders;

use App\Modules\Credits\Contracts\WhatsAppCredits;
use App\Modules\Inbox\Models\Mailbox;
use App\Support\Http\ProblemException;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\RequestException;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;

/**
 * WhatsApp Business Platform, Cloud API (Meta Graph). Each WhatsApp number
 * is a mailbox: external_id = phone number id, account_id = WhatsApp
 * Business Account id, credentials = a long-lived (system user) token.
 */
final class WhatsAppCloud
{
    public function __construct(private readonly WhatsAppCredits $credits) {}

    public function configured(): bool
    {
        return (string) config('uwh.inbox.whatsapp.app_secret') !== '';
    }

    /**
     * Checks the token and number, and returns what Meta knows about it.
     *
     * @return array{display: string, name: string|null}
     */
    public function describe(string $phoneNumberId, string $token): array
    {
        $response = $this->http($token)->get($this->url($phoneNumberId), ['fields' => 'display_phone_number,verified_name']);
        if (! $response->successful()) {
            throw new ProblemException(422, 'whatsapp-refused', 'WhatsApp didn’t accept these details',
                'Check the phone number id and the access token in Meta Business Manager, then try again.');
        }

        return ['display' => (string) $response->json('display_phone_number'), 'name' => $response->json('verified_name')];
    }

    /** Sends this WhatsApp Business Account's webhooks to the workspace's own address. */
    public function subscribe(string $accountId, string $token, string $callbackUrl): bool
    {
        return $this->http($token)->asForm()->post($this->url($accountId.'/subscribed_apps'), [
            'override_callback_uri' => $callbackUrl,
            'verify_token' => (string) config('uwh.inbox.whatsapp.verify_token'),
        ])->successful();
    }

    /**
     * @param  string|null  $clientRef  our message id, echoed back on Meta's status webhooks (so a send whose answer got lost is still recognised)
     *
     * @throws MailboxNeedsReconnect
     */
    public function sendText(Mailbox $mailbox, string $to, string $body, ?string $clientRef = null): string
    {
        return $this->send($mailbox, [
            'messaging_product' => 'whatsapp',
            'recipient_type' => 'individual',
            'to' => $to,
            'type' => 'text',
            'text' => ['body' => $body, 'preview_url' => false],
        ] + ($clientRef !== null ? ['biz_opaque_callback_data' => $clientRef] : []));
    }

    /**
     * Up to three reply buttons (only inside the 24-hour window).
     *
     * @param  array<string, string>  $buttons  id => title (max 20 characters)
     *
     * @throws MailboxNeedsReconnect
     */
    public function sendButtons(Mailbox $mailbox, string $to, string $body, array $buttons): string
    {
        $replies = [];
        foreach (array_slice($buttons, 0, 3, true) as $id => $title) {
            $replies[] = ['type' => 'reply', 'reply' => ['id' => (string) $id, 'title' => mb_substr($title, 0, 20)]];
        }

        return $this->send($mailbox, [
            'messaging_product' => 'whatsapp',
            'recipient_type' => 'individual',
            'to' => $to,
            'type' => 'interactive',
            'interactive' => ['type' => 'button', 'body' => ['text' => mb_substr($body, 0, 1024)], 'action' => ['buttons' => $replies]],
        ]);
    }

    /**
     * @param  list<string>  $parameters  Body variables {{1}}, {{2}}…
     * @param  list<string>  $quickReplies  Payloads for the template's quick-reply buttons, in order
     * @param  string|null  $clientRef  our message id, echoed back on Meta's status webhooks
     *
     * @throws MailboxNeedsReconnect
     */
    public function sendTemplate(Mailbox $mailbox, string $to, string $name, string $language, array $parameters, array $quickReplies = [], ?string $clientRef = null): string
    {
        // A template costs credit; replies inside the 24-hour window are never stopped (Sprint 29D).
        $this->credits->assertCanSendTemplate($mailbox->company_id, $to);
        $template = ['name' => $name, 'language' => ['code' => $language]];
        $components = [];
        if ($parameters !== []) {
            $components[] = [
                'type' => 'body',
                'parameters' => array_map(fn (string $p): array => ['type' => 'text', 'text' => $p], $parameters),
            ];
        }
        foreach (array_values($quickReplies) as $i => $payload) {
            $components[] = ['type' => 'button', 'sub_type' => 'quick_reply', 'index' => (string) $i, 'parameters' => [['type' => 'payload', 'payload' => $payload]]];
        }
        if ($components !== []) {
            $template['components'] = $components;
        }

        return $this->send($mailbox, ['messaging_product' => 'whatsapp', 'to' => $to, 'type' => 'template', 'template' => $template]
            + ($clientRef !== null ? ['biz_opaque_callback_data' => $clientRef] : []));
    }

    /**
     * Approved templates of the number's WhatsApp Business Account.
     *
     * @return list<array{name: string, language: string, category: string, body: string, variables: int}>
     */
    public function templates(Mailbox $mailbox): array
    {
        $response = $this->check($this->http($this->token($mailbox))->get($this->url((string) $mailbox->account_id.'/message_templates'), [
            'status' => 'APPROVED',
            'fields' => 'name,language,category,components',
            'limit' => 200,
        ]));
        $list = [];
        foreach ((array) $response->json('data', []) as $t) {
            $body = '';
            foreach ((array) ($t['components'] ?? []) as $c) {
                if (($c['type'] ?? '') === 'BODY') {
                    $body = (string) ($c['text'] ?? '');
                }
            }
            preg_match_all('/\{\{(\d+)\}\}/', $body, $m);
            $list[] = [
                'name' => (string) ($t['name'] ?? ''),
                'language' => (string) ($t['language'] ?? 'en'),
                'category' => (string) ($t['category'] ?? ''),
                'body' => $body,
                'variables' => $m[1] === [] ? 0 : max(array_map('intval', $m[1])),
            ];
        }

        return $list;
    }

    /**
     * Downloads a media file (image, document, voice note) by its id.
     *
     * @return array{content: string, mime: string}|null
     */
    public function media(Mailbox $mailbox, string $mediaId): ?array
    {
        $token = $this->token($mailbox);
        $info = $this->http($token)->get($this->url($mediaId));
        $url = $info->json('url');
        // Only ever follow Meta's own media host with our token.
        if (! $info->successful() || ! is_string($url) || preg_match('#^https://([a-z0-9-]+\.)*(fbsbx|facebook|whatsapp)\.(com|net)/#', $url) !== 1) {
            return null;
        }
        $file = $this->http($token)->accept('*/*')->get($url);

        return $file->successful() ? ['content' => $file->body(), 'mime' => (string) $info->json('mime_type', 'application/octet-stream')] : null;
    }

    /** @param array<string, mixed> $payload */
    private function send(Mailbox $mailbox, array $payload): string
    {
        // Never try a send again after a timeout: Meta may have sent it already, and the client
        // would get it twice. Only a refused connection (nothing sent) or "slow down" is retried.
        $http = Http::timeout(20)->connectTimeout(5)->acceptJson()->withToken($this->token($mailbox))
            ->retry(2, 500, fn (\Throwable $e): bool => ($e instanceof ConnectionException && self::neverConnected($e))
                || ($e instanceof RequestException && $e->response->status() === 429), throw: false);
        $response = $this->check($http->post($this->url((string) $mailbox->external_id.'/messages'), $payload));

        return (string) $response->json('messages.0.id');
    }

    /** The connection never opened (DNS or refused), so nothing reached Meta. */
    public static function neverConnected(\Throwable $e): bool
    {
        $m = strtolower($e->getMessage());

        return str_contains($m, 'could not resolve') || str_contains($m, 'failed to connect') || str_contains($m, 'connection refused')
            || str_contains($m, 'curl error 6:') || str_contains($m, 'curl error 7:');
    }

    private function token(Mailbox $mailbox): string
    {
        $token = $mailbox->credentials['access_token'] ?? null;

        return is_string($token) && $token !== '' ? $token : throw new MailboxNeedsReconnect('No WhatsApp token.');
    }

    private function url(string $path): string
    {
        return 'https://graph.facebook.com/'.config('uwh.inbox.whatsapp.graph_version').'/'.ltrim($path, '/');
    }

    private function http(string $token): PendingRequest
    {
        return Http::timeout(20)->connectTimeout(5)->acceptJson()->withToken($token)
            ->retry(2, 500, fn (\Throwable $e): bool => $e instanceof ConnectionException
                || ($e instanceof RequestException && ($e->response->serverError() || $e->response->status() === 429)), throw: false);
    }

    private function check(Response $response): Response
    {
        // 190 = token expired or revoked.
        if ($response->status() === 401 || (int) $response->json('error.code') === 190) {
            throw new MailboxNeedsReconnect('WhatsApp refused the token.');
        }

        return $response->throw();
    }
}
