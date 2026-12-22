<?php

declare(strict_types=1);

namespace App\Modules\Work\Http\Controllers;

use App\Modules\Work\Models\JobAttachment;
use App\Modules\Work\Models\JobComment;
use App\Modules\Work\Services\AttachmentService;
use App\Modules\Work\Services\CommentService;
use App\Modules\Work\Services\JobAccess;
use App\Modules\Work\Services\JobReader;
use App\Modules\Work\Services\JobSharing;
use App\Support\Http\ProblemException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** Comments, files and sharing on a job. */
final readonly class JobConversationController
{
    public function __construct(private JobReader $reader, private JobAccess $access) {}

    /**
     * Comment on a job.
     *
     * Mention people as "@[Name](user-id)": they're told and start watching.
     * `internal: true` makes it a team note guests never see.
     *
     * @response 201 array{data: array{id: string}}
     */
    public function comment(Request $request, string $job, CommentService $comments): JsonResponse
    {
        $request->validate(['body' => ['required', 'string', 'max:10000'], 'internal' => ['sometimes', 'boolean'], 'client_ref' => ['nullable', 'uuid']]);
        $ref = $request->input('client_ref');
        $comment = $comments->add($this->reader->find($job), $request->string('body')->value(), $request->boolean('internal'), is_string($ref) ? $ref : null);

        return response()->json(['data' => ['id' => $comment->id]], 201);
    }

    /** Fix your own comment (within 15 minutes). */
    public function editComment(Request $request, string $comment, CommentService $comments): JsonResponse
    {
        $request->validate(['body' => ['required', 'string', 'max:10000']]);
        $model = $this->comment_($comment);
        $comments->edit($model, $request->string('body')->value());

        return response()->json(['status' => 'saved']);
    }

    /** Remove your own comment. */
    public function deleteComment(string $comment, CommentService $comments): JsonResponse
    {
        $comments->delete($this->comment_($comment));

        return response()->json(['status' => 'deleted']);
    }

    /**
     * Add a file.
     *
     * Up to 25 MB: PDF, images, Office documents, text, CSV or ZIP.
     *
     * @response 201 array{data: array{id: string, name: string}}
     */
    public function upload(Request $request, string $job, AttachmentService $attachments): JsonResponse
    {
        $request->validate(['file' => ['required', 'file', 'max:25600'], 'internal' => ['sometimes', 'boolean']]);
        /** @var UploadedFile $file */
        $file = $request->file('file');
        $attachment = $attachments->upload($this->reader->find($job), $file, $request->boolean('internal'));

        return response()->json(['data' => ['id' => $attachment->id, 'name' => $attachment->name]], 201);
    }

    /**
     * A link to open a file.
     *
     * Works for 5 minutes.
     *
     * @response array{url: string, expires_in: int}
     */
    public function link(string $attachment, AttachmentService $attachments): JsonResponse
    {
        return response()->json(['url' => $attachments->link($this->attachment_($attachment)), 'expires_in' => AttachmentService::LINK_MINUTES * 60]);
    }

    /** Remove a file you added. */
    public function deleteAttachment(string $attachment, AttachmentService $attachments): JsonResponse
    {
        $attachments->delete($this->attachment_($attachment));

        return response()->json(['status' => 'deleted']);
    }

    /**
     * Download through a signed link (local storage only; object storage
     * links go straight to the bucket).
     *
     * @unauthenticated
     */
    public function download(Request $request, string $attachment, AttachmentService $attachments): StreamedResponse
    {
        $groupId = (string) $request->attributes->get('uwh.group_id');
        $model = $attachments->forDownload($groupId, $attachment) ?? throw new ProblemException(404, 'not-found', 'Not found', 'This file is no longer available.');

        return $attachments->disk()->download($model->path, $model->name, [
            'Content-Type' => 'application/octet-stream',
            'X-Content-Type-Options' => 'nosniff',
            'Cache-Control' => 'private, no-store',
        ]);
    }

    /**
     * Share a job with a guest.
     *
     * An existing guest of the company (`user_id`) sees it at once. Someone
     * new (`email`) gets an invitation as a client, supplier or contributor
     * and sees the job when they accept. Guests are free.
     *
     * @response array{status: 'shared'|'invited', link: string|null}
     */
    public function share(Request $request, string $job, JobSharing $sharing): JsonResponse
    {
        $request->validate([
            'user_id' => ['required_without:email', 'prohibits:email', 'nullable', 'uuid'],
            'email' => ['required_without:user_id', 'nullable', 'email:rfc', 'max:254'],
            'role' => ['sometimes', 'in:guest_client,guest_supplier,guest_contributor'],
        ]);
        $result = $sharing->share($this->reader->find($job),
            $request->filled('user_id') ? $request->string('user_id')->value() : null,
            $request->filled('email') ? $request->string('email')->value() : null,
            $request->string('role', 'guest_client')->value());

        return response()->json($result);
    }

    /** Stop sharing a job with a guest. */
    public function unshare(string $job, string $user, JobSharing $sharing): JsonResponse
    {
        $sharing->unshare($this->reader->find($job), $user);

        return response()->json(['status' => 'unshared']);
    }

    private function comment_(string $id): JobComment
    {
        $comment = JobComment::query()->find($id) ?? throw new ProblemException(404, 'not-found', 'Not found', 'This comment doesn’t exist.');
        $this->reader->find($comment->job_id);

        return $comment;
    }

    private function attachment_(string $id): JobAttachment
    {
        $attachment = JobAttachment::query()->whereNull('deleted_at')->find($id)
            ?? throw new ProblemException(404, 'not-found', 'Not found', 'This file doesn’t exist.');
        $this->reader->find($attachment->job_id);
        if ($attachment->visibility === 'internal' && ! $this->access->seesInternal($attachment->company_id)) {
            throw new ProblemException(404, 'not-found', 'Not found', 'This file doesn’t exist.');
        }

        return $attachment;
    }
}
