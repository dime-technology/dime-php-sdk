<?php

declare(strict_types=1);

namespace DimePayments\Sdk\DataObjects;

use DimePayments\Sdk\Support\Arr;

/**
 * One fund's share of a {@see Transaction}: one entry per fund the gift went to.
 *
 * `amount` leaves out any processing fee the payer covered, so the parts add up
 * to the gift. It is a decimal string, like every amount in this SDK.
 */
final class DesignationPart
{
    public function __construct(
        public readonly ?Designation $item,
        public readonly ?string $amount,
    ) {}

    /**
     * @param  array<string, mixed>  $data
     */
    public static function fromArray(array $data): self
    {
        return new self(
            item: Designation::fromKey($data, 'item'),
            amount: Arr::string($data, 'amount'),
        );
    }
}
