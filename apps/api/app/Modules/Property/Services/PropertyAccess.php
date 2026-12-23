<?php

declare(strict_types=1);

namespace App\Modules\Property\Services;

use App\Modules\Identity\Contracts\Access;
use App\Modules\Identity\Contracts\People;
use App\Modules\Organisation\Contracts\Organisations;
use App\Modules\Property\Permissions;
use App\Support\Http\ProblemException;
use App\Support\Tenancy\TenantContext;
use App\Support\Tenancy\TenantContextManager;
use Illuminate\Contracts\Auth\Factory as AuthFactory;
use Illuminate\Contracts\Filesystem\Factory as Filesystems;
use Illuminate\Contracts\Filesystem\Filesystem;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\Str;

/** Who may do what in Property, its photos and its links (Sprint 28A). */
final readonly class PropertyAccess
{
    public const PHOTO_TYPES = ['jpg', 'jpeg', 'png', 'heic', 'webp'];

    public function __construct(
        private Access $access,
        private People $people,
        private AuthFactory $auth,
        private Filesystems $files,
        private Organisations $organisations,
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

    /**
     * Companies where this person may see Property (manage or inspect).
     *
     * @return list<string>
     */
    public function companies(): array
    {
        $ids = array_values(array_unique([...$this->access->companiesWhere(Permissions::MANAGE), ...$this->access->companiesWhere(Permissions::INSPECT)]));

        return array_values(array_filter($ids, fn (string $c): bool => ! $this->access->isGuestIn($c)));
    }

    public function me(): string
    {
        $id = $this->auth->guard()->id();

        return is_string($id) ? $id : throw new ProblemException(401, 'unauthenticated', 'Sign in', 'Sign in first.');
    }

    public function myName(): string
    {
        return $this->people->names([$this->me()])[$this->me()] ?? 'Agent';
    }

    /**
     * The people who run property for a company (owners, admins, supervisors).
     *
     * @return list<string>
     */
    public function managers(string $companyId): array
    {
        return array_values(array_unique([...$this->people->withRole('company_owner', $companyId), ...$this->people->withRole('company_admin', $companyId), ...$this->people->withRole('supervisor', $companyId)]));
    }

    public function disk(): Filesystem
    {
        return $this->files->disk((string) config('uwh.work.attachments_disk', 'local'));
    }

    /** Stores a photo on the private disk and returns its path. */
    public function storePhoto(UploadedFile $file, string $companyId, string $folder): string
    {
        $ext = strtolower($file->getClientOriginalExtension() ?: 'jpg');
        if (! in_array($ext, self::PHOTO_TYPES, true) || ! str_starts_with((string) $file->getMimeType(), 'image/') || (int) $file->getSize() > 10 * 1024 * 1024) {
            throw self::invalid('photos', 'Add photos (JPG, PNG or HEIC), up to 10 MB each.');
        }
        $context = $this->tenancy->current() ?? throw new \LogicException('No workspace.');
        $path = sprintf('%s/%s/property/%s/%s.%s', $context->groupId, $companyId, $folder, Str::uuid7(), $ext);
        $this->disk()->putFileAs(dirname($path), $file, basename($path));

        return $path;
    }

    /** A 30-minute link to a photo (the signature is the permission). */
    public function photoUrl(string $path): string
    {
        return URL::temporarySignedRoute('api.v1.property.photo', now()->addMinutes(30), ['p' => $path]);
    }

    /**
     * @param  list<string>  $paths
     * @return list<string>
     */
    public function photoUrls(array $paths): array
    {
        return array_values(array_map(fn (string $p): string => $this->photoUrl($p), $paths));
    }

    /** A page on the company's own web address. */
    public function webUrl(string $companyId, string $path): string
    {
        $host = $this->organisations->companyHost($companyId) ?? $this->organisations->currentGroup()->primaryHost ?? '';
        $port = config('uwh.web.port');

        return (string) config('uwh.web.scheme', 'https').'://'.$host.(is_numeric($port) ? ':'.$port : '').$path;
    }

    public function brandName(string $companyId): string
    {
        return $this->organisations->mailBrand($companyId)->name;
    }

    /** @return array{name: string, color: string|null} */
    public function brand(string $companyId): array
    {
        $b = $this->organisations->mailBrand($companyId)->toView();

        return ['name' => (string) $b['name'], 'color' => isset($b['color']) ? (string) $b['color'] : null];
    }

    /**
     * Runs work inside every company of the link's workspace (public pages: the link is the key).
     *
     * @template T
     *
     * @param  \Closure(): T  $work
     * @return T
     */
    public function acrossCompanies(\Closure $work): mixed
    {
        $context = $this->tenancy->current() ?? throw new \LogicException('No workspace.');
        $companies = $this->tenancy->run(new TenantContext($context->groupId), fn (): array => $this->organisations->companyIds());

        return $this->tenancy->run(new TenantContext($context->groupId, $companies), $work);
    }

    public static function rand(int $minor): string
    {
        return 'R '.number_format($minor / 100, 2, '.', ' ');
    }

    /** A "wa.me" link that opens WhatsApp with the message ready (no number: the person picks the chat). */
    public static function whatsApp(?string $phone, string $message): string
    {
        $digits = $phone !== null ? preg_replace('/\D+/', '', $phone) ?? '' : '';
        if (str_starts_with($digits, '0') && strlen($digits) === 10) {
            $digits = '27'.substr($digits, 1);
        }

        return 'https://wa.me/'.$digits.'?text='.rawurlencode($message);
    }

    public static function invalid(string $field, string $message): ProblemException
    {
        return new ProblemException(422, 'validation', 'Some details need fixing', $message, ['errors' => [$field => [$message]]]);
    }

    public static function clean(mixed $v, int $max): ?string
    {
        if (! is_string($v)) {
            return null;
        }
        $v = trim($v);

        return $v === '' ? null : mb_substr($v, 0, $max);
    }

    /** A South African cell number as +27…, or null when it isn't one. */
    public static function phone(mixed $v): ?string
    {
        if (! is_string($v) || trim($v) === '') {
            return null;
        }
        $digits = preg_replace('/\D+/', '', $v) ?? '';
        if (str_starts_with($digits, '0') && strlen($digits) === 10) {
            $digits = '27'.substr($digits, 1);
        }
        if (strlen($digits) < 10 || strlen($digits) > 15) {
            throw self::invalid('phone', 'Enter a cell number such as 082 123 4567.');
        }

        return '+'.$digits;
    }
}
