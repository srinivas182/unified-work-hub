<?php

declare(strict_types=1);

namespace App\Modules\Integrations\Http\Controllers;

use App\Support\Platform\PlatformConfig;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

/** Platform keys pushed by the control plane when HQ changes them (signed, ADR-0043). */
final readonly class PlatformKeysController
{
    public function __construct(private PlatformConfig $platform) {}

    public function receive(Request $request): Response
    {
        $data = $request->validate(['settings' => ['present', 'array'], 'settings.*' => ['nullable', 'string', 'max:4000']]);
        $this->platform->store((array) $data['settings']);

        return response()->noContent();
    }
}
