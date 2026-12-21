<?php

declare(strict_types=1);

namespace DimePayments\Sdk\DataObjects;

use DimePayments\Sdk\Support\Arr;

/**
 * The response to removing a customer from a merchant's list.
 *
 * `wasOnYourList` is false when the customer had already been removed, so the
 * call changed nothing. `cancelled` counts the schedules the removal ended.
 *
 * It extends {@see MessageResult}, so `$result->message` still reads as before.
 * The extra fields are null against an API that predates them.
 */
final class CustomerRemovalResult extends MessageResult
{
    public function __construct(
        ?string $message,
        public readonly ?bool $wasOnYourList,
        public readonly ?CancelledSchedules $cancelled,
    ) {
        parent::__construct($message);
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public static function fromArray(array $data): self
    {
        $cancelled = Arr::arrayFrom($data, ['cancelled']);

        return new self(
            message: Arr::string($data, 'message'),
            wasOnYourList: isset($data['was_on_your_list']) ? (bool) $data['was_on_your_list'] : null,
            cancelled: $cancelled === [] ? null : CancelledSchedules::fromArray($cancelled),
        );
    }
}
