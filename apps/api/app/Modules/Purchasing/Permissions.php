<?php

declare(strict_types=1);

namespace App\Modules\Purchasing;

/** Purchasing permissions (declared in module.json, ADR-0020). */
final class Permissions
{
    /** Ask to buy something (everyone who works in the company, by default). */
    public const REQUEST = 'purchasing.request.create';

    /** See every request and order in the company. */
    public const VIEW = 'purchasing.purchase.view';

    /** Turn approved requests into purchase orders and send them. */
    public const ORDER = 'purchasing.order.manage';

    /** Record goods that arrived. */
    public const RECEIVE = 'purchasing.goods.receive';

    public const SETTINGS = 'purchasing.settings.manage';
}
