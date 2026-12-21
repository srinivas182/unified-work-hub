<?php

declare(strict_types=1);

namespace App\Modules\Identity\Http\Controllers;

use App\Modules\Identity\Models\PushToken;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

/** Register this phone for push notifications, or stop them (on sign-out). */
final readonly class PushTokenController
{
    public function store(Request $request): Response
    {
        $data = $request->validate([
            'token' => ['required', 'string', 'max:200', 'regex:/^Expo(nent)?PushToken\[[A-Za-z0-9_-]{10,}\]$/'],
            'platform' => ['required', 'in:ios,android'],
        ]);
        // A phone belongs to whoever signed in on it last.
        PushToken::query()->updateOrCreate(['token' => $data['token']], ['user_id' => (string) $request->user()?->getAuthIdentifier(), 'platform' => $data['platform']]);

        return response()->noContent();
    }

    public function destroy(Request $request): Response
    {
        $data = $request->validate(['token' => ['required', 'string', 'max:200']]);
        PushToken::query()->where('token', $data['token'])->where('user_id', (string) $request->user()?->getAuthIdentifier())->delete();

        return response()->noContent();
    }
}
