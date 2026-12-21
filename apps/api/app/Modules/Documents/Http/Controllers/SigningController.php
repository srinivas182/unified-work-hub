<?php

declare(strict_types=1);

namespace App\Modules\Documents\Http\Controllers;

use App\Modules\Documents\Models\Document;
use App\Modules\Documents\Models\Signer;
use App\Modules\Documents\Services\Documents;
use App\Modules\Documents\Services\Signing;
use App\Modules\Organisation\Contracts\Organisations;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * The public signing page's API. The personal link's token is the only key;
 * a one-time code to the signer's email confirms it's them before signing.
 *
 * @unauthenticated
 */
final readonly class SigningController
{
    public function __construct(private Signing $signing, private Organisations $organisations) {}

    /** @response array{data: array<string, mixed>} */
    public function show(string $token): JsonResponse
    {
        return $this->signing->withSigner($token, function (Signer $signer, Document $document): JsonResponse {
            $this->signing->view($signer, $document);
            $brand = $this->organisations->mailBrand($document->company_id);

            return response()->json(['data' => [
                'title' => $document->title,
                'company' => $brand->name,
                'signer' => ['name' => $signer->name, 'email' => $signer->email],
                'expires_at' => $signer->expires_at->toIso8601String(),
                'notice' => 'You’re signing electronically under the Electronic Communications and Transactions Act 25 of 2002. Your typed name (and drawing, if you add one) is your signature, as binding as signing on paper.',
            ]]);
        });
    }

    public function file(string $token): StreamedResponse
    {
        return $this->signing->withSigner($token, fn (Signer $s, Document $d): StreamedResponse => Documents::disk()->download($d->file_path, 'document.pdf', [
            'Content-Type' => 'application/pdf', 'Content-Disposition' => 'inline; filename="document.pdf"', 'X-Content-Type-Options' => 'nosniff', 'Cache-Control' => 'private, no-store',
        ]), mustBeOpen: false);
    }

    /** Email me a one-time code. */
    public function code(string $token): Response
    {
        $this->signing->withSigner($token, fn (Signer $s, Document $d) => $this->signing->sendCode($s, $d));

        return response()->noContent();
    }

    /** Sign: the code from the email, your full name as your signature, and your agreement. */
    public function sign(Request $request, string $token): JsonResponse
    {
        $data = $request->validate([
            'code' => ['required', 'string', 'max:10'],
            'typed_name' => ['required', 'string', 'min:2', 'max:120'],
            'drawing' => ['nullable', 'string', 'max:300000'],
            'agree' => ['accepted'],
        ]);
        $this->signing->withSigner($token, fn (Signer $s, Document $d) => $this->signing->sign($s, $d, $data['code'], $data['typed_name'], $data['drawing'] ?? null));

        return response()->json(['status' => 'signed']);
    }

    public function decline(Request $request, string $token): JsonResponse
    {
        $data = $request->validate(['reason' => ['nullable', 'string', 'max:500']]);
        $this->signing->withSigner($token, fn (Signer $s, Document $d) => $this->signing->decline($s, $d, $data['reason'] ?? null));

        return response()->json(['status' => 'declined']);
    }
}
