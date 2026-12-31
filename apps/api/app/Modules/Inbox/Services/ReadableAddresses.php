<?php

declare(strict_types=1);

namespace App\Modules\Inbox\Services;

use App\Modules\Audit\Contracts\AuditTrail;
use App\Modules\Inbox\Contracts\ForwardingAddresses;
use App\Modules\Inbox\Models\InboxRoute;
use App\Modules\Inbox\Models\Mailbox;
use App\Support\Tenancy\TenantContextManager;
use Illuminate\Support\Facades\DB;

/**
 * Readable forwarding addresses (Sprint 57D, owner's decision): `{workspace or company address}@in.…`,
 * then `…-2`, `…-3`, or `…-{name}` (e.g. ekasi-it-solutions-support). The part before the first
 * suffix is always a workspace or company web address, so the edge finds the right cell; the cell
 * finds the mailbox by the whole local part (route key `addr:{local}`). The older token addresses
 * (`{slug}.{token}@`) keep working.
 */
final readonly class ReadableAddresses implements ForwardingAddresses
{
    public const KEY = 'addr:';

    public function __construct(private TenantContextManager $tenancy, private InboxContext $contexts, private AuditTrail $audit) {}

    /** The first free local part for this base (and optional name): base, base-2, base-3… */
    public function freeLocal(string $base, ?string $label = null): string
    {
        $base = self::clean($base);
        $label = $label !== null ? self::clean($label) : '';
        $stem = mb_substr($label !== '' ? "{$base}-{$label}" : $base, 0, 56);
        for ($n = 1; $n < 100; $n++) {
            $local = $n === 1 ? $stem : "{$stem}-{$n}";
            if (! InboxRoute::query()->whereKey(self::KEY.$local)->exists()) {
                return $local;
            }
        }
        throw new \RuntimeException('No free address left for '.$stem);
    }

    public static function address(string $local): string
    {
        return $local.'@'.strtolower((string) config('uwh.inbox.inbound_domain'));
    }

    /** Adds the readable route for a mailbox and makes it the address people see. */
    public function attach(Mailbox $mailbox, string $local): void
    {
        InboxRoute::create(['key' => self::KEY.$local, 'group_id' => $mailbox->group_id, 'company_id' => $mailbox->company_id, 'mailbox_id' => $mailbox->id]);
        $mailbox->forceFill(['address' => self::address($local)])->save();
    }

    public function ensure(string $groupId, ?string $companyId, string $slug, string $name): string
    {
        return $this->tenancy->run($this->contexts->for($groupId, $companyId), function () use ($companyId, $slug, $name): string {
            return DB::transaction(function () use ($companyId, $slug, $name): string {
                $mailbox = Mailbox::query()->where('kind', Mailbox::KIND_FORWARDING)
                    ->when($companyId === null, fn ($q) => $q->whereNull('company_id'), fn ($q) => $q->where('company_id', $companyId))
                    ->orderBy('created_at')->first();
                if ($mailbox !== null && InboxRoute::query()->where('mailbox_id', $mailbox->id)->where('key', 'like', self::KEY.'%')->exists()) {
                    return $mailbox->address;
                }
                $local = $this->freeLocal($slug);
                if ($mailbox === null) {
                    $mailbox = Mailbox::create([
                        'company_id' => $companyId,
                        'name' => mb_substr($name, 0, 80),
                        'kind' => Mailbox::KIND_FORWARDING,
                        'address' => self::address($local),
                        'status' => Mailbox::STATUS_ACTIVE,
                    ]);
                    $this->audit->record('inbox.mailbox.created', 'mailbox', $mailbox->id, $companyId, ['after' => ['name' => $mailbox->name, 'automatic' => true]]);
                }
                $this->attach($mailbox, $local);

                return $mailbox->address;
            });
        });
    }

    private static function clean(string $text): string
    {
        $text = strtolower(trim($text));
        $text = (string) preg_replace('/[^a-z0-9]+/', '-', $text);

        return trim($text, '-');
    }
}
