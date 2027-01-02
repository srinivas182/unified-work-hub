<?php

declare(strict_types=1);

namespace App\Modules\Clients\Services;

use App\Modules\Audit\Contracts\AuditTrail;
use App\Modules\Clients\Contracts\ClientOpenItems;
use App\Modules\Clients\Events\ClientAdded;
use App\Modules\Clients\Models\Client;
use App\Modules\Clients\Permissions;
use App\Modules\Identity\Contracts\Access;
use App\Modules\Organisation\Contracts\Organisations;
use App\Support\Http\ProblemException;
use App\Support\Tenancy\TenantContext;
use App\Support\Tenancy\TenantContextManager;
use Illuminate\Contracts\Auth\Factory as AuthFactory;
use Illuminate\Contracts\Container\Container;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;

/**
 * The shared client list. Anyone with clients.client.view in any company
 * sees the whole list (that is the point of sharing it); changing a client
 * needs clients.client.manage, and only for companies where you hold it.
 */
final readonly class Clients
{
    public function __construct(private Access $access, private AuthFactory $auth, private Organisations $organisations, private AuditTrail $audit,
        private TenantContextManager $tenancy, private Container $container) {}

    /**
     * Archived clients are left out, unless asked for (to restore one).
     *
     * @return Collection<int, Client>
     */
    public function list(?string $search, ?string $companyId, int $limit = 100, bool $archived = false): Collection
    {
        $this->assert(Permissions::VIEW, 'You can’t see the client list.');
        $query = $this->visible(Client::query())->orderBy('name');
        $archived ? $query->whereNotNull('archived_at') : $query->whereNull('archived_at');
        $term = trim((string) $search);
        if ($term !== '') {
            $email = Contacts::email($term);
            $phone = Contacts::phone($term);
            $query->where(function (Builder $q) use ($term, $email, $phone): void {
                $q->where('name', 'ilike', '%'.addcslashes($term, '%_\\').'%');
                if ($email !== null) {
                    $q->orWhereJsonContains('emails', $email);
                }
                if ($phone !== null) {
                    $q->orWhereJsonContains('phones', $phone);
                }
            });
        }
        if ($companyId !== null) {
            $query->where(fn (Builder $q) => $q->where('home_company_id', $companyId)->orWhereJsonContains('company_ids', $companyId));
        }

        return $query->limit($limit)->get();
    }

    public function find(string $id): Client
    {
        $this->assert(Permissions::VIEW, 'You can’t see the client list.');

        return $this->visible(Client::query())->find($id) ?? throw new ProblemException(404, 'not-found', 'Not found', 'This client doesn’t exist.');
    }

    /** @param array{name: string, emails: list<mixed>, phones: list<mixed>, home_company_id: string|null, company_ids: list<string>, shared?: bool} $input */
    public function save(?Client $client, array $input): Client
    {
        $this->assertCompanies(array_values(array_filter([$input['home_company_id'], ...$input['company_ids']])), $client);
        $values = [
            'name' => trim($input['name']),
            'emails' => Contacts::emails($input['emails']),
            'phones' => Contacts::phones($input['phones']),
            'home_company_id' => $input['home_company_id'],
            'company_ids' => array_values(array_unique(array_filter([...$input['company_ids'], $input['home_company_id']]))),
        ] + (isset($input['shared']) ? ['shared' => $input['shared']] : []);
        $this->assertUnique($values['emails'], $values['phones'], $client?->id);
        $before = $client?->only(['name', 'home_company_id']);
        if ($client === null) {
            $client = Client::query()->create($values + ['created_by' => $this->me()]);
            $this->audit->record('clients.client.created', 'client', $client->id, $client->home_company_id, ['after' => ['name' => $client->name]]);
            $group = (string) $this->tenancy->current()?->groupId;
            $added = $client;
            DB::afterCommit(fn () => ClientAdded::dispatch($group, $added->home_company_id, $added->id, $added->name));
        } else {
            $client->fill($values)->save();
            $this->audit->record('clients.client.updated', 'client', $client->id, $client->home_company_id, ['before' => $before, 'after' => $client->only(['name', 'home_company_id'])]);
        }

        return $client;
    }

    /**
     * "Remove client": archives it, so contacts, the timeline and the links
     * from jobs, quotes and invoices stay. Refused while anything is still
     * open for them. Asking twice changes nothing.
     */
    public function archive(Client $client): Client
    {
        $this->assertCompanies(array_values(array_filter([$client->home_company_id, ...$client->company_ids])), $client);

        return DB::transaction(function () use ($client): Client {
            $locked = Client::query()->whereKey($client->id)->lockForUpdate()->firstOrFail();
            if ($locked->archived_at !== null) {
                return $locked;
            }
            $open = $this->openItems($locked->id);
            if ($open !== []) {
                throw new ProblemException(409, 'client-has-open-work', 'Still has open work', $locked->name.' still has '.self::join($open).'. Finish or close them first, then remove the client.');
            }
            $locked->forceFill(['archived_at' => now(), 'archived_by' => $this->me()])->save();
            $this->audit->record('clients.client.archived', 'client', $locked->id, $locked->home_company_id, ['before' => ['name' => $locked->name]]);

            return $locked;
        });
    }

    /** Brings an archived client back onto the list. */
    public function restore(Client $client): Client
    {
        $this->assertCompanies(array_values(array_filter([$client->home_company_id, ...$client->company_ids])), $client);

        return DB::transaction(function () use ($client): Client {
            $locked = Client::query()->whereKey($client->id)->lockForUpdate()->firstOrFail();
            if ($locked->archived_at === null) {
                return $locked;
            }
            $locked->forceFill(['archived_at' => null, 'archived_by' => null])->save();
            $this->audit->record('clients.client.restored', 'client', $locked->id, $locked->home_company_id, ['after' => ['name' => $locked->name]]);

            return $locked;
        });
    }

    /**
     * What other modules say is still open for this client, across the whole workspace.
     *
     * @return list<string>
     */
    private function openItems(string $clientId): array
    {
        $current = $this->tenancy->current() ?? throw new \LogicException('No tenant context.');
        $context = new TenantContext($current->groupId, $this->organisations->companyIds(), $current->userId);

        return $this->tenancy->run($context, function () use ($clientId): array {
            $open = [];
            foreach ($this->container->tagged(ClientOpenItems::TAG) as $source) {
                if ($source instanceof ClientOpenItems && ($what = $source->openFor($clientId)) !== null) {
                    $open[] = $what;
                }
            }

            return $open;
        });
    }

    /** @param  list<string>  $parts */
    private static function join(array $parts): string
    {
        $last = array_pop($parts);

        return $parts === [] ? (string) $last : implode(', ', $parts).' and '.$last;
    }

    /**
     * Shared clients are seen by the whole group (ADR-0031); a client that
     * isn't shared only by the companies that serve them (Sprint 21B).
     *
     * @param  Builder<Client>  $query
     * @return Builder<Client>
     */
    public function visible(Builder $query): Builder
    {
        if ($this->access->allowsGroupWide(Permissions::VIEW)) {
            return $query;
        }
        $mine = $this->companies(Permissions::VIEW);

        return $query->where(function (Builder $q) use ($mine): void {
            $q->where('shared', true)->orWhereIn('home_company_id', $mine);
            foreach ($mine as $company) {
                $q->orWhereJsonContains('company_ids', $company);
            }
        });
    }

    /** Can change this client's details (a company that serves them, or group-wide). */
    public function canManageClient(Client $client): bool
    {
        $companies = array_values(array_filter([$client->home_company_id, ...$client->company_ids]));
        if ($companies === []) {
            return $this->access->allowsGroupWide(Permissions::MANAGE);
        }

        return array_intersect($companies, $this->companies(Permissions::MANAGE)) !== [] || $this->access->allowsGroupWide(Permissions::MANAGE);
    }

    public function canManage(): bool
    {
        return $this->companies(Permissions::MANAGE) !== [];
    }

    /** @return list<string> */
    private function companies(string $permission): array
    {
        return array_values(array_filter($this->access->companiesWhere($permission), fn (string $c): bool => ! $this->access->isGuestIn($c)));
    }

    private function assert(string $permission, string $message): void
    {
        if ($this->companies($permission) === []) {
            throw new ProblemException(403, 'forbidden', 'Not allowed', $message);
        }
    }

    /**
     * You may only set (or take away) companies where you manage clients;
     * a client with no company belongs to the group and needs group-wide rights.
     *
     * @param  list<string>  $companyIds
     */
    private function assertCompanies(array $companyIds, ?Client $existing): void
    {
        $this->assert(Permissions::MANAGE, 'You can’t change clients.');
        $mine = $this->companies(Permissions::MANAGE);
        $known = array_keys($this->organisations->companyNames());
        $touched = array_values(array_unique([...$companyIds, ...($existing === null ? [] : array_filter([$existing->home_company_id, ...$existing->company_ids]))]));
        foreach ($companyIds as $id) {
            if (! in_array($id, $known, true)) {
                throw new ProblemException(422, 'validation', 'Some details need fixing', 'Choose companies in your group.', ['errors' => ['company_ids' => ['Choose companies in your group.']]]);
            }
        }
        $groupWide = $this->access->allowsGroupWide(Permissions::MANAGE);
        if (! $groupWide && ($touched === [] || array_diff($touched, $mine) !== [])) {
            throw new ProblemException(403, 'forbidden', 'Not allowed', 'You can only change clients of companies you manage.');
        }
    }

    /**
     * One client per email address or number, so routing never has to guess.
     *
     * @param  list<string>  $emails
     * @param  list<string>  $phones
     */
    private function assertUnique(array $emails, array $phones, ?string $except): void
    {
        foreach ([['emails', $emails], ['phones', $phones]] as [$column, $values]) {
            foreach ($values as $value) {
                $taken = Client::query()->whereJsonContains($column, $value)->when($except !== null, fn (Builder $q) => $q->whereKeyNot($except))->first();
                if ($taken !== null) {
                    $where = $taken->archived_at !== null ? " {$taken->name} is archived: restore it from Archived clients." : '';
                    throw new ProblemException(422, 'validation', 'Some details need fixing', "{$value} is already on {$taken->name}.{$where}", ['errors' => [$column => ["{$value} is already on {$taken->name}.{$where}"]]]);
                }
            }
        }
    }

    private function me(): ?string
    {
        $id = $this->auth->guard()->id();

        return $id === null ? null : (string) $id;
    }
}
