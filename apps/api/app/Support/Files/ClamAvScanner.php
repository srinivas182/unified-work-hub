<?php

declare(strict_types=1);

namespace App\Support\Files;

/**
 * ClamAV's clamd over TCP (Sprint 54C, ADR-0153), using INSTREAM: the bytes
 * are streamed in chunks and clamd answers `stream: OK` or
 * `stream: <signature> FOUND`. The file never touches clamd's disk, and the
 * service runs inside the cluster with no outside access but signature updates.
 */
final readonly class ClamAvScanner implements MalwareScanner
{
    private const CHUNK = 64 * 1024;

    public function enabled(): bool
    {
        return (string) config('uwh.files.clamav_host') !== '';
    }

    public function scan(string $bytes): ScanResult
    {
        $host = (string) config('uwh.files.clamav_host');
        $port = (int) config('uwh.files.clamav_port', 3310);
        $timeout = (float) config('uwh.files.clamav_timeout', 30);
        $socket = @stream_socket_client("tcp://{$host}:{$port}", $errno, $error, min($timeout, 5));
        if ($socket === false) {
            throw new ScannerUnavailable("Malware scanner unreachable: {$error}");
        }
        stream_set_timeout($socket, (int) ceil($timeout));
        try {
            fwrite($socket, "zINSTREAM\0");
            $length = strlen($bytes);
            for ($offset = 0; $offset < $length; $offset += self::CHUNK) {
                $chunk = substr($bytes, $offset, self::CHUNK);
                fwrite($socket, pack('N', strlen($chunk)).$chunk);
            }
            fwrite($socket, pack('N', 0));
            $reply = trim((string) stream_get_contents($socket), "\0\r\n ");
        } finally {
            fclose($socket);
        }

        return self::verdict($reply);
    }

    /** Reads clamd's reply line. */
    public static function verdict(string $reply): ScanResult
    {
        if (str_ends_with($reply, ' OK')) {
            return ScanResult::clean();
        }
        if (preg_match('/:\s*(.+)\s+FOUND$/', $reply, $m) === 1) {
            return ScanResult::infected(trim($m[1]));
        }

        throw new ScannerUnavailable('Malware scanner gave no verdict: '.mb_substr($reply, 0, 200));
    }
}
