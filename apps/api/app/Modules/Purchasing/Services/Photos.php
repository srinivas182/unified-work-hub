<?php

declare(strict_types=1);

namespace App\Modules\Purchasing\Services;

use App\Modules\Organisation\Contracts\Organisations;
use App\Modules\Purchasing\Models\Photo;
use App\Modules\Purchasing\Permissions;
use App\Support\Http\ProblemException;
use App\Support\Tenancy\TenantContext;
use App\Support\Tenancy\TenantContextManager;
use Illuminate\Contracts\Filesystem\Filesystem;
use Illuminate\Filesystem\FilesystemManager;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\Str;

/**
 * Photos and PDFs on purchase requests and deliveries: what's needed, a
 * quote, a delivery note. Stored privately and opened only through links
 * that work for a few minutes (CLAUDE.md). Photos show in the page; other
 * files download.
 */
final readonly class Photos
{
    /** What the phone or computer may send, by real content type. */
    public const TYPES = ['image/jpeg' => 'jpg', 'image/png' => 'png', 'image/webp' => 'webp', 'image/heic' => 'heic', 'image/heif' => 'heic', 'application/pdf' => 'pdf'];

    /** Shown in the page; everything else downloads. */
    public const INLINE = ['image/jpeg', 'image/png', 'image/webp'];

    public const PER_THING = 8;

    public function __construct(
        private PurchasingAccess $access,
        private FilesystemManager $files,
        private TenantContextManager $tenancy,
        private Organisations $organisations,
    ) {}

    /** Keeps a photo for a request or delivery about to be saved. */
    public function upload(UploadedFile $file, string $companyId, string $for): Photo
    {
        $this->access->assert($for === 'receipt' ? Permissions::RECEIVE : Permissions::REQUEST, $companyId, 'You can’t add photos here.');
        $mime = (string) $file->getMimeType();
        $extension = self::TYPES[$mime] ?? throw new ProblemException(422, 'validation', 'Some details need fixing', 'Add a photo (JPG, PNG, WebP or HEIC) or a PDF.',
            ['errors' => ['file' => ['That kind of file can’t be added.']]]);
        $group = $this->tenancy->current()->groupId ?? throw new \LogicException('No workspace.');
        $path = sprintf('%s/%s/purchasing/%s.%s', $group, $companyId, Str::uuid7(), $extension);
        $this->disk()->putFileAs(dirname($path), $file, basename($path));
        $name = (string) preg_replace('/[^\pL\pN ._()-]+/u', '_', basename(str_replace('\\', '/', $file->getClientOriginalName())));

        return Photo::query()->create(['company_id' => $companyId, 'owner_type' => $for, 'owner_id' => null, 'name' => mb_substr(trim($name, ' .') ?: 'photo', 0, 200),
            'mime' => $mime, 'size' => (int) $file->getSize(), 'path' => $path, 'uploaded_by' => $this->access->userId(), 'created_at' => Carbon::now()]);
    }

    /**
     * Attaches photos the signed-in person just added (and nobody has used yet) to a saved request or delivery.
     *
     * @param  list<string>  $ids
     */
    public function attach(array $ids, string $companyId, string $type, string $ownerId): void
    {
        if ($ids === []) {
            return;
        }
        $already = Photo::query()->where(['owner_type' => $type, 'owner_id' => $ownerId])->count();
        $photos = Photo::query()->whereIn('id', $ids)->where(['company_id' => $companyId, 'owner_type' => $type, 'uploaded_by' => $this->access->userId()])
            ->whereNull('owner_id')->get();
        if ($photos->count() !== count(array_unique($ids))) {
            throw new ProblemException(422, 'validation', 'Some details need fixing', 'One of the photos isn’t available any more. Add it again.',
                ['errors' => ['photo_ids' => ['One of the photos isn’t available any more.']]]);
        }
        if ($already + $photos->count() > self::PER_THING) {
            throw new ProblemException(422, 'validation', 'Some details need fixing', 'Add up to '.self::PER_THING.' photos.', ['errors' => ['photo_ids' => ['Too many photos.']]]);
        }
        Photo::query()->whereIn('id', $photos->modelKeys())->update(['owner_id' => $ownerId]);
    }

    /** @return list<array{id: string, name: string, mime: string, size: int, url: string, shows_inline: bool}> */
    public function for(string $type, string $ownerId): array
    {
        return array_values(Photo::query()->where(['owner_type' => $type, 'owner_id' => $ownerId])->orderBy('created_at')->get()
            ->map(fn (Photo $p): array => ['id' => $p->id, 'name' => $p->name, 'mime' => $p->mime, 'size' => $p->size, 'url' => $this->link($p),
                'shows_inline' => in_array($p->mime, self::INLINE, true)])->all());
    }

    /** The photo, if the signed-in person may use it: their own, not yet attached. */
    public function mine(string $id): Photo
    {
        $photo = Photo::query()->where('uploaded_by', $this->access->userId())->find($id);

        return $photo instanceof Photo ? $photo : throw new ProblemException(404, 'not-found', 'Not found', 'That photo isn’t available.');
    }

    public function link(Photo $photo): string
    {
        return URL::temporarySignedRoute('api.v1.purchasing.photos.file', Carbon::now()->addMinutes(5), ['photo' => $photo->id]);
    }

    /** Looks up a photo for a signed link (the signature is the permission). */
    public function forDownload(string $groupId, string $id): ?Photo
    {
        return $this->tenancy->run(new TenantContext($groupId, $this->organisations->companyIds()), static fn (): ?Photo => Photo::query()->find($id));
    }

    public function bytes(Photo $photo): string
    {
        return (string) $this->disk()->get($photo->path);
    }

    public function disk(): Filesystem
    {
        return $this->files->disk((string) config('uwh.purchasing.disk', 'local'));
    }
}
