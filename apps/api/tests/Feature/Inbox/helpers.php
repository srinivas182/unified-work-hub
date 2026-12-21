<?php

declare(strict_types=1);

use App\Support\Security\RequestSignature;
use Illuminate\Testing\TestResponse;

/** A raw MIME email for tests. */
function mimeEmail(array $o = []): string
{
    $o = [...[
        'from' => 'Thandi Mokoena <thandi@client.co.za>',
        'to' => 'info@ekasi.co.za',
        'subject' => 'Printer offline at reception',
        'id' => bin2hex(random_bytes(6)).'@client.co.za',
        'in_reply_to' => null,
        'text' => "Hi team,\nThe printer at reception is offline again.\nThandi",
        'html' => null,
        'attachment' => null,
        'headers' => [],
    ], ...$o];
    $lines = [
        "From: {$o['from']}",
        "To: {$o['to']}",
        "Subject: {$o['subject']}",
        "Message-ID: <{$o['id']}>",
        'Date: '.now()->subMinute()->toRfc2822String(),
        'MIME-Version: 1.0',
    ];
    if ($o['in_reply_to'] !== null) {
        $lines[] = "In-Reply-To: <{$o['in_reply_to']}>";
        $lines[] = "References: <{$o['in_reply_to']}>";
    }
    foreach ($o['headers'] as $header) {
        $lines[] = $header;
    }
    $b = 'b'.bin2hex(random_bytes(4));
    $lines[] = "Content-Type: multipart/mixed; boundary=\"{$b}\"";
    $body = "--{$b}\r\nContent-Type: text/plain; charset=utf-8\r\n\r\n{$o['text']}\r\n";
    if ($o['html'] !== null) {
        $body .= "--{$b}\r\nContent-Type: text/html; charset=utf-8\r\n\r\n{$o['html']}\r\n";
    }
    if ($o['attachment'] !== null) {
        [$name, $content] = $o['attachment'];
        $body .= "--{$b}\r\nContent-Type: application/pdf; name=\"{$name}\"\r\nContent-Disposition: attachment; filename=\"{$name}\"\r\nContent-Transfer-Encoding: base64\r\n\r\n".chunk_split(base64_encode($content))."\r\n";
    }
    $body .= "--{$b}--\r\n";

    return implode("\r\n", $lines)."\r\n\r\n".$body;
}

/** Email delivered by the edge's email worker to a forwarding address (signed, key id `edge`). */
function fromEdge(string $to, string $raw, ?string $key = null, string $path = '/internal/v1/inbox/inbound'): TestResponse
{
    $headers = RequestSignature::headers('edge', $key ?? (string) config('uwh.edge.key'), 'POST', $path, $raw);
    $server = collect($headers)->mapWithKeys(fn (string $v, string $k): array => ['HTTP_'.strtoupper(str_replace('-', '_', $k)) => $v])
        ->merge(['CONTENT_TYPE' => 'message/rfc822', 'HTTP_ACCEPT' => 'application/json', 'HTTP_X_UWH_MAIL_TO' => $to])->all();

    return test()->call('POST', $path, [], [], [], $server, $raw);
}
