<?php

declare(strict_types=1);

namespace App\Modules\Identity\Notifications\Channels;

use App\Modules\Identity\Contracts\PushMessage;
use App\Modules\Identity\Models\PushToken;
use Illuminate\Notifications\Notification;
use Illuminate\Support\Facades\Http;

/**
 * Sends push notifications through Expo's push service (which relays to
 * Apple and Google). People without a registered phone are skipped; tokens
 * Expo reports as no longer registered are removed.
 */
final class ExpoPushChannel
{
    private const URL = 'https://exp.host/--/api/v2/push/send';

    public function send(object $notifiable, Notification $notification): void
    {
        if (! $notification instanceof PushMessage || ! method_exists($notifiable, 'getKey')) {
            return;
        }
        // People without an account (a client signing a document, sent an email on demand) have no phone to push to.
        $key = $notifiable->getKey();
        if (! is_string($key) || $key === '') {
            return;
        }
        $tokens = PushToken::query()->where('user_id', $key)->pluck('token')->all();
        if ($tokens === []) {
            return;
        }
        $push = $notification->toPush($notifiable);
        $messages = array_map(fn (string $token): array => array_filter([
            'to' => $token,
            'title' => mb_substr($push['title'], 0, 100),
            'body' => mb_substr($push['body'], 0, 200),
            'data' => $push['data'] ?? [],
            'sound' => 'default',
            'priority' => 'high',
        ], fn ($v) => $v !== []), $tokens);

        $request = Http::timeout(10)->acceptJson()->asJson();
        $accessToken = (string) config('uwh.push.expo_access_token');
        if ($accessToken !== '') {
            $request = $request->withToken($accessToken);
        }
        $response = $request->post(self::URL, $messages);
        if (! $response->successful()) {
            $response->throw(); // the queued notification retries
        }

        foreach ((array) $response->json('data', []) as $i => $ticket) {
            if (($ticket['status'] ?? '') === 'error' && ($ticket['details']['error'] ?? '') === 'DeviceNotRegistered' && isset($tokens[$i])) {
                PushToken::query()->where('token', $tokens[$i])->delete();
            }
        }
        PushToken::query()->whereIn('token', $tokens)->update(['last_used_at' => now()]);
    }
}
