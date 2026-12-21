<?php

declare(strict_types=1);

namespace Tests;

use Illuminate\Foundation\Application;

/** Boots the application in the control-plane role (ADR-0015). */
abstract class ControlPlaneTestCase extends TestCase
{
    public function createApplication(): Application
    {
        self::setRole('control-plane');

        try {
            return parent::createApplication();
        } finally {
            self::setRole('cell');
        }
    }

    private static function setRole(string $role): void
    {
        putenv("UWH_ROLE={$role}");
        $_ENV['UWH_ROLE'] = $role;
        $_SERVER['UWH_ROLE'] = $role;
    }
}
