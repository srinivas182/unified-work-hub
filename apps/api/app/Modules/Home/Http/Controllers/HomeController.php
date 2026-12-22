<?php

declare(strict_types=1);

namespace App\Modules\Home\Http\Controllers;

use App\Modules\Home\Services\Dashboards;
use App\Modules\Home\Services\PersonalPreferences;
use App\Modules\Home\Services\Preferences;
use App\Modules\Home\Services\Search;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

final readonly class HomeController
{
    public function __construct(private Dashboards $dashboards, private Search $search, private Preferences $preferences) {}

    /**
     * Your dashboard: `view` = me | team | company | group (default: the widest you may see), optional `company_id`.
     *
     * @response array{view: string, views: list<string>, company_id: string|null, companies: list<array{id: string, name: string}>}
     */
    public function dashboard(Request $request): JsonResponse
    {
        $data = $request->validate(['view' => ['nullable', 'in:me,team,company,group'], 'company_id' => ['nullable', 'uuid']]);

        return response()->json($this->dashboards->build($data['view'] ?? null, $data['company_id'] ?? null));
    }

    /**
     * Search jobs, messages and documents you can see.
     *
     * @response array{jobs: list<array<string, mixed>>, conversations: list<array<string, mixed>>, documents: list<array<string, mixed>>}
     */
    public function search(Request $request): JsonResponse
    {
        $data = $request->validate(['q' => ['required', 'string', 'min:2', 'max:100'], 'company_id' => ['nullable', 'uuid']]);

        return response()->json($this->search->run($data['q'], $data['company_id'] ?? null));
    }

    /** @response array{data: array{morning_summary: bool, channel: string, hour: int, whatsapp_ready: bool}} */
    public function preferences(): JsonResponse
    {
        return response()->json(['data' => $this->preferences->get()]);
    }

    /** Turn the weekday morning summary on or off, by WhatsApp or email, at an hour from 5 to 10. */
    public function savePreferences(Request $request): JsonResponse
    {
        $data = $request->validate(['morning_summary' => ['required', 'boolean'], 'channel' => ['required', 'in:whatsapp,email'], 'hour' => ['required', 'integer', 'between:5,10']]);

        return response()->json(['data' => $this->preferences->save((bool) $data['morning_summary'], (string) $data['channel'], (int) $data['hour'])]);
    }

    /** @response array{data: array{theme: string, language: string, tours_done: list<string>, languages: list<string>}} */
    public function personal(PersonalPreferences $preferences): JsonResponse
    {
        return response()->json(['data' => $preferences->get()]);
    }

    /** Light or dark, language, and guided tours you've finished. */
    public function savePersonal(Request $request, PersonalPreferences $preferences): JsonResponse
    {
        $data = $request->validate([
            'theme' => ['sometimes', Rule::in(PersonalPreferences::THEMES)],
            'language' => ['sometimes', Rule::in(PersonalPreferences::LANGUAGES)],
            'tours_done' => ['sometimes', 'array', 'max:10'],
            'tours_done.*' => ['string', Rule::in(PersonalPreferences::TOURS)],
        ]);

        return response()->json(['data' => $preferences->save(
            isset($data['theme']) ? (string) $data['theme'] : null,
            isset($data['language']) ? (string) $data['language'] : null,
            isset($data['tours_done']) ? array_values(array_map(strval(...), (array) $data['tours_done'])) : null,
        )]);
    }

    /** Choose the tiles on one of your dashboards, in order (an empty list puts back the defaults). */
    public function saveTiles(Request $request, PersonalPreferences $preferences): JsonResponse
    {
        $data = $request->validate([
            'view' => ['required', Rule::in(PersonalPreferences::VIEWS)],
            'tiles' => ['present', 'array', 'max:12'],
            'tiles.*' => ['string', Rule::in(PersonalPreferences::TILES)],
        ]);
        $preferences->saveTiles((string) $data['view'], array_values(array_map(strval(...), (array) $data['tiles'])));

        return response()->json(['data' => $preferences->get()]);
    }
}
