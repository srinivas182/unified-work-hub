<?php

declare(strict_types=1);

namespace App\Modules\Clients\Services;

use App\Modules\Audit\Contracts\AuditTrail;
use App\Modules\Clients\Contracts\ClientTimelineSource;
use App\Modules\Clients\Models\Client;
use App\Modules\Clients\Models\ClientActivity;
use App\Modules\Clients\Models\ClientContact;
use App\Modules\Identity\Contracts\People;
use App\Modules\Work\Contracts\JobRef;
use App\Modules\Work\Contracts\Jobs;
use App\Support\Http\ProblemException;
use Illuminate\Contracts\Auth\Factory as AuthFactory;
use Illuminate\Contracts\Container\Container;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * One page per client (Sprint 21B, ADR-0044): who they are, the people
 * there, and everything that happened with them on one timeline: emails,
 * WhatsApps, jobs and the notes, calls and visits people log. Quotes and
 * invoices join the timeline in Sprint 22.
 */
final readonly class ClientProfile
{
    public function __construct(
        private Clients $clients,
        private Jobs $jobs,
        private People $people,
        private AuthFactory $auth,
        private AuditTrail $audit,
        private Container $container,
    ) {}

    /** @return array<string, mixed> */
    public function show(string $id): array
    {
        $client = $this->clients->find($id);
        $contacts = ClientContact::query()->where('client_id', $client->id)->orderByDesc('is_primary')->orderBy('name')->get();
        $activities = ClientActivity::query()->where('client_id', $client->id)->latest('happened_at')->limit(100)->get();
        $jobs = $this->jobs->forClient($client->id, 50);

        $emails = array_values(array_unique([...$client->emails, ...$contacts->pluck('email')->filter()->map(fn ($e): string => strtolower((string) $e))->all()]));
        $phones = array_values(array_unique([...$client->phones, ...$contacts->pluck('phone')->filter()->map(fn ($p): string => (string) $p)->all()]));

        $names = $this->people->names(array_values(array_unique($activities->pluck('created_by')->all())));
        $timeline = [];
        foreach ($activities as $a) {
            $timeline[] = ['kind' => $a->kind, 'id' => $a->id, 'title' => self::activityTitle($a->kind, $names[$a->created_by] ?? 'Someone'), 'detail' => $a->body,
                'at' => $a->happened_at->toIso8601String(), 'status' => null, 'company_id' => $a->company_id, 'link' => '', 'mine' => $a->created_by === $this->me()];
        }
        foreach ($jobs as $job) {
            $timeline[] = ['kind' => 'job', 'id' => $job->id, 'title' => "{$job->reference} {$job->title}", 'detail' => null, 'at' => $job->lastActivityAt ?? $job->dueAt ?? Carbon::now()->toIso8601String(),
                'status' => $job->statusName, 'company_id' => $job->companyId, 'link' => "/jobs/{$job->id}", 'mine' => false];
        }
        foreach ($this->container->tagged(ClientTimelineSource::TAG) as $source) {
            if ($source instanceof ClientTimelineSource) {
                foreach ($source->forClient($client->id, $emails, $phones) as $item) {
                    $timeline[] = $item + ['mine' => false];
                }
            }
        }
        usort($timeline, fn (array $a, array $b): int => strcmp((string) $b['at'], (string) $a['at']));

        $lastContact = collect($timeline)->whereIn('kind', ['email', 'whatsapp', 'call', 'visit', 'meeting'])->max('at');

        return [
            'client' => [
                'id' => $client->id, 'name' => $client->name, 'emails' => $client->emails, 'phones' => $client->phones,
                'home_company_id' => $client->home_company_id, 'company_ids' => $client->company_ids, 'shared' => $client->shared,
            ],
            'contacts' => $contacts->map(fn (ClientContact $c): array => self::contact($c))->values()->all(),
            'timeline' => array_slice($timeline, 0, 200),
            'stats' => [
                'open_jobs' => count(array_filter($jobs, fn (JobRef $j): bool => $j->isOpen())),
                'jobs' => count($jobs),
                'open_conversations' => count(array_filter($timeline, fn (array $t): bool => in_array($t['kind'], ['email', 'whatsapp'], true) && in_array($t['status'], ['open', 'waiting'], true))),
                'last_contact_at' => is_string($lastContact) ? $lastContact : null,
            ],
            'can_manage' => $this->clients->canManageClient($client),
        ];
    }

    /**
     * Logs a note, call, visit or meeting.
     *
     * @return array<string, mixed>
     */
    public function log(string $clientId, string $kind, string $body, ?Carbon $at): array
    {
        $client = $this->clients->find($clientId);
        if (! in_array($kind, ClientActivity::KINDS, true)) {
            throw new ProblemException(422, 'validation', 'Some details need fixing', 'Choose note, call, visit or meeting.');
        }
        $at ??= Carbon::now();
        $activity = DB::transaction(function () use ($client, $kind, $body, $at): ClientActivity {
            $activity = ClientActivity::query()->create([
                'client_id' => $client->id, 'company_id' => $client->home_company_id, 'kind' => $kind,
                'body' => $body, 'happened_at' => $at, 'created_by' => $this->me(),
            ]);
            if ($kind !== 'note' && ($client->last_contact_at === null || $client->last_contact_at->lt($at))) {
                $client->forceFill(['last_contact_at' => $at])->save();
            }

            return $activity;
        });

        return ['id' => $activity->id, 'kind' => $activity->kind, 'body' => $activity->body, 'happened_at' => $activity->happened_at->toIso8601String()];
    }

    /** Only the person who logged it can remove it. */
    public function removeActivity(string $clientId, string $activityId): void
    {
        $this->clients->find($clientId);
        $activity = ClientActivity::query()->where('client_id', $clientId)->find($activityId) ?? throw new ProblemException(404, 'not-found', 'Not found', 'That entry doesn’t exist.');
        if ($activity->created_by !== $this->me()) {
            throw new ProblemException(403, 'forbidden', 'Not allowed', 'Only the person who wrote it can remove it.');
        }
        $activity->delete();
    }

    /**
     * @param  array{name: string, role: string|null, email: string|null, phone: string|null, is_primary: bool}  $data
     * @return array<string, mixed>
     */
    public function saveContact(string $clientId, ?string $contactId, array $data): array
    {
        $client = $this->assertManage($clientId);
        $data['email'] = $data['email'] !== null ? Contacts::email($data['email']) : null;
        $data['phone'] = $data['phone'] !== null ? Contacts::phone($data['phone']) : null;
        $contact = DB::transaction(function () use ($client, $contactId, $data): ClientContact {
            $contact = $contactId === null
                ? new ClientContact(['client_id' => $client->id, 'created_by' => $this->me()])
                : (ClientContact::query()->where('client_id', $client->id)->find($contactId) ?? throw new ProblemException(404, 'not-found', 'Not found', 'That person isn’t at this client.'));
            if ($data['is_primary']) {
                ClientContact::query()->where('client_id', $client->id)->update(['is_primary' => false]);
            }
            $contact->fill($data)->save();
            $this->audit->record('clients.client.updated', 'client', $client->id, $client->home_company_id, ['after' => ['contact' => $contact->name]]);

            return $contact;
        });

        return self::contact($contact);
    }

    public function removeContact(string $clientId, string $contactId): void
    {
        $client = $this->assertManage($clientId);
        ClientContact::query()->where('client_id', $client->id)->whereKey($contactId)->delete();
    }

    /** @return array<string, mixed> */
    private static function contact(ClientContact $c): array
    {
        return ['id' => $c->id, 'name' => $c->name, 'role' => $c->role, 'email' => $c->email, 'phone' => $c->phone, 'is_primary' => $c->is_primary];
    }

    private static function activityTitle(string $kind, string $who): string
    {
        return match ($kind) {
            'call' => "{$who} called",
            'visit' => "{$who} visited",
            'meeting' => "{$who} met them",
            default => "{$who} wrote a note",
        };
    }

    private function assertManage(string $clientId): Client
    {
        $client = $this->clients->find($clientId);
        if (! $this->clients->canManageClient($client)) {
            throw new ProblemException(403, 'forbidden', 'Not allowed', 'You can’t change this client.');
        }

        return $client;
    }

    private function me(): string
    {
        $id = $this->auth->guard()->id();

        return $id === null ? throw new \LogicException('Not signed in.') : (string) $id;
    }
}
