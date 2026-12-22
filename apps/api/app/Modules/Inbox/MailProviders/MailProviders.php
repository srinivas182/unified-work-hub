<?php

declare(strict_types=1);

namespace App\Modules\Inbox\MailProviders;

use App\Support\Http\ProblemException;

/** Looks up a provider by its key (`microsoft`, `google`). */
final readonly class MailProviders
{
    /** @var array<string, MailProvider> */
    private array $providers;

    public function __construct(MicrosoftMail $microsoft, GoogleMail $google, ImapMail $imap)
    {
        $this->providers = [$microsoft->key() => $microsoft, $google->key() => $google, $imap->key() => $imap];
    }

    public function get(string $key): MailProvider
    {
        return $this->providers[$key] ?? throw new ProblemException(422, 'unknown-provider', 'Unknown provider', 'We can connect Microsoft 365, Google or IMAP mailboxes.');
    }

    /** @return array<string, bool> provider key => ready to connect (sign-in providers only) */
    public function available(): array
    {
        return array_map(fn (MailProvider $p): bool => $p->configured(), array_diff_key($this->providers, ['imap' => true]));
    }
}
