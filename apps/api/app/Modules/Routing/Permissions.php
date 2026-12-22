<?php

declare(strict_types=1);

namespace App\Modules\Routing;

/** Permission names declared in module.json, as constants. */
final class Permissions
{
    public const RULES = 'routing.rule.manage';

    public const SORT = 'routing.request.sort';

    public const SKILLS = 'routing.skill.manage';

    /** How the person who gets the job in a company is chosen. */
    public const STRATEGIES = ['none', 'workload', 'turns', 'skill'];

    /** With several companies on one rule: all of them (linked jobs), or one by turns or by workload. */
    public const PICKS = ['all', 'turns', 'workload'];

    public const CHANNELS = ['email', 'whatsapp'];
}
