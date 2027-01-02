<?php

declare(strict_types=1);

namespace App\Modules\Purchasing;

/** Purchasing permissions (declared in module.json, ADR-0020). */
final class Permissions
{
    /** Check and confirm supplier invoices. */
    public const INVOICES = 'purchasing.invoice.manage';

    /** Ask to buy something (everyone who works in the company, by default). */
    public const REQUEST = 'purchasing.request.create';

    /** See every request and order in the company. */
    public const VIEW = 'purchasing.purchase.view';

    /** Turn approved requests into purchase orders and send them. */
    public const ORDER = 'purchasing.order.manage';

    /** Record goods that arrived. */
    public const RECEIVE = 'purchasing.goods.receive';

    /** Add and change the group's suppliers. */
    public const SUPPLIERS = 'purchasing.supplier.manage';

    public const SETTINGS = 'purchasing.settings.manage';

    /** See what we owe suppliers and what's to pay (Sprint R3). */
    public const PAY_VIEW = 'purchasing.payment.view';

    /** Get supplier invoices ready to pay, make bank batches and mark them paid (Sprint R3). */
    public const PAY = 'purchasing.payment.manage';
}
