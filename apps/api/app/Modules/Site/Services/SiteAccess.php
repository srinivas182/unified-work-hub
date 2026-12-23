<?php

declare(strict_types=1);

namespace App\Modules\Site\Services;

use App\Modules\Identity\Contracts\Access;
use App\Modules\Work\Contracts\JobRef;
use App\Modules\Work\Contracts\Jobs;
use App\Support\Http\ProblemException;
use Illuminate\Contracts\Auth\Factory as AuthFactory;
use Illuminate\Contracts\Filesystem\Factory as Filesystems;
use Illuminate\Contracts\Filesystem\Filesystem;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\Str;

/** Who may do what on a job's site, and the site's photos (Sprint 27B). */
final readonly class SiteAccess
{
    public const PHOTO_TYPES = ['jpg', 'jpeg', 'png', 'heic', 'webp'];

    public function __construct(private Jobs $jobs, private Access $access, private AuthFactory $auth, private Filesystems $files) {}

    public function job(string $jobId): JobRef
    {
        return $this->jobs->find($jobId) ?? throw new ProblemException(404, 'not-found', 'Not found', 'This job doesn’t exist or you can’t see it.');
    }

    public function can(string $permission, string $companyId): bool
    {
        return in_array($companyId, $this->access->companiesWhere($permission), true) && ! $this->access->isGuestIn($companyId);
    }

    public function assert(string $permission, string $companyId, string $message): void
    {
        if (! $this->can($permission, $companyId)) {
            throw new ProblemException(403, 'forbidden', 'Not allowed', $message);
        }
    }

    public function me(): string
    {
        $id = $this->auth->guard()->id();

        return is_string($id) ? $id : throw new ProblemException(401, 'unauthenticated', 'Sign in', 'Sign in first.');
    }

    public function disk(): Filesystem
    {
        return $this->files->disk((string) config('uwh.work.attachments_disk', 'local'));
    }

    /** Stores a site photo (private disk) and returns its path. */
    public function storePhoto(UploadedFile $file, string $groupId, string $companyId, string $jobId): string
    {
        $ext = strtolower($file->getClientOriginalExtension() ?: 'jpg');
        if (! in_array($ext, self::PHOTO_TYPES, true) || ! str_starts_with((string) $file->getMimeType(), 'image/') || (int) $file->getSize() > 10 * 1024 * 1024) {
            throw new ProblemException(422, 'validation', 'Some details need fixing', 'Add photos (JPG, PNG or HEIC), up to 10 MB each.', ['errors' => ['photos' => ['Add photos (JPG, PNG or HEIC), up to 10 MB each.']]]);
        }
        $path = sprintf('%s/%s/site/%s/%s.%s', $groupId, $companyId, $jobId, Str::uuid7(), $ext);
        $this->disk()->putFileAs(dirname($path), $file, basename($path));

        return $path;
    }

    /** A 30-minute link to a photo (the signature is the permission). */
    public function photoUrl(string $path): string
    {
        return URL::temporarySignedRoute('api.v1.site.photo', now()->addMinutes(30), ['p' => $path]);
    }

    /**
     * @param  list<string>  $paths
     * @return list<string>
     */
    public function photoUrls(array $paths): array
    {
        return array_values(array_map(fn (string $p): string => $this->photoUrl($p), $paths));
    }
}
