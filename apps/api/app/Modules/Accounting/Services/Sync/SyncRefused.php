<?php

declare(strict_types=1);

namespace App\Modules\Accounting\Services\Sync;

/** The other system understood the request but refused it (a validation error), with its reason in plain words. */
final class SyncRefused extends \RuntimeException {}
