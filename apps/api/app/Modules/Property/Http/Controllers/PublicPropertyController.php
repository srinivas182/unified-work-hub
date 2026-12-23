<?php

declare(strict_types=1);

namespace App\Modules\Property\Http\Controllers;

use App\Modules\Property\Services\Inspections;
use App\Modules\Property\Services\Repairs;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;

/** Pages for the contractor, the owner and the tenant (Sprint 28A; no account, the link is the key). */
final readonly class PublicPropertyController
{
    public function __construct(private Repairs $repairs, private Inspections $inspections) {}

    public function contractor(string $token): JsonResponse
    {
        return response()->json(['data' => $this->repairs->contractorPage($token)]);
    }

    public function quote(Request $request, string $token): JsonResponse
    {
        $d = $request->validate(['amount_minor' => ['required', 'integer', 'min:1', 'max:100000000'], 'note' => ['nullable', 'string', 'max:500'],
            'photos' => ['nullable', 'array', 'max:4'], 'photos.*' => ['file', 'max:10240']]);

        return response()->json(['data' => $this->repairs->quote($token, (int) $d['amount_minor'], isset($d['note']) ? (string) $d['note'] : null, self::files($request))]);
    }

    public function fixed(Request $request, string $token): JsonResponse
    {
        $d = $request->validate(['note' => ['nullable', 'string', 'max:500'], 'photos' => ['required', 'array', 'min:1', 'max:6'], 'photos.*' => ['file', 'max:10240']]);

        return response()->json(['data' => $this->repairs->fixed($token, isset($d['note']) ? (string) $d['note'] : null, self::files($request))]);
    }

    public function owner(string $token): JsonResponse
    {
        return response()->json(['data' => $this->repairs->ownerPage($token)]);
    }

    public function ownerDecide(Request $request, string $token): JsonResponse
    {
        $d = $request->validate(['decision' => ['required', 'in:approve,decline'], 'name' => ['required', 'string', 'max:120'], 'note' => ['nullable', 'string', 'max:300']]);

        return response()->json(['data' => $this->repairs->ownerDecide($token, $d['decision'] === 'approve', (string) $d['name'], isset($d['note']) ? (string) $d['note'] : null, $request->ip())]);
    }

    public function inspection(string $token): JsonResponse
    {
        return response()->json(['data' => $this->inspections->page($token)]);
    }

    public function signInspection(Request $request, string $token): JsonResponse
    {
        $d = $request->validate(['name' => ['required', 'string', 'max:120'], 'comment' => ['nullable', 'string', 'max:500']]);

        return response()->json(['data' => $this->inspections->signFromLink($token, (string) $d['name'], isset($d['comment']) ? (string) $d['comment'] : null, $request->ip())]);
    }

    /** @return list<UploadedFile> */
    private static function files(Request $request): array
    {
        $files = $request->file('photos');

        return array_values(array_filter(is_array($files) ? $files : [], fn ($f): bool => $f instanceof UploadedFile));
    }
}
