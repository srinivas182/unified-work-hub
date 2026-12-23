<?php

declare(strict_types=1);

namespace App\Modules\Delivery\Services;

use App\Modules\Delivery\Models\Stop;
use App\Modules\Delivery\Permissions;
use App\Modules\Identity\Contracts\Access;
use App\Modules\Identity\Contracts\People;
use App\Modules\Work\Contracts\JobRef;
use App\Modules\Work\Contracts\Jobs;
use App\Support\Http\ProblemException;
use App\Support\Modules\ModuleSwitches;
use App\Support\Tenancy\TenantContextManager;
use Illuminate\Contracts\Auth\Factory as AuthFactory;
use Illuminate\Contracts\Filesystem\Factory as Filesystems;
use Illuminate\Contracts\Filesystem\Filesystem;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\Str;

/** Who may do what in Deliveries, the proof settings and the proof photos (Sprint 28B). */
final readonly class DeliveryAccess
{
    public function __construct(
        private Access $access,
        private People $people,
        private Jobs $jobs,
        private AuthFactory $auth,
        private Filesystems $files,
        private ModuleSwitches $switches,
        private TenantContextManager $tenancy,
    ) {}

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

    public function job(string $jobId): JobRef
    {
        return $this->jobs->find($jobId) ?? throw new ProblemException(404, 'not-found', 'Not found', 'This job doesn’t exist or you can’t see it.');
    }

    /** A stop this person may see: they dispatch for its company or it's on their run. */
    public function stop(string $id): Stop
    {
        $s = Stop::query()->find($id);
        if (! $s instanceof Stop || (! $this->can(Permissions::DISPATCH, $s->company_id) && $s->driver_id !== $this->me())) {
            throw new ProblemException(404, 'not-found', 'Not found', 'This stop doesn’t exist or isn’t on your run.');
        }

        return $s;
    }

    /** @return array{photo: bool, signature: bool, code: bool} */
    public function proofRules(string $companyId): array
    {
        $s = $this->switches->settings('delivery', $companyId);

        return ['photo' => (bool) ($s['proof_photo'] ?? true), 'signature' => (bool) ($s['proof_signature'] ?? true), 'code' => (bool) ($s['proof_code'] ?? false)];
    }

    /** @return list<array{id: string, name: string}> */
    public function drivers(string $companyId): array
    {
        return array_values(array_map(fn (array $p): array => ['id' => (string) $p['id'], 'name' => (string) $p['name']], $this->people->assignable($companyId)));
    }

    /**
     * @param  list<string>  $ids
     * @return array<string, string>
     */
    public function names(array $ids): array
    {
        return $ids === [] ? [] : $this->people->names(array_values(array_unique($ids)));
    }

    public function disk(): Filesystem
    {
        return $this->files->disk((string) config('uwh.work.attachments_disk', 'local'));
    }

    public function storePhoto(UploadedFile $file, string $companyId, string $stopId): string
    {
        $ext = strtolower($file->getClientOriginalExtension() ?: 'jpg');
        if (! in_array($ext, ['jpg', 'jpeg', 'png', 'heic', 'webp'], true) || ! str_starts_with((string) $file->getMimeType(), 'image/') || (int) $file->getSize() > 10 * 1024 * 1024) {
            throw self::invalid('photos', 'Add photos (JPG, PNG or HEIC), up to 10 MB each.');
        }
        $context = $this->tenancy->current() ?? throw new \LogicException('No workspace.');
        $path = sprintf('%s/%s/delivery/%s/%s.%s', $context->groupId, $companyId, $stopId, Str::uuid7(), $ext);
        $this->disk()->putFileAs(dirname($path), $file, basename($path));

        return $path;
    }

    public function photoUrl(string $path): string
    {
        return URL::temporarySignedRoute('api.v1.delivery.photo', now()->addMinutes(30), ['p' => $path]);
    }

    public static function invalid(string $field, string $message): ProblemException
    {
        return new ProblemException(422, 'validation', 'Some details need fixing', $message, ['errors' => [$field => [$message]]]);
    }
}
