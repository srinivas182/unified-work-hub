<?php

declare(strict_types=1);

namespace App\Modules\Bookings;

/** Bookings permissions (declared in module.json, ADR-0020, ADR-0121). */
final class Permissions
{
    /** See the company's bookings, and book clients in. */
    public const VIEW = 'bookings.booking.view';

    /** Set up the booking page and what can be booked. */
    public const MANAGE = 'bookings.page.manage';
}
