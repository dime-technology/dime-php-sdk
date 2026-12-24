<?php

declare(strict_types=1);

namespace DimePayments\Sdk\DataObjects;

use DimePayments\Sdk\Resources\Customers;
use DimePayments\Sdk\Support\Arr;

/**
 * A customer record as returned by the customer endpoints (list, show, create,
 * update).
 *
 * The `uuid` uniquely identifies the customer for a merchant and is the
 * preferred way to reference one in subsequent requests.
 *
 * `removed` is true when the merchant has taken the customer off their list,
 * with {@see Customers::delete()} or on their own screen, and
 * {@see Customers::restore()} puts them back. It is null against an API that
 * predates it.
 *
 * `warnings` is only filled on a create: each key is a field that was not
 * saved (`phone`, `address`) or an action that was not taken (`removed`: the
 * customer is one the merchant removed, and creating them again did not put
 * them back), and its value says why. Empty when everything was saved.
 *
 * `externalIdOne` is the calling merchant's own ID for the customer, or null
 * when they have not given one. Another merchant's ID for the same person is
 * never returned.
 */
final class Customer
{
    public function __construct(
        public readonly ?string $uuid,
        public readonly ?string $firstName,
        public readonly ?string $lastName,
        public readonly ?string $phone,
        public readonly ?string $email,
        public readonly ?string $addr1,
        public readonly ?string $addr2,
        public readonly ?string $addr3,
        public readonly ?string $city,
        public readonly ?string $state,
        public readonly ?string $zip,
        public readonly ?string $country,
        public readonly ?bool $removed = null,
        /** @var array<string, string> */
        public readonly array $warnings = [],
        public readonly ?string $externalIdOne = null,
    ) {}

    /**
     * @param  array<string, mixed>  $data
     * @param  array<string, mixed>  $warnings  The response's top-level `warnings`, if any.
     */
    public static function fromArray(array $data, array $warnings = []): self
    {
        return new self(
            uuid: Arr::string($data, 'uuid'),
            firstName: Arr::string($data, 'first_name'),
            lastName: Arr::string($data, 'last_name'),
            phone: Arr::string($data, 'phone'),
            email: Arr::string($data, 'email'),
            addr1: Arr::string($data, 'addr1'),
            addr2: Arr::string($data, 'addr2'),
            addr3: Arr::string($data, 'addr3'),
            city: Arr::string($data, 'city'),
            state: Arr::string($data, 'state'),
            zip: Arr::string($data, 'zip'),
            country: Arr::string($data, 'country'),
            removed: isset($data['removed']) ? (bool) $data['removed'] : null,
            warnings: array_map(strval(...), array_filter($warnings, is_scalar(...))),
            externalIdOne: Arr::string($data, 'external_id_one'),
        );
    }
}
