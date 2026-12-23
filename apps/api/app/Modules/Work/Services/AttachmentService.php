<?php

declare(strict_types=1);

namespace App\Modules\Work\Services;

use App\Modules\Organisation\Contracts\Organisations;
use App\Modules\Work\Models\Job;
use App\Modules\Work\Models\JobAttachment;
use App\Modules\Work\Permissions;
use App\Support\Http\ProblemException;
use App\Support\Tenancy\TenantContext;
use App\Support\Tenancy\TenantContextManager;
use Illuminate\Contracts\Filesystem\Filesystem;
use Illuminate\Filesystem\FilesystemManager;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\Str;

/**
 * Files on jobs. Stored privately; opened only through short-lived signed
 * links (CLAUDE.md), always as a download so nothing runs in the browser.
 */
final readonly class AttachmentService
{
    /** File types people send for work, by extension. */
    public const ALLOWED = ['pdf', 'png', 'jpg', 'jpeg', 'webp', 'gif', 'heic', 'txt', 'csv', 'doc', 'docx', 'xls', 'xlsx', 'ppt', 'pptx', 'odt', 'ods', 'zip', 'eml', 'msg'];

    public const LINK_MINUTES = 5;

    public function __construct(
        private JobAccess $access,
        private JobHistory $history,
        private FilesystemManager $files,
        private TenantContextManager $tenancy,
        private Organisations $organisations,
    ) {}

    public function upload(Job $job, UploadedFile $file, bool $internal): JobAttachment
    {
        $this->access->assertView($job);
        $this->access->assert(Permissions::COMMENT_CREATE, $job->company_id, 'You can’t add files to this job.');
        if ($internal && ! $this->access->seesInternal($job->company_id)) {
            throw new ProblemException(403, 'forbidden', 'Not allowed', 'You can’t add internal files.');
        }

        $name = self::safeName($file->getClientOriginalName());
        $extension = strtolower(pathinfo($name, PATHINFO_EXTENSION));
        if (! in_array($extension, self::ALLOWED, true)) {
            throw new ProblemException(422, 'validation', 'Some details need fixing', 'That kind of file can’t be added. Try PDF, images, Office documents, text or ZIP.',
                ['errors' => ['file' => ['That kind of file can’t be added.']]]);
        }

        $path = sprintf('%s/%s/jobs/%s/%s.%s', $job->group_id, $job->company_id, $job->id, Str::uuid7(), $extension);
        $this->disk()->putFileAs(dirname($path), $file, basename($path));

        return DB::transaction(function () use ($job, $file, $name, $path, $internal): JobAttachment {
            $attachment = JobAttachment::create([
                'company_id' => $job->company_id,
                'job_id' => $job->id,
                'uploaded_by' => $this->access->userId(),
                'name' => $name,
                'mime' => (string) ($file->getMimeType() ?? 'application/octet-stream'),
                'size' => (int) $file->getSize(),
                'path' => $path,
                'visibility' => $internal ? 'internal' : 'everyone',
            ]);
            $this->history->add($job, 'attachment', ['name' => $name], $attachment->visibility);

            return $attachment;
        });
    }

    /** Photo types a client may attach from the help page (Sprint 26-0). */
    public const CLIENT_IMAGES = ['jpg' => 'image/jpeg', 'jpeg' => 'image/jpeg', 'png' => 'image/png', 'webp' => 'image/webp', 'heic' => 'image/heic', 'heif' => 'image/heif'];

    public const CLIENT_MAX_BYTES = 8 * 1024 * 1024;

    /**
     * A photo a client attached to their request (no signed-in person): images only, checked by content,
     * stored on the job for everyone on it to see.
     */
    public function addFromClient(Job $job, UploadedFile $file): JobAttachment
    {
        $name = self::safeName($file->getClientOriginalName());
        $extension = strtolower(pathinfo($name, PATHINFO_EXTENSION));
        $mime = (string) $file->getMimeType();
        if (! isset(self::CLIENT_IMAGES[$extension]) || ! in_array($mime, array_values(self::CLIENT_IMAGES), true) || (int) $file->getSize() > self::CLIENT_MAX_BYTES) {
            throw new ProblemException(422, 'validation', 'Some details need fixing', 'Add photos (JPEG, PNG, WebP or HEIC), up to 8 MB each.',
                ['errors' => ['photos' => ['Add photos (JPEG, PNG, WebP or HEIC), up to 8 MB each.']]]);
        }
        $path = sprintf('%s/%s/jobs/%s/%s.%s', $job->group_id, $job->company_id, $job->id, Str::uuid7(), $extension);
        $this->disk()->putFileAs(dirname($path), $file, basename($path));

        return DB::transaction(function () use ($job, $file, $name, $path, $mime): JobAttachment {
            $attachment = JobAttachment::create(['company_id' => $job->company_id, 'job_id' => $job->id, 'uploaded_by' => null, 'name' => $name,
                'mime' => $mime, 'size' => (int) $file->getSize(), 'path' => $path, 'visibility' => 'everyone']);
            $this->history->add($job, 'attachment', ['name' => $name, 'from' => 'client'], 'everyone');

            return $attachment;
        });
    }

    /** A link that works for a few minutes, minted only for people who can see the file. */
    public function link(JobAttachment $attachment): string
    {
        $name = (string) config('uwh.work.attachments_disk', 'local');
        if (config("filesystems.disks.{$name}.driver") === 's3') {
            // Object storage: the bucket serves the file directly, as a download.
            return $this->disk()->temporaryUrl($attachment->path, now()->addMinutes(self::LINK_MINUTES), [
                'ResponseContentDisposition' => 'attachment; filename="'.addcslashes($attachment->name, '"\\').'"',
                'ResponseContentType' => 'application/octet-stream',
            ]);
        }

        return URL::temporarySignedRoute('api.v1.work.attachments.download', now()->addMinutes(self::LINK_MINUTES), ['attachment' => $attachment->id]);
    }

    /** Looks up a file for a signed download link (the signature is the permission). */
    public function forDownload(string $groupId, string $id): ?JobAttachment
    {
        return $this->tenancy->run(new TenantContext($groupId, $this->organisations->companyIds()),
            static fn (): ?JobAttachment => JobAttachment::query()->whereNull('deleted_at')->find($id));
    }

    public function disk(): Filesystem
    {
        return $this->files->disk((string) config('uwh.work.attachments_disk', 'local'));
    }

    public function delete(JobAttachment $attachment): void
    {
        if ($attachment->uploaded_by !== $this->access->userId()) {
            throw new ProblemException(403, 'forbidden', 'Not allowed', 'You can only remove files you added.');
        }
        $attachment->forceFill(['deleted_at' => now()])->save();
        $this->disk()->delete($attachment->path);
    }

    private static function safeName(string $name): string
    {
        $name = basename(str_replace('\\', '/', $name));
        $name = (string) preg_replace('/[^\pL\pN ._()-]+/u', '_', $name);

        return mb_substr(trim($name, ' .') ?: 'file', 0, 200);
    }
}
