<?php

declare(strict_types=1);

namespace App\Support\Files;

use RuntimeException;

/** The malware scanner couldn't be reached or gave no answer. */
final class ScannerUnavailable extends RuntimeException {}
