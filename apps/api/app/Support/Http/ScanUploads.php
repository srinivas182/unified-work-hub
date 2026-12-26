<?php

declare(strict_types=1);

namespace App\Support\Http;

use App\Support\Files\MalwareScanner;
use App\Support\Files\ScannerUnavailable;
use App\Support\Security\SecurityAlerts;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Log;
use Symfony\Component\HttpFoundation\Response;

/**
 * Every file uploaded to the API is checked for malware before any code sees
 * it (Sprint 54C, ADR-0153). Infected files are refused and the attempt is
 * logged; nothing is stored. When the scanner is set up but can't be reached,
 * uploads wait (fail closed) rather than letting an unchecked file through.
 */
final readonly class ScanUploads
{
    public function __construct(private MalwareScanner $scanner) {}

    /** @param Closure(Request): Response $next */
    public function handle(Request $request, Closure $next): Response
    {
        $files = self::flatten($request->allFiles());
        if ($files === [] || ! $this->scanner->enabled()) {
            return $next($request);
        }
        foreach ($files as $file) {
            if (! $file->isValid()) {
                continue; // the form request reports it
            }
            try {
                $result = $this->scanner->scan((string) file_get_contents($file->getRealPath()));
            } catch (ScannerUnavailable $e) {
                Log::error('Upload refused: malware scanner unavailable.', ['error' => $e->getMessage()]);
                SecurityAlerts::raise('malware.scanner_down', 'high', 'The malware scanner can’t be reached: uploads are waiting', [], null);
                throw new ProblemException(503, 'scanner-unavailable', 'Can’t check files right now',
                    'We check every file for viruses before saving it, and the checker is busy. Please try again in a few minutes.',
                    ['retry_after' => 60], ['Retry-After' => '60']);
            }
            if (! $result->clean) {
                Log::warning('Upload refused: malware found.', ['threat' => $result->threat, 'name' => mb_substr($file->getClientOriginalName(), 0, 120), 'path' => $request->path()]);
                SecurityAlerts::raise('malware.upload', 'high', 'Someone tried to upload a file with malware', ['threat' => $result->threat, 'path' => mb_substr($request->path(), 0, 100)]);
                throw new ProblemException(422, 'file-infected', 'This file has a virus',
                    "“{$file->getClientOriginalName()}” contains malware ({$result->threat}), so we didn’t save it. Delete it, and scan the computer it came from.");
            }
        }

        return $next($request);
    }

    /**
     * @param  array<mixed>  $files
     * @return list<UploadedFile>
     */
    private static function flatten(array $files): array
    {
        $out = [];
        array_walk_recursive($files, function (mixed $f) use (&$out): void {
            if ($f instanceof UploadedFile) {
                $out[] = $f;
            }
        });

        return $out;
    }
}
