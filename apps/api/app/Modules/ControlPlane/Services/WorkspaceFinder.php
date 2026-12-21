<?php

declare(strict_types=1);

namespace App\Modules\ControlPlane\Services;

use App\Modules\ControlPlane\Models\DirectoryHost;
use App\Modules\ControlPlane\Models\FinderEntry;
use App\Modules\ControlPlane\Notifications\YourWorkspaces;
use App\Support\Identifiers\Identifier;
use Illuminate\Support\Facades\Notification;

/**
 * "Find my workspace": emails the person the web addresses of every workspace
 * they belong to. The page never shows the result, so it can't be used to
 * discover accounts.
 */
final readonly class WorkspaceFinder
{
    public function __construct(private FinderHasher $hasher) {}

    public function find(string $input): void
    {
        $identifier = Identifier::parse($input);
        $hash = $identifier !== null ? $this->hasher->hash($input) : null;
        if ($identifier === null || $hash === null) {
            return;
        }

        $groupIds = FinderEntry::query()->where('identifier_hash', $hash)->pluck('group_id');
        $hosts = DirectoryHost::query()->whereIn('group_id', $groupIds)->where('is_primary', true)->orderBy('host')->pluck('host')->all();

        // Cell numbers: messages by WhatsApp arrive with the messaging sprint. Email only for now.
        if ($hosts === [] || $identifier->type !== 'email') {
            return;
        }

        Notification::route('mail', $identifier->value)->notify(new YourWorkspaces(array_values(array_map(strval(...), $hosts))));
    }
}
