<?php

declare(strict_types=1);

namespace DimePayments\Sdk\DataObjects;

use DimePayments\Sdk\Resources\Customers;
use DimePayments\Sdk\Support\Arr;

/**
 * What removing a customer cancelled: how many of their recurring payments,
 * subscriptions and recurring invoice schedules with the merchant were ended.
 *
 * Nothing here is restarted by {@see Customers::restore()}.
 */
final class CancelledSchedules
{
    public function __construct(
        public readonly ?int $recurringPayments,
        public readonly ?int $subscriptions,
        public readonly ?int $recurringInvoices,
    ) {}

    /**
     * @param  array<string, mixed>  $data
     */
    public static function fromArray(array $data): self
    {
        return new self(
            recurringPayments: Arr::int($data, 'recurring_payments'),
            subscriptions: Arr::int($data, 'subscriptions'),
            recurringInvoices: Arr::int($data, 'recurring_invoices'),
        );
    }
}
