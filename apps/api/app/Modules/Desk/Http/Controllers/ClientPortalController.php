<?php

declare(strict_types=1);

namespace App\Modules\Desk\Http\Controllers;

use App\Modules\Desk\Services\ClientPortal;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** The client's side of the desk: the help page and the private link (Sprint 25B). */
final readonly class ClientPortalController
{
    public function __construct(private ClientPortal $portal) {}

    public function page(string $company): JsonResponse
    {
        return response()->json(['data' => $this->portal->page($company)]);
    }

    public function submit(Request $request, string $company): JsonResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'min:2', 'max:120'], 'email' => ['required', 'email:rfc', 'max:200'], 'phone' => ['nullable', 'string', 'max:30'],
            'title' => ['required', 'string', 'min:3', 'max:200'], 'details' => ['nullable', 'string', 'max:8000'],
            'photos' => ['nullable', 'array', 'max:'.ClientPortal::MAX_PHOTOS], 'photos.*' => ['file', 'mimes:jpg,jpeg,png,webp,heic', 'max:8192'],
            'website' => ['nullable', 'max:0'], // a field people never see: bots fill it in
        ]);
        /** @var array{name: string, email: string, phone?: string|null, title: string, details?: string|null} $fields */
        $fields = array_diff_key($data, ['website' => true, 'photos' => true]);
        $this->portal->submit($company, $fields, array_values((array) $request->file('photos', [])));

        return response()->json(['data' => ['sent' => true]], 202);
    }

    public function home(string $token): JsonResponse
    {
        return response()->json(['data' => $this->portal->home($token)]);
    }

    public function ticket(string $token, string $job): JsonResponse
    {
        return response()->json(['data' => $this->portal->ticket($token, $job)]);
    }

    public function reply(Request $request, string $token, string $job): JsonResponse
    {
        $data = $request->validate(['body' => ['nullable', 'required_without:photos', 'string', 'max:8000'],
            'photos' => ['nullable', 'array', 'max:'.ClientPortal::MAX_PHOTOS], 'photos.*' => ['file', 'mimes:jpg,jpeg,png,webp,heic', 'max:8192']]);

        return response()->json(['data' => $this->portal->reply($token, $job, (string) ($data['body'] ?? ''), array_values((array) $request->file('photos', [])))]);
    }

    public function rate(Request $request, string $token, string $job): JsonResponse
    {
        $data = $request->validate(['rating' => ['required', 'in:good,okay,bad'], 'comment' => ['nullable', 'string', 'max:1000']]);

        return response()->json(['data' => $this->portal->rate($token, $job, (string) $data['rating'], isset($data['comment']) ? (string) $data['comment'] : null)]);
    }

    public function articles(Request $request, string $company): JsonResponse
    {
        $data = $request->validate(['q' => ['required', 'string', 'min:2', 'max:120']]);

        return response()->json(['data' => ['articles' => $this->portal->searchArticles($company, (string) $data['q'])]]);
    }

    public function article(string $company, string $article): JsonResponse
    {
        return response()->json(['data' => $this->portal->article($company, $article)]);
    }

    public function vote(Request $request, string $company, string $article): JsonResponse
    {
        $data = $request->validate(['helpful' => ['required', 'boolean']]);
        $this->portal->vote($company, $article, (bool) $data['helpful']);

        return response()->json(null, 204);
    }
}
