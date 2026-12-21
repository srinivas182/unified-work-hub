<?php

declare(strict_types=1);

namespace App\Support\Mail;

/**
 * Whose name, logo and colour an email carries (Sprint 8): the company the
 * email is about, or the group. Captured when the email is queued, because
 * queued jobs have no workspace context. Serialisable on purpose.
 */
final readonly class MailBrand
{
    public function __construct(
        public string $name,
        public ?string $logoUrl = null,
        public ?string $color = null,
    ) {}

    /** The platform's own look, for emails sent before a workspace exists. */
    public static function platform(): self
    {
        return new self((string) config('app.name', 'Unified Work Hub'));
    }

    /** @return array{name: string, logo_url: string|null, color: string} */
    public function toView(): array
    {
        $color = $this->color !== null && preg_match('/^#[0-9A-Fa-f]{6}$/', $this->color) === 1 ? $this->color : '#1F4FD8';

        return ['name' => $this->name, 'logo_url' => $this->logoUrl, 'color' => $color];
    }
}
