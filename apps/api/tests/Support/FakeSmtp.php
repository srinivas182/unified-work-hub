<?php

declare(strict_types=1);

namespace Tests\Support;

use App\Support\Mail\SmtpServer;

final class FakeSmtp extends SmtpServer
{
    public ?string $problem = null;

    public array $sent = [];

    public function problem(string $host, int $port, string $encryption, string $username, string $password): ?string
    {
        return $this->problem;
    }

    public function sendRaw(string $host, int $port, string $encryption, string $username, string $password, string $from, string $mime): void
    {
        $this->sent[] = compact('host', 'port', 'encryption', 'from', 'mime') + ['to' => SmtpServer::recipients($mime)];
    }
}
