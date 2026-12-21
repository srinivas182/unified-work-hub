<?php

declare(strict_types=1);

namespace App\Modules\Calendar\Http\Controllers;

use App\Modules\Calendar\CalendarProviders\CalendarProviders;
use App\Modules\Calendar\Http\Presenters\CalendarPresenter;
use App\Modules\Calendar\Services\CalendarConnections;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

/** Your own Outlook or Google calendar, synced both ways. */
final readonly class CalendarConnectionController
{
    public function __construct(private CalendarConnections $connections, private CalendarPresenter $presenter, private CalendarProviders $providers) {}

    /** @response array{connection: array<string, mixed>|null, providers: array<string, bool>} */
    public function show(): JsonResponse
    {
        return response()->json($this->presenter->connection($this->connections->mine(), $this->providers->available()));
    }

    /** @response array{url: string} */
    public function connect(Request $request): JsonResponse
    {
        $data = $request->validate(['provider' => ['required', 'in:microsoft,google']]);

        return response()->json(['url' => $this->connections->start($data['provider'])]);
    }

    public function relay(Request $request): RedirectResponse|Response
    {
        $target = CalendarConnections::relayTarget((string) $request->query('state', ''), $request->query());

        return $target !== null ? redirect()->away($target) : response('This link is not valid. Start connecting the calendar again.', 400);
    }

    public function callback(Request $request): RedirectResponse
    {
        $code = $request->query('code');
        $error = $request->query('error');

        return redirect()->away($this->connections->finish((string) $request->query('state', ''), is_string($code) ? $code : null, is_string($error) ? $error : null));
    }

    /** Put your own job deadlines in your calendar (on by default). */
    public function update(Request $request): JsonResponse
    {
        $data = $request->validate(['sync_deadlines' => ['required', 'boolean']]);
        $this->connections->setDeadlines((bool) $data['sync_deadlines']);

        return $this->show();
    }

    public function destroy(): Response
    {
        $this->connections->disconnect();

        return response()->noContent();
    }
}
