<?php

declare(strict_types=1);

namespace App\Modules\Organisation\Services;

use App\Modules\Audit\Contracts\AuditTrail;
use App\Modules\Organisation\Events\CompanyCreated;
use App\Modules\Organisation\Jobs\SyncGroupToDirectory;
use App\Modules\Organisation\Models\Company;
use App\Modules\Organisation\Models\Domain;
use App\Modules\Organisation\Models\Group;
use App\Support\Http\ProblemException;
use App\Support\Security\Lookalike;
use App\Support\Tenancy\TenantContextManager;
use App\Support\Tenancy\TenantResolver;
use Illuminate\Contracts\Filesystem\Cloud;
use Illuminate\Contracts\Filesystem\Factory as Filesystems;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/** Companies in the current group: adding, changing, branding and archiving. */
final readonly class CompanyService
{
    public function __construct(
        private TenantContextManager $tenancy,
        private SlugGenerator $slugs,
        private LogoProcessor $logos,
        private Filesystems $files,
        private TenantResolver $resolver,
        private AuditTrail $audit,
        private PackageEntitlements $entitlements,
    ) {}

    /** Adds a company with its own platform address (`{slug}.<platform domain>`). */
    public function create(string $name): Company
    {
        $groupId = $this->groupId();
        $this->assertNameAllowed($name);
        $this->assertNameFree($name);
        // Sprint 29A: the package may limit how many companies a group has.
        $this->entitlements->assertWithin('companies', Company::query()->count() + 1);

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
            DB::afterCommit(static fn () => event(new CompanyCreated($groupId, $company->id, $slug, $name)));
            // Group-wide event: the new company isn't in the current context yet.
            $this->audit->record('organisation.company.created', 'company', $company->id, changes: ['after' => ['name' => $name]]);

            return $company;
        });
    }

    public function rename(Company $company, string $name, ?string $legalName): Company
    {
        $this->assertNameAllowed($name, $legalName);
        $this->assertNameFree($name, $company->id);
        $before = ['name' => $company->name, 'legal_name' => $company->legal_name];
        DB::transaction(function () use ($company, $name, $legalName, $before): void {
            $company->fill(['name' => $name, 'legal_name' => $legalName])->save();
            $this->audit->record('organisation.company.renamed', 'company', $company->id, $company->id,
                ['before' => $before, 'after' => ['name' => $name, 'legal_name' => $legalName]]);
        });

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
            $this->audit->record('organisation.company.archived', 'company', $company->id, $company->id);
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

        $before = ['brand_color' => $company->brand_color, 'wording' => $company->wording];
        DB::transaction(function () use ($company, $brandColor, $clean, $before): void {
            $company->forceFill(['brand_color' => $brandColor === null ? null : strtoupper($brandColor), 'wording' => $clean])->save();
            $this->audit->record('organisation.branding.updated', 'company', $company->id, $company->id,
                ['before' => $before, 'after' => ['brand_color' => $company->brand_color, 'wording' => $clean]]);
        });

        return $company;
    }

    public function storeLogo(Company $company, UploadedFile $file): Company
    {
        $png = $this->logos->process((string) $file->getRealPath(), (int) config('uwh.branding.logo_max_px', 512));
        $path = sprintf('%s/%s/%s.png', $company->group_id, $company->id, hash('sha256', $png));

        $disk = $this->disk();
        $disk->put($path, $png, ['visibility' => 'public']);

        $old = $company->logo_path;
        DB::transaction(function () use ($company, $path): void {
            $company->forceFill(['logo_path' => $path])->save();
            $this->audit->record('organisation.logo.updated', 'company', $company->id, $company->id);
        });
        if ($old !== null && $old !== $path) {
            $disk->delete($old);
        }

        return $company;
    }

    public function removeLogo(Company $company): Company
    {
        if ($company->logo_path !== null) {
            $this->disk()->delete($company->logo_path);
            DB::transaction(function () use ($company): void {
                $company->forceFill(['logo_path' => null])->save();
                $this->audit->record('organisation.logo.removed', 'company', $company->id, $company->id);
            });
        }

        return $company;
    }

    public function logoUrl(Company $company): ?string
    {
        return $company->logo_path === null ? null : $this->disk()->url($company->logo_path);
    }

    public function renameGroup(string $name): void
    {
        $this->assertNameAllowed($name);
        $group = Group::query()->firstOrFail();
        $before = $group->name;
        DB::transaction(function () use ($group, $name, $before): void {
            $group->fill(['name' => $name])->save();
            $this->audit->record('organisation.group.renamed', 'group', $group->id,
                changes: ['before' => ['name' => $before], 'after' => ['name' => $name]]);
        });
    }

    /**
     * Sprint 54B (ADR-0152): a company can't be renamed to look like a bank,
     * a government body or a big brand, unless the workspace already is that
     * brand (we set those up after a check).
     */
    private function assertNameAllowed(?string ...$names): void
    {
        $group = Group::query()->first();
        foreach (array_filter($names, static fn (?string $n): bool => $n !== null && $n !== '') as $name) {
            $looksLike = Lookalike::name($name);
            if ($looksLike !== null && ($group === null || Lookalike::name($group->name) !== $looksLike)) {
                throw ValidationException::withMessages(['name' => "This name looks like {$looksLike}. To use it, WhatsApp us and we’ll check it with you first."]);
            }
        }
    }

    /**
     * Two companies in one group can't share a name (capitals and spaces ignored): people pick
     * the company by name in menus, reports and the company switcher. Archived companies count
     * too, since they can be brought back.
     */
    private function assertNameFree(string $name, ?string $exceptId = null): void
    {
        $clean = mb_strtolower((string) preg_replace('/\s+/u', ' ', trim($name)));
        $taken = Company::query()
            ->when($exceptId !== null, fn ($q) => $q->whereKeyNot($exceptId))
            ->get(['id', 'name', 'archived_at'])
            ->first(fn (Company $c): bool => mb_strtolower((string) preg_replace('/\s+/u', ' ', trim($c->name))) === $clean);
        if ($taken instanceof Company) {
            throw ValidationException::withMessages(['name' => $taken->archived_at !== null
                ? "There’s an archived company called {$taken->name}. Bring it back from the archive, or choose another name."
                : "There’s already a company called {$taken->name} in this group. Choose another name."]);
        }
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
