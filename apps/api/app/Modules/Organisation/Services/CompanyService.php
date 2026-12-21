<?php

declare(strict_types=1);

namespace App\Modules\Organisation\Services;

use App\Modules\Organisation\Jobs\SyncGroupToDirectory;
use App\Modules\Organisation\Models\Company;
use App\Modules\Organisation\Models\Domain;
use App\Modules\Organisation\Models\Group;
use App\Support\Http\ProblemException;
use App\Support\Tenancy\TenantContextManager;
use App\Support\Tenancy\TenantResolver;
use Illuminate\Contracts\Filesystem\Cloud;
use Illuminate\Contracts\Filesystem\Factory as Filesystems;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;

/** Companies in the current group: adding, changing, branding and archiving. */
final readonly class CompanyService
{
    public function __construct(
        private TenantContextManager $tenancy,
        private SlugGenerator $slugs,
        private LogoProcessor $logos,
        private Filesystems $files,
        private TenantResolver $resolver,
    ) {}

    /** Adds a company with its own platform address (`{slug}.<platform domain>`). */
    public function create(string $name): Company
    {
        $groupId = $this->groupId();

        return DB::transaction(function () use ($name, $groupId): Company {
            $company = Company::create(['name' => $name]);
            $slug = $this->slugs->generate($name);

            Domain::create([
                'group_id' => $groupId,
                'company_id' => $company->id,
                'host' => $slug.'.'.config('uwh.platform_domain'),
                'kind' => Domain::KIND_PLATFORM,
                'is_primary' => true,
                'status' => Domain::STATUS_ACTIVE,
                'verified_at' => now(),
            ]);
            SyncGroupToDirectory::dispatch($groupId)->afterCommit();

            return $company;
        });
    }

    public function rename(Company $company, string $name, ?string $legalName): Company
    {
        $company->fill(['name' => $name, 'legal_name' => $legalName])->save();

        return $company;
    }

    /** Archives a company. Its addresses stop working; the last active company can't be archived. */
    public function archive(Company $company): void
    {
        if (Company::query()->active()->count() <= 1) {
            throw new ProblemException(409, 'last-company', 'Can’t archive the last company',
                'A group needs at least one active company. Add another company first.');
        }

        DB::transaction(function () use ($company): void {
            $company->forceFill(['archived_at' => now()])->save();
            $domains = Domain::query()->where('group_id', $this->groupId())->where('company_id', $company->id)->get();
            foreach ($domains as $domain) {
                $domain->forceFill(['status' => Domain::STATUS_FAILED, 'failure_reason' => 'Company archived'])->save();
                $this->resolver->forget($domain->host);
            }
            SyncGroupToDirectory::dispatch($this->groupId())->afterCommit();
        });
    }

    /**
     * @param  array<string, string>  $wording  Only known terms (config uwh.wording_terms); blank values reset to the default.
     */
    public function updateBranding(Company $company, ?string $brandColor, array $wording): Company
    {
        $known = array_keys((array) config('uwh.wording_terms'));
        $clean = [];
        foreach ($wording as $key => $value) {
            $value = trim(strip_tags($value));
            if (in_array($key, $known, true) && $value !== '') {
                $clean[$key] = mb_substr($value, 0, 40);
            }
        }

        $company->forceFill(['brand_color' => $brandColor === null ? null : strtoupper($brandColor), 'wording' => $clean])->save();

        return $company;
    }

    public function storeLogo(Company $company, UploadedFile $file): Company
    {
        $png = $this->logos->process((string) $file->getRealPath(), (int) config('uwh.branding.logo_max_px', 512));
        $path = sprintf('%s/%s/%s.png', $company->group_id, $company->id, hash('sha256', $png));

        $disk = $this->disk();
        $disk->put($path, $png, ['visibility' => 'public']);

        $old = $company->logo_path;
        $company->forceFill(['logo_path' => $path])->save();
        if ($old !== null && $old !== $path) {
            $disk->delete($old);
        }

        return $company;
    }

    public function removeLogo(Company $company): Company
    {
        if ($company->logo_path !== null) {
            $this->disk()->delete($company->logo_path);
            $company->forceFill(['logo_path' => null])->save();
        }

        return $company;
    }

    public function logoUrl(Company $company): ?string
    {
        return $company->logo_path === null ? null : $this->disk()->url($company->logo_path);
    }

    public function renameGroup(string $name): void
    {
        Group::query()->firstOrFail()->fill(['name' => $name])->save();
    }

    private function disk(): Cloud
    {
        /** @var Cloud */
        return $this->files->disk((string) config('uwh.branding.disk', 'brand'));
    }

    private function groupId(): string
    {
        $context = $this->tenancy->current() ?? throw new \LogicException('No tenant context.');

        return $context->groupId;
    }
}
