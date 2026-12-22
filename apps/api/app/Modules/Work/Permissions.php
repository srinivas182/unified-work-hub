<?php

declare(strict_types=1);

namespace App\Modules\Work;

/** Permission names declared in module.json, as constants (checked by a test). */
final class Permissions
{
    public const JOB_VIEW = 'work.job.view';

    public const JOB_VIEW_OWN = 'work.job.view-own';

    public const JOB_CREATE = 'work.job.create';

    public const JOB_UPDATE = 'work.job.update';

    public const JOB_UPDATE_OWN = 'work.job.update-own';

    public const JOB_ASSIGN = 'work.job.assign';

    public const JOB_ARCHIVE = 'work.job.archive';

    public const JOB_SHARE = 'work.job.share';

    public const JOB_ORDER = 'work.job.order';

    public const JOB_TRANSFER = 'work.job.transfer';

    public const COMMENT_CREATE = 'work.comment.create';

    /** Hidden field: internal notes, never shown to guests. */
    public const COMMENT_INTERNAL = 'work.comment.internal';

    public const TYPE_MANAGE = 'work.type.manage';

    public const VIEW_SHARE = 'work.view.share';
}
