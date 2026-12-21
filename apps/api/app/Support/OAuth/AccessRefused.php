<?php

declare(strict_types=1);

namespace App\Support\OAuth;

/** The provider no longer accepts our access (password changed, access removed). Someone must connect again. */
final class AccessRefused extends \RuntimeException {}
