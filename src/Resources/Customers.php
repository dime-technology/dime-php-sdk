<?php

declare(strict_types=1);

namespace DimePayments\Sdk\Resources;

use DimePayments\Sdk\DataObjects\Customer;
use DimePayments\Sdk\DataObjects\CustomerRemovalResult;
use DimePayments\Sdk\DataObjects\MessageResult;
use DimePayments\Sdk\Pagination\CursorPage;

/**
 * Customer endpoints: listing, reading, creating, updating, removing and
 * restoring the customers belonging to a merchant.
 *
 * Every method takes the merchant `$sid` explicitly; remaining fields are
 * passed in `$attributes` (merged into the request's `data` envelope) or in
 * `$filters` (merged into the `filters` envelope). See each method's array
 * shape for the accepted keys.
 */
final class Customers extends AbstractResource
{
    /**
     * List customers for a merchant.
     *
     * Customers the merchant has removed are included, marked `removed`. Pass
     * `removed: true` for only those, or `removed: false` for only the ones
     * still on the list.
     *
     * @param  array{start_date?: string, end_date?: string, phone?: string, email?: string, removed?: bool}  $filters
     * @return CursorPage<Customer>
     */
    public function list(string $sid, array $filters = []): CursorPage
    {
        return $this->paginate(
            'GET',
            'customer/list',
            $this->envelope(['sid' => $sid], $filters),
            static fn (array $item): Customer => Customer::fromArray($item),
        );
    }

    /**
     * Show a single customer, located by exactly one of `phone`, `email`, or
     * `uuid`.
     *
     * @param  array{phone?: string, email?: string, uuid?: string}  $filters
     */
    public function show(string $sid, array $filters): Customer
    {
        $raw = $this->transport->request('GET', 'customer/show', $this->envelope(['sid' => $sid], $filters));

        return Customer::fromArray($raw['data'] ?? []);
    }

    /**
     * Create a customer. One of `phone` or `email` is required.
     *
     * Anything not saved comes back in the customer's `warnings`. That includes
     * `removed` when the customer is one the merchant took off their list:
     * their details are saved, but they stay removed until {@see restore()}.
     *
     * @param  array{
     *     first_name: string,
     *     last_name: string,
     *     company_name?: string,
     *     phone?: string,
     *     email?: string,
     *     addr1?: string,
     *     addr2?: string,
     *     addr3?: string,
     *     city?: string,
     *     state?: string,
     *     zip?: string,
     *     country?: string
     * }  $attributes
     */
    public function create(string $sid, array $attributes): Customer
    {
        $raw = $this->transport->request('POST', 'customer/create', $this->envelope(['sid' => $sid] + $attributes));

        return Customer::fromArray($raw['data'] ?? [], is_array($raw['warnings'] ?? null) ? $raw['warnings'] : []);
    }

    /**
     * Update a customer located by exactly one of `phone`, `email`, or `uuid`.
     * Note `phone` and `email` are not updatable and so are absent from the
     * attribute shape.
     *
     * @param  array{phone?: string, email?: string, uuid?: string}  $filters
     * @param  array{
     *     first_name?: string,
     *     last_name?: string,
     *     company_name?: string,
     *     addr1?: string,
     *     addr2?: string,
     *     addr3?: string,
     *     city?: string,
     *     state?: string,
     *     zip?: string,
     *     country?: string
     * }  $attributes
     */
    public function update(string $sid, array $filters, array $attributes): Customer
    {
        $raw = $this->transport->request('PATCH', 'customer/update', $this->envelope(['sid' => $sid] + $attributes, $filters));

        return Customer::fromArray($raw['data'] ?? []);
    }

    /**
     * Remove a customer, located by exactly one of `phone`, `email`, or `uuid`,
     * from the merchant's list.
     *
     * The customer record is kept, along with the merchant's addresses for
     * them, so {@see restore()} can put them back. Their recurring payments,
     * subscriptions and recurring invoice schedules with the merchant are
     * cancelled, and the result counts them.
     *
     * @param  array{phone?: string, email?: string, uuid?: string}  $filters
     */
    public function delete(string $sid, array $filters): CustomerRemovalResult
    {
        $raw = $this->transport->request('POST', 'customer/delete', $this->envelope(['sid' => $sid], $filters));

        return CustomerRemovalResult::fromArray($raw['data'] ?? $raw);
    }

    /**
     * Put a removed customer, located by exactly one of `phone`, `email`, or
     * `uuid`, back on the merchant's list.
     *
     * Nothing cancelled when they were removed is restarted. Calling it for a
     * customer who is already on the list succeeds and changes nothing; the
     * message says which happened. Needs the `customer:create` ability.
     *
     * @param  array{phone?: string, email?: string, uuid?: string}  $filters
     */
    public function restore(string $sid, array $filters): MessageResult
    {
        $raw = $this->transport->request('POST', 'customer/restore', $this->envelope(['sid' => $sid], $filters));

        return MessageResult::fromArray($raw['data'] ?? $raw);
    }
}
