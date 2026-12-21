<?php

declare(strict_types=1);

use Tests\RefreshDatabaseAsOwner;
use Tests\TestCase;

pest()->extend(TestCase::class)->use(RefreshDatabaseAsOwner::class)->in('Feature');
pest()->extend(TestCase::class)->in('Unit');
