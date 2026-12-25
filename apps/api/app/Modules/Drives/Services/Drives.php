<?php

declare(strict_types=1);

namespace App\Modules\Drives\Services;

use App\Modules\Audit\Contracts\AuditTrail;
use App\Modules\Drives\Clouds\Clouds;
use App\Modules\Drives\Jobs\SaveCopy;
use App\Modules\Drives\Models\CopySetting;
use App\Modules\Drives\Models\DriveConnection;
use App\Modules\Drives\Models\DriveCopy;
use App\Modules\Drives\Models\DriveLink;
use App\Modules\Identity\Contracts\Access;
use App\Modules\Identity\Contracts\People;
use App\Modules\Organisation\Contracts\Organisations;
use App\Modules\Work\Contracts\JobRef;
use App\Modules\Work\Contracts\Jobs;
use App\Support\Http\ProblemException;
use App\Support\Modules\ModuleSwitches;
use App\Support\OAuth\AccessRefused;
use App\Support\OAuth\OAuthRelay;
use App\Support\Tenancy\TenantContext;
use App\Support\Tenancy\TenantContextManager;
use Illuminate\Contracts\Auth\Factory as AuthFactory;
use Illuminate\Contracts\Cache\Repository as Cache;
use Illuminate\Support\Str;

/**
 * OneDrive and Google Drive (Sprint 45C, ADR-0129): each person's own
 * connection, Drive files attached to jobs as links, and a company folder
 * that gets a PDF of every issued invoice.
 */
final readonly class Drives
{
    public const PERMISSION = 'drives.copies.manage';

    private const TTL_SECONDS = 900;

    public function __construct(
        private Clouds $clouds,
        private Access $access,
        private AuthFactory $auth,
        private People $people,
        private Jobs $jobs,
        private Organisations $organisations,
        private ModuleSwitches $switches,
        private TenantContextManager $tenancy,
        private AuditTrail $audit,
        private Cache $cache,
    ) {}

    // --- your own Drive ---

    /** @return array<string, mixed> */
    public function status(): array
    {
        $c = $this->mine();

        return ['connection' => $c !== null ? ['provider' => $c->provider, 'label' => $this->clouds->get($c->provider)->label(), 'address' => $c->address, 'status' => $c->status, 'last_error' => $c->last_error] : null,
            'available' => array_values(array_map(fn ($cloud): array => ['provider' => $cloud->key(), 'label' => $cloud->label(), 'ready' => $cloud->configured()], $this->clouds->all()))];
    }

    public function start(string $provider, string $back): string
    {
        $this->assertStaff();
        $cloud = $this->clouds->get($provider);
        if (! $cloud->configured()) {
            throw new ProblemException(422, 'provider-unavailable', 'Not available yet', "Connecting {$cloud->label()} isn’t switched on yet. Ask us to set it up in HQ.");
        }
        $group = $this->organisations->currentGroup() ?? throw new \LogicException('No workspace.');
        $token = Str::random(40);
        $this->cache->put($this->key($token), ['group' => $group->id, 'user' => $this->me(), 'provider' => $provider, 'back' => mb_substr($back, 0, 200)], self::TTL_SECONDS);

        return $cloud->authorizationUrl("{$group->slug}~{$token}");
    }

    /** @param array<array-key, mixed> $query */
    public static function relayTarget(string $state, array $query): ?string
    {
        return OAuthRelay::target($state, $query, 'drives/oauth/callback');
    }

    /** Back from Microsoft or Google; returns where to send the browser. */
    public function finish(string $host, string $state, ?string $code, ?string $error): string
    {
        $token = explode('~', $state, 2)[1] ?? '';
        $pending = $token !== '' ? $this->cache->pull($this->key($token)) : null;
        $context = $this->tenancy->current();
        $back = is_array($pending) && is_string($pending['back'] ?? null) && str_starts_with($pending['back'], '/') && ! str_starts_with($pending['back'], '//') ? ltrim($pending['back'], '/') : 'settings/preferences';
        if (! is_array($pending) || $context === null || $pending['group'] !== $context->groupId || $pending['user'] !== $this->me()) {
            return self::web($host, $back, ['drive' => 'expired']);
        }
        if ($error !== null || $code === null) {
            return self::web($host, $back, ['drive' => 'cancelled']);
        }
        try {
            $connected = $this->clouds->get((string) $pending['provider'])->connect($code);
        } catch (\Throwable $e) {
            report($e);

            return self::web($host, $back, ['drive' => 'failed']);
        }
        // One Drive per person: connecting another replaces it.
        $c = DriveConnection::query()->updateOrCreate(['user_id' => $this->me()], ['provider' => (string) $pending['provider'], 'address' => $connected['address'],
            'credentials' => $connected['credentials'], 'status' => 'active', 'last_error' => null]);
        $this->audit->record('drives.connection.connected', 'drive_connection', $c->id, null, ['after' => ['provider' => $c->provider]]);

        return self::web($host, $back, ['drive' => 'done']);
    }

    public function disconnect(): void
    {
        $c = $this->mine() ?? throw new ProblemException(404, 'not-found', 'Not connected', 'No Drive is connected.');
        $c->delete();
        $this->audit->record('drives.connection.disconnected', 'drive_connection', $c->id);
    }

    /**
     * Your Drive: a folder, or what matches a search.
     *
     * @return list<array<string, mixed>>
     */
    public function browse(?string $folderId, ?string $search): array
    {
        $c = $this->connected();

        return $this->remote($c, fn () => $this->clouds->get($c->provider)->browse($c, $folderId, $search !== null ? mb_substr(trim($search), 0, 100) : null));
    }

    // --- files on jobs ---

    /** @return list<array<string, mixed>> */
    public function links(string $jobId): array
    {
        $this->job($jobId);
        $links = DriveLink::query()->where('job_id', $jobId)->latest()->get();
        $names = $this->people->names(array_values(array_unique($links->pluck('added_by')->all())));
        $me = $this->me();

        return array_values($links->map(fn (DriveLink $l): array => $this->presentLink($l, $names[$l->added_by] ?? null, $me))->all());
    }

    /**
     * Attaches files from your Drive to a job; each is checked in Drive first.
     *
     * @param  list<string>  $fileIds
     * @return list<array<string, mixed>>
     */
    public function attach(string $jobId, array $fileIds): array
    {
        $job = $this->job($jobId);
        $c = $this->connected();
        $cloud = $this->clouds->get($c->provider);
        $me = $this->me();
        $added = [];
        foreach (array_slice(array_values(array_unique($fileIds)), 0, 20) as $fileId) {
            $item = $this->remote($c, fn () => $cloud->item($c, $fileId));
            if ($item === null || $item['folder']) {
                throw new ProblemException(422, 'not-a-file', 'Choose a file', 'That item isn’t a file you can open in your Drive any more.');
            }
            $link = DriveLink::query()->firstOrCreate(['job_id' => $job->id, 'provider' => $c->provider, 'file_id' => $item['id']], [
                'company_id' => $job->companyId, 'name' => mb_substr($item['name'], 0, 250), 'mime' => $item['mime'] !== null ? mb_substr($item['mime'], 0, 120) : null,
                'size' => $item['size'], 'web_url' => mb_substr($item['web_url'], 0, 1000), 'added_by' => $me]);
            if ($link->wasRecentlyCreated) {
                $this->audit->record('drives.link.added', 'job', $job->id, $job->companyId, ['after' => ['name' => $link->name, 'provider' => $link->provider]]);
            }
            $added[] = $this->presentLink($link, null, $me);
        }

        return $added;
    }

    public function detach(string $linkId): void
    {
        $link = DriveLink::query()->find($linkId) ?? throw new ProblemException(404, 'not-found', 'Not found', 'That file isn’t on the job any more.');
        $this->job($link->job_id);
        if ($link->added_by !== $this->me() && ! in_array($link->company_id, $this->access->companiesWhere(self::PERMISSION), true)) {
            throw new ProblemException(403, 'forbidden', 'Not allowed', 'Only the person who attached it, or an owner, can remove it.');
        }
        $link->delete();
        $this->audit->record('drives.link.removed', 'job', $link->job_id, $link->company_id, ['before' => ['name' => $link->name]]);
    }

    // --- the company folder ---

    /** @return array<string, mixed> */
    public function copies(string $companyId): array
    {
        $this->assertManager($companyId);
        $setting = CopySetting::query()->where('company_id', $companyId)->first();
        $copies = DriveCopy::query()->where('company_id', $companyId)->latest()->limit(50)->get();

        return [
            'setting' => $setting !== null ? ['provider' => $setting->provider, 'label' => $this->clouds->get($setting->provider)->label(), 'folder_id' => $setting->folder_id,
                'folder_name' => $setting->folder_name, 'invoices' => $setting->invoices, 'month_folders' => $setting->month_folders,
                'by' => $this->people->names([$setting->user_id])[$setting->user_id] ?? null, 'mine' => $setting->user_id === $this->me()] : null,
            'copies' => array_values($copies->map(fn (DriveCopy $c): array => ['id' => $c->id, 'invoice_id' => $c->invoice_id, 'name' => $c->name, 'status' => $c->status,
                'web_url' => $c->web_url, 'last_error' => $c->last_error, 'attempts' => $c->attempts, 'at' => $c->updated_at->toIso8601String()])->all()),
            'counts' => ['saved' => DriveCopy::query()->where('company_id', $companyId)->where('status', 'saved')->count(),
                'failed' => DriveCopy::query()->where('company_id', $companyId)->where('status', 'failed')->count()],
        ];
    }

    /**
     * Saves invoices into this folder of your Drive from now on (or stops, with folder null).
     *
     * @return array<string, mixed>
     */
    public function setFolder(string $companyId, ?string $folderId, ?string $folderName, bool $invoices, bool $monthFolders): array
    {
        $this->assertManager($companyId);
        if ($folderId === null) {
            CopySetting::query()->where('company_id', $companyId)->delete();
            $this->audit->record('drives.copies.changed', 'company', $companyId, $companyId, ['after' => ['folder' => null]]);

            return $this->copies($companyId);
        }
        $c = $this->connected();
        $name = $folderName;
        if ($folderId !== 'root') {
            $item = $this->remote($c, fn () => $this->clouds->get($c->provider)->item($c, $folderId));
            if ($item === null || ! $item['folder']) {
                throw new ProblemException(422, 'not-a-folder', 'Choose a folder', 'That isn’t a folder in your Drive any more.');
            }
            $name = $item['name'];
        }
        CopySetting::query()->updateOrCreate(['company_id' => $companyId], ['user_id' => $this->me(), 'provider' => $c->provider, 'folder_id' => $folderId,
            'folder_name' => mb_substr($name ?? 'My Drive', 0, 250), 'invoices' => $invoices, 'month_folders' => $monthFolders]);
        $this->audit->record('drives.copies.changed', 'company', $companyId, $companyId, ['after' => ['folder' => $name, 'invoices' => $invoices]]);

        return $this->copies($companyId);
    }

    public function retry(string $copyId): void
    {
        $copy = DriveCopy::query()->find($copyId) ?? throw new ProblemException(404, 'not-found', 'Not found', 'That copy isn’t in the list any more.');
        $this->assertManager($copy->company_id);
        $copy->forceFill(['status' => 'pending', 'last_error' => null])->save();
        SaveCopy::dispatch($copy->group_id, $copy->company_id, $copy->id)->afterCommit();
    }

    /** An invoice or credit note was issued: queue its copy, if the company saves them. Any workspace context. */
    public function invoiceIssued(string $groupId, string $companyId, string $invoiceId, string $number, string $kind): void
    {
        $this->tenancy->run(new TenantContext($groupId, [$companyId]), function () use ($companyId, $invoiceId, $number, $kind): void {
            if (! $this->switches->isOn('drives', $companyId)) {
                return;
            }
            $setting = CopySetting::query()->where('company_id', $companyId)->first();
            if ($setting === null || ! $setting->invoices) {
                return;
            }
            $copy = DriveCopy::query()->firstOrCreate(['company_id' => $companyId, 'invoice_id' => $invoiceId],
                ['name' => ($kind === 'credit_note' ? 'Credit note ' : 'Invoice ').$number]);
            SaveCopy::dispatch($copy->group_id, $companyId, $copy->id)->afterCommit();
        });
    }

    // --- helpers ---

    private function mine(): ?DriveConnection
    {
        return DriveConnection::query()->where('user_id', $this->me())->first();
    }

    private function connected(): DriveConnection
    {
        $c = $this->mine() ?? throw new ProblemException(409, 'drive-not-connected', 'Connect your Drive first', 'Connect OneDrive or Google Drive, then choose files.');
        if ($c->status !== 'active') {
            throw new ProblemException(409, 'drive-reconnect', 'Connect your Drive again', "{$this->clouds->get($c->provider)->label()} stopped accepting our access. Connect it again.");
        }

        return $c;
    }

    /**
     * Runs a Drive call; when Drive refuses our access the person is asked to connect again.
     *
     * @template T
     *
     * @param  \Closure(): T  $call
     * @return T
     */
    private function remote(DriveConnection $c, \Closure $call): mixed
    {
        try {
            return $call();
        } catch (AccessRefused) {
            $c->forceFill(['status' => 'needs_reconnect', 'last_error' => 'Drive stopped accepting our access.'])->save();
            throw new ProblemException(409, 'drive-reconnect', 'Connect your Drive again', 'Your Drive stopped accepting our access. Connect it again.');
        } catch (\Throwable $e) {
            report($e);
            throw new ProblemException(502, 'drive-unavailable', 'Drive didn’t answer', 'We couldn’t reach your Drive just now. Try again in a moment.');
        }
    }

    private function job(string $jobId): JobRef
    {
        return $this->jobs->find($jobId) ?? throw new ProblemException(404, 'not-found', 'Job not found', 'That job doesn’t exist or you can’t see it.');
    }

    private function assertStaff(): void
    {
        $companies = array_filter($this->access->companiesWhere('work.job.view'), fn (string $c): bool => ! $this->access->isGuestIn($c));
        if ($companies === [] && ! $this->access->allowsGroupWide('work.job.view')) {
            throw new ProblemException(403, 'forbidden', 'Not allowed', 'Drives are for your team.');
        }
    }

    private function assertManager(string $companyId): void
    {
        if (! in_array($companyId, $this->access->companiesWhere(self::PERMISSION), true)) {
            throw new ProblemException(403, 'forbidden', 'Not allowed', 'Only an owner, admin or finance person can choose where invoices are saved.');
        }
    }

    private function me(): string
    {
        $id = $this->auth->guard()->id();

        return is_scalar($id) ? (string) $id : throw new \LogicException('Not signed in.');
    }

    /** @param array<string, string> $query */
    private static function web(string $host, string $path, array $query): string
    {
        $port = config('uwh.web.port');

        return config('uwh.web.scheme', 'https').'://'.$host.(is_numeric($port) ? ':'.$port : '').'/'.ltrim($path, '/').'?'.http_build_query($query);
    }

    private function key(string $token): string
    {
        return 'drives-oauth:'.hash('sha256', $token);
    }

    /** @return array<string, mixed> */
    private function presentLink(DriveLink $l, ?string $by, string $me): array
    {
        return ['id' => $l->id, 'job_id' => $l->job_id, 'provider' => $l->provider, 'name' => $l->name, 'mime' => $l->mime, 'size' => $l->size, 'web_url' => $l->web_url,
            'added_by' => $by, 'mine' => $l->added_by === $me, 'added_at' => $l->created_at->toIso8601String()];
    }
}
