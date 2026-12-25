<?php

declare(strict_types=1);

namespace App\Modules\Drives\Clouds;

use App\Support\Http\ProblemException;

/** The two Drives people can connect (Sprint 45C). */
final readonly class Clouds
{
    public function __construct(private GoogleDrive $google, private OneDrive $onedrive) {}

    public function get(string $key): Cloud
    {
        return match ($key) {
            'google' => $this->google,
            'microsoft' => $this->onedrive,
            default => throw new ProblemException(422, 'unknown-drive', 'Unknown Drive', 'Choose OneDrive or Google Drive.'),
        };
    }

    /** @return list<Cloud> */
    public function all(): array
    {
        return [$this->onedrive, $this->google];
    }
}
