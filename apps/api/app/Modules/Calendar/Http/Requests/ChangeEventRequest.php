<?php

declare(strict_types=1);

namespace App\Modules\Calendar\Http\Requests;

/** Moving or changing a calendar event: every field is optional. */
final class ChangeEventRequest extends EventRequest
{
    protected bool $creating = false;
}
