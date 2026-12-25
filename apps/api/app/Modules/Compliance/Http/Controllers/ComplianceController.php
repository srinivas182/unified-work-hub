<?php

declare(strict_types=1);

namespace App\Modules\Compliance\Http\Controllers;

use App\Modules\Compliance\Services\Checks;
use App\Modules\Compliance\Services\Popia;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Validation\Rule;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** Compliance checks and certificates (Sprint 44A, ADR-0124). */
final readonly class ComplianceController
{
    public function __construct(private Checks $checks, private Popia $popia) {}

    public function overview(Request $request): JsonResponse
    {
        return response()->json(['data' => $this->checks->overview($this->company($request))]);
    }

    public function library(): JsonResponse
    {
        return response()->json(['data' => $this->checks->library()]);
    }

    public function checklists(Request $request): JsonResponse
    {
        return response()->json(['data' => $this->checks->checklists($this->company($request))]);
    }

    public function storeChecklist(Request $request): JsonResponse
    {
        $d = $request->validate(['company_id' => ['required', 'uuid'], ...$this->checklistRules()]);

        return response()->json(['data' => $this->checks->saveChecklist((string) $d['company_id'], null, $d)], 201);
    }

    public function updateChecklist(Request $request, string $checklist): JsonResponse
    {
        $d = $request->validate(['company_id' => ['required', 'uuid'], ...$this->checklistRules()]);

        return response()->json(['data' => $this->checks->saveChecklist((string) $d['company_id'], $checklist, $d)]);
    }

    public function due(Request $request): JsonResponse
    {
        return response()->json(['data' => $this->checks->due($this->company($request))]);
    }

    public function photo(Request $request): JsonResponse
    {
        $request->validate(['company_id' => ['required', 'uuid'], 'file' => ['required', 'file', 'max:10240']]);
        $file = $request->file('file');

        return response()->json(['data' => $this->checks->photo((string) $request->input('company_id'), $file instanceof UploadedFile ? $file : throw new \LogicException('No file.'))], 201);
    }

    public function submit(Request $request, string $checklist): JsonResponse
    {
        $d = $request->validate(['answers' => ['required', 'array', 'max:40'], 'answers.*' => ['array'], 'answers.*.note' => ['nullable', 'string', 'max:500'],
            'answers.*.photo' => ['nullable', 'string', 'max:60'], 'client_ref' => ['nullable', 'string', 'max:64']]);

        $answers = [];
        foreach ((array) $request->input('answers', []) as $key => $a) {
            if (is_string($key) && is_array($a)) {
                $answers[$key] = ['answer' => $a['answer'] ?? null, 'note' => is_string($a['note'] ?? null) ? $a['note'] : null, 'photo' => is_string($a['photo'] ?? null) ? $a['photo'] : null];
            }
        }

        return response()->json(['data' => $this->checks->submit($checklist, $answers, isset($d['client_ref']) ? (string) $d['client_ref'] : null)], 201);
    }

    public function runs(Request $request): JsonResponse
    {
        $d = $request->validate(['company_id' => ['required', 'uuid'], 'checklist_id' => ['nullable', 'uuid']]);

        return response()->json(['data' => $this->checks->runs((string) $d['company_id'], isset($d['checklist_id']) ? (string) $d['checklist_id'] : null)]);
    }

    public function run(string $run): JsonResponse
    {
        return response()->json(['data' => $this->checks->run($run)]);
    }

    public function certificates(Request $request): JsonResponse
    {
        return response()->json(['data' => $this->checks->certificates($this->company($request))]);
    }

    public function storeCertificate(Request $request): JsonResponse
    {
        $d = $request->validate(['company_id' => ['required', 'uuid'], ...$this->certificateRules()]);

        return response()->json(['data' => $this->checks->saveCertificate((string) $d['company_id'], null, $d)], 201);
    }

    public function updateCertificate(Request $request, string $certificate): JsonResponse
    {
        $d = $request->validate(['company_id' => ['required', 'uuid'], ...$this->certificateRules()]);

        return response()->json(['data' => $this->checks->saveCertificate((string) $d['company_id'], $certificate, $d)]);
    }

    public function attach(Request $request, string $certificate): JsonResponse
    {
        $request->validate(['file' => ['required', 'file', 'max:20480']]);
        $file = $request->file('file');

        return response()->json(['data' => $this->checks->attach($certificate, $file instanceof UploadedFile ? $file : throw new \LogicException('No file.'))]);
    }

    public function file(Request $request): StreamedResponse
    {
        $path = $this->checks->filePath((string) $request->query('p', ''), (string) $request->attributes->get('uwh.group_id'));

        return $this->checks->disk()->download($path, basename($path), ['Content-Type' => 'application/octet-stream', 'X-Content-Type-Options' => 'nosniff', 'Cache-Control' => 'private, max-age=1800']);
    }

    public function popia(Request $request): JsonResponse
    {
        return response()->json(['data' => $this->popia->overview($this->company($request))]);
    }

    public function popiaProfile(Request $request): JsonResponse
    {
        $d = $request->validate(['company_id' => ['required', 'uuid'], 'officer_id' => ['sometimes', 'nullable', 'uuid'], 'deputy_ids' => ['sometimes', 'array', 'max:5'], 'deputy_ids.*' => ['uuid'],
            'registered_on' => ['sometimes', 'nullable', 'date_format:Y-m-d'], 'registration_ref' => ['sometimes', 'nullable', 'string', 'max:60'],
            'paia_manual_on' => ['sometimes', 'nullable', 'date_format:Y-m-d'], 'paia_manual_url' => ['sometimes', 'nullable', 'url:https', 'max:300']]);

        return response()->json(['data' => $this->popia->saveProfile((string) $d['company_id'], $d)]);
    }

    public function register(Request $request): JsonResponse
    {
        return response()->json(['data' => $this->popia->register($this->company($request))]);
    }

    public function storeActivity(Request $request): JsonResponse
    {
        $d = $request->validate(['company_id' => ['required', 'uuid'], ...$this->activityRules()]);

        return response()->json(['data' => $this->popia->saveActivity((string) $d['company_id'], null, $d)], 201);
    }

    public function updateActivity(Request $request, string $activity): JsonResponse
    {
        $d = $request->validate(['company_id' => ['required', 'uuid'], ...$this->activityRules()]);

        return response()->json(['data' => $this->popia->saveActivity((string) $d['company_id'], $activity, $d)]);
    }

    public function requests(Request $request): JsonResponse
    {
        return response()->json(['data' => $this->popia->requests($this->company($request))]);
    }

    public function storeRequest(Request $request): JsonResponse
    {
        $d = $request->validate(['company_id' => ['required', 'uuid'], 'kind' => ['required', 'string'], 'requester' => ['required', 'string', 'max:160'],
            'contact' => ['nullable', 'string', 'max:160'], 'details' => ['nullable', 'string', 'max:4000'], 'received_on' => ['required', 'date_format:Y-m-d']]);

        return response()->json(['data' => $this->popia->addRequest((string) $d['company_id'], $d)], 201);
    }

    public function extendRequest(Request $request, string $popiaRequest): JsonResponse
    {
        $d = $request->validate(['reason' => ['required', 'string', 'min:5', 'max:300']]);

        return response()->json(['data' => $this->popia->extend($popiaRequest, (string) $d['reason'])]);
    }

    public function closeRequest(Request $request, string $popiaRequest): JsonResponse
    {
        $d = $request->validate(['status' => ['required', Rule::in(['done', 'refused'])], 'outcome' => ['required', 'string', 'min:3', 'max:4000']]);

        return response()->json(['data' => $this->popia->close($popiaRequest, (string) $d['status'], (string) $d['outcome'])]);
    }

    public function breaches(Request $request): JsonResponse
    {
        return response()->json(['data' => $this->popia->breaches($this->company($request))]);
    }

    public function storeBreach(Request $request): JsonResponse
    {
        $d = $request->validate(['company_id' => ['required', 'uuid'], 'found_at' => ['nullable', 'date'], 'what_happened' => ['required', 'string', 'max:4000'],
            'kinds' => ['nullable', 'array'], 'kinds.*' => ['string'], 'people_affected' => ['nullable', 'integer', 'min:0'], 'contained' => ['nullable', 'string', 'max:4000']]);

        return response()->json(['data' => $this->popia->addBreach((string) $d['company_id'], $d)], 201);
    }

    public function updateBreach(Request $request, string $breach): JsonResponse
    {
        $d = $request->validate(['regulator' => ['sometimes', 'boolean'], 'regulator_ref' => ['nullable', 'string', 'max:60'], 'people_told' => ['sometimes', 'boolean'],
            'people_told_how' => ['nullable', 'string', 'max:160'], 'contained' => ['sometimes', 'nullable', 'string', 'max:4000']]);

        return response()->json(['data' => $this->popia->updateBreach($breach, $d)]);
    }

    /** @return array<string, list<mixed>> */
    private function activityRules(): array
    {
        return ['from' => ['sometimes', 'string', 'max:20'], 'name' => ['sometimes', 'string', 'max:120'], 'purpose' => ['sometimes', 'string', 'max:300'], 'people' => ['sometimes', 'string', 'max:160'],
            'kinds' => ['sometimes', 'array'], 'kinds.*' => ['string'], 'basis' => ['sometimes', 'string'], 'shared_with' => ['sometimes', 'nullable', 'string', 'max:300'],
            'outside_sa' => ['sometimes', 'nullable', 'string', 'max:160'], 'kept_for' => ['sometimes', 'nullable', 'string', 'max:160'], 'safeguards' => ['sometimes', 'nullable', 'string', 'max:300'],
            'owner_id' => ['sometimes', 'nullable', 'uuid'], 'reviewed_on' => ['sometimes', 'nullable', 'date_format:Y-m-d']];
    }

    private function company(Request $request): string
    {
        return (string) $request->validate(['company_id' => ['required', 'uuid']])['company_id'];
    }

    /** @return array<string, list<mixed>> */
    private function checklistRules(): array
    {
        return ['from' => ['sometimes', 'string', 'max:40'], 'name' => ['sometimes', 'string', 'max:120'], 'place' => ['sometimes', 'nullable', 'string', 'max:80'],
            'every' => ['sometimes', 'string'], 'items' => ['sometimes', 'array', 'max:40'], 'assignee_id' => ['sometimes', 'nullable', 'uuid'], 'owner_id' => ['sometimes', 'nullable', 'uuid'],
            'active' => ['sometimes', 'boolean'], 'starts_on' => ['sometimes', 'date_format:Y-m-d']];
    }

    /** @return array<string, list<mixed>> */
    private function certificateRules(): array
    {
        return ['name' => ['sometimes', 'nullable', 'string', 'max:120'], 'kind' => ['sometimes', 'string', 'max:24'], 'reference' => ['sometimes', 'nullable', 'string', 'max:80'],
            'issued_by' => ['sometimes', 'nullable', 'string', 'max:120'], 'issued_on' => ['sometimes', 'nullable', 'date_format:Y-m-d'], 'expires_on' => ['sometimes', 'nullable', 'date_format:Y-m-d'],
            'alert_days' => ['sometimes', 'integer'], 'owner_id' => ['sometimes', 'nullable', 'uuid']];
    }
}
