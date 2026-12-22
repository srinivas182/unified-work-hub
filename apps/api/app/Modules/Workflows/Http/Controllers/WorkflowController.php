<?php

declare(strict_types=1);

namespace App\Modules\Workflows\Http\Controllers;

use App\Modules\Inbox\Contracts\InboxFiles;
use App\Modules\Organisation\Contracts\Organisations;
use App\Modules\Workflows\Http\Presenters\WorkflowPresenter;
use App\Modules\Workflows\Permissions;
use App\Modules\Workflows\Services\Drafter;
use App\Modules\Workflows\Services\Suggestions;
use App\Modules\Workflows\Services\Templates;
use App\Modules\Workflows\Services\WorkflowAccess;
use App\Modules\Workflows\Services\WorkflowQuery;
use App\Modules\Workflows\Services\Workflows;
use App\Support\Ai\AiUnavailable;
use App\Support\Ai\Transcriber;
use App\Support\Http\ProblemException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** Workflows as data: list, create (from a starter), draft, test, switch on and off, runs. */
final readonly class WorkflowController
{
    public function __construct(
        private Workflows $workflows,
        private WorkflowQuery $query,
        private WorkflowAccess $access,
        private WorkflowPresenter $presenter,
        private Suggestions $suggestions,
        private Organisations $organisations,
    ) {}

    /** @return array<string, string> */
    private function companies(): array
    {
        return $this->organisations->currentGroup()->companies ?? [];
    }

    /** @response array{data: list<array<string, mixed>>, templates: list<array{key: string, name: string, description: string}>} */
    public function index(): JsonResponse
    {
        $list = $this->query->list();
        $active = $this->query->activeVersions($list);
        $templates = [];
        foreach (Templates::all() as $key => $t) {
            $templates[] = ['key' => $key, 'name' => $t['name'], 'description' => $t['description']];
        }

        return response()->json([
            'data' => $list->map(fn ($w) => $this->presenter->summary($w, $w->active_version_id !== null ? ($active[$w->active_version_id] ?? null) : null, $this->companies()))->values(),
            'templates' => $templates,
        ]);
    }

    /** New workflow, empty or from a starter (`template`). */
    public function store(Request $request): JsonResponse
    {
        $data = $request->validate([
            'company_id' => ['nullable', 'uuid'],
            'name' => ['required', 'string', 'max:100'],
            'description' => ['nullable', 'string', 'max:500'],
            'template' => ['nullable', 'string', 'max:60'],
        ]);
        $workflow = $this->workflows->create($data['company_id'] ?? null, $data['name'], $data['description'] ?? null, $data['template'] ?? null, null);

        return response()->json(['data' => $this->presenter->detail($workflow, $this->query->versions($workflow))], 201);
    }

    /** @response array{data: array<string, mixed>} */
    public function show(string $workflow): JsonResponse
    {
        $w = $this->access->workflow($workflow);

        return response()->json(['data' => $this->presenter->detail($w, $this->query->versions($w)) + [
            'can' => [
                'manage' => $this->access->can(Permissions::MANAGE, $w->company_id),
                'publish' => $this->access->can(Permissions::PUBLISH, $w->company_id),
                'suggest' => $this->access->can(Permissions::SUGGEST, $w->company_id),
                'lock' => $this->access->can(Permissions::MANAGE, null),
            ],
        ]]);
    }

    /** Save the draft: `definition` (steps), optional new name and description. Checked before it's saved. */
    public function saveDraft(Request $request, string $workflow): JsonResponse
    {
        $data = $request->validate(['definition' => ['required', 'array'], 'definition.steps' => ['required', 'array', 'max:60'], 'name' => ['nullable', 'string', 'max:100'], 'description' => ['nullable', 'string', 'max:500']]);
        $w = $this->access->workflow($workflow);
        $this->workflows->saveDraft($w, (array) $data['definition'], $data['name'] ?? null, $data['description'] ?? null);

        return response()->json(['data' => $this->presenter->detail($w->refresh(), $this->query->versions($w))]);
    }

    /** Switch the draft on as the next version (admins). */
    public function publish(Request $request, string $workflow): JsonResponse
    {
        $data = $request->validate(['notes' => ['nullable', 'string', 'max:500']]);
        $w = $this->access->workflow($workflow);
        $this->workflows->publish($w, $data['notes'] ?? null);

        return response()->json(['data' => $this->presenter->detail($w->refresh(), $this->query->versions($w))]);
    }

    public function switch(Request $request, string $workflow): JsonResponse
    {
        $on = (bool) $request->validate(['on' => ['required', 'boolean']])['on'];
        $w = $this->access->workflow($workflow);
        $on ? $this->workflows->switchOn($w) : $this->workflows->switchOff($w);

        return response()->json(['data' => $this->presenter->detail($w->refresh(), $this->query->versions($w))]);
    }

    /**
     * Test run with a sample job (`version`: draft, active or a number). Nothing is created or sent.
     *
     * @response array{data: array{starts: bool, status: string, trace: list<array{step_id: string, type: string, outcome: string, summary: string}>}}
     */
    public function test(Request $request, string $workflow): JsonResponse
    {
        $data = $request->validate([
            'version' => ['nullable', 'string', 'max:10'],
            'company_id' => ['nullable', 'uuid'],
            'job' => ['nullable', 'array'],
            'job.title' => ['nullable', 'string', 'max:200'],
            'job.priority' => ['nullable', 'in:low,normal,high,urgent'],
            'job.status' => ['nullable', 'string', 'max:40'],
            'job.source' => ['nullable', 'string', 'max:30'],
            'job.custom' => ['nullable', 'array', 'max:30'],
            'event' => ['nullable', 'array', 'max:10'],
            'assume' => ['nullable', 'array'],
            'assume.approval' => ['nullable', 'in:approved,rejected'],
            'assume.still_open' => ['nullable', 'boolean'],
        ]);
        $w = $this->access->workflow($workflow);

        return response()->json(['data' => $this->workflows->test($w, $this->query->version($w, (string) ($data['version'] ?? 'draft')), $data)]);
    }

    /** Put an earlier version back into the draft (then test and switch on). */
    public function restore(Request $request, string $workflow): JsonResponse
    {
        $number = (int) $request->validate(['version' => ['required', 'integer', 'min:1']])['version'];
        $w = $this->access->workflow($workflow);
        $this->workflows->restore($w, $number);

        return response()->json(['data' => $this->presenter->detail($w->refresh(), $this->query->versions($w))]);
    }

    /** Staff suggest a change (`definition` and a `note`); admins are told. */
    public function suggest(Request $request, string $workflow): JsonResponse
    {
        $data = $request->validate(['definition' => ['required', 'array'], 'definition.steps' => ['required', 'array', 'max:60'], 'note' => ['required', 'string', 'max:1000']]);
        $s = $this->suggestions->suggest($this->access->workflow($workflow), (array) $data['definition'], $data['note']);

        return response()->json(['data' => $this->presenter->suggestion($s)], 201);
    }

    /** @response array{data: list<array<string, mixed>>} */
    public function suggestions(string $workflow): JsonResponse
    {
        return response()->json(['data' => $this->suggestions->forWorkflow($this->access->workflow($workflow))->map($this->presenter->suggestion(...))->values()]);
    }

    /** Accept (into the draft) or decline, with an optional reply. */
    public function decide(Request $request, string $suggestion): JsonResponse
    {
        $data = $request->validate(['accept' => ['required', 'boolean'], 'reply' => ['nullable', 'string', 'max:500']]);

        return response()->json(['data' => $this->presenter->suggestion($this->suggestions->decide($suggestion, (bool) $data['accept'], $data['reply'] ?? null))]);
    }

    /**
     * Draft a workflow from typed words; with `workflow_id`, change that workflow's draft.
     *
     * @response array{data: array<string, mixed>, transcript: string, builder_url: string}
     */
    public function draftFromText(Request $request, Drafter $drafter): JsonResponse
    {
        $data = $request->validate(['text' => ['required', 'string', 'min:10', 'max:4000'], 'company_id' => ['nullable', 'uuid'], 'workflow_id' => ['nullable', 'uuid']]);

        return $this->drafted($drafter, $data['text'], $data, 'typed words');
    }

    /** Draft from a voice note (audio up to 10 MB: webm, ogg, mp3, m4a, wav). */
    public function draftFromVoice(Request $request, Drafter $drafter, Transcriber $transcriber): JsonResponse
    {
        $data = $request->validate([
            'audio' => ['required', 'file', 'max:10240', 'mimetypes:audio/webm,audio/ogg,audio/mpeg,audio/mp4,audio/x-m4a,audio/wav,audio/x-wav,video/webm'],
            'company_id' => ['nullable', 'uuid'], 'workflow_id' => ['nullable', 'uuid'],
        ]);
        $this->guard($drafter, $transcriber);
        $file = $request->file('audio');
        $words = $transcriber->transcribe((string) $file?->get(), (string) $file?->getClientOriginalName(), (string) $file?->getMimeType());

        return $this->drafted($drafter, $words, $data, 'a voice note');
    }

    /** Draft from a WhatsApp voice note that arrived in the inbox. */
    public function draftFromInboxAudio(Request $request, Drafter $drafter, Transcriber $transcriber, InboxFiles $files): JsonResponse
    {
        $data = $request->validate(['attachment_id' => ['required', 'uuid'], 'company_id' => ['nullable', 'uuid'], 'workflow_id' => ['nullable', 'uuid']]);
        $this->guard($drafter, $transcriber);
        $audio = $files->audio($data['attachment_id']) ?? throw new ProblemException(404, 'not-found', 'Not found', 'That voice note doesn’t exist or you can’t see it.');
        $words = $transcriber->transcribe($audio['bytes'], $audio['name'], $audio['mime']);

        return $this->drafted($drafter, $words, $data, 'a WhatsApp voice note');
    }

    /** @param array<string, mixed> $data */
    private function drafted(Drafter $drafter, string $words, array $data, string $source): JsonResponse
    {
        if (! $drafter->available()) {
            throw AiUnavailable::notConfigured();
        }
        $existing = isset($data['workflow_id']) ? $this->access->workflow((string) $data['workflow_id']) : null;
        $result = $this->workflows->draftFromWords($drafter, $words, isset($data['company_id']) ? (string) $data['company_id'] : null, $existing, $source);
        $w = $result['workflow']->refresh();

        return response()->json([
            'data' => $this->presenter->detail($w, $this->query->versions($w)),
            'transcript' => $result['transcript'],
            'builder_url' => '/workflows/'.$w->id.'/builder',
        ], $existing === null ? 201 : 200);
    }

    private function guard(Drafter $drafter, Transcriber $transcriber): void
    {
        if (! $drafter->available() || ! $transcriber->available()) {
            throw AiUnavailable::notConfigured();
        }
    }

    /** @response array{data: list<array<string, mixed>>} */
    public function runs(string $workflow): JsonResponse
    {
        $runs = $this->query->runs($this->access->workflow($workflow));
        $labels = $this->query->labels($runs);

        return response()->json(['data' => $runs->map(fn ($r) => $this->presenter->run($r, $labels[$r->id]['name'] ?? null, $labels[$r->id]['number'] ?? null))->values()]);
    }

    /** @response array{data: list<array<string, mixed>>} */
    public function jobRuns(string $job): JsonResponse
    {
        $runs = $this->query->runsForJob($job);
        $labels = $this->query->labels($runs);

        return response()->json(['data' => $runs->map(fn ($r) => $this->presenter->run($r, $labels[$r->id]['name'] ?? null, $labels[$r->id]['number'] ?? null))->values()]);
    }
}
