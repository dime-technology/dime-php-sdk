<?php

declare(strict_types=1);

use DimePayments\Sdk\DataObjects\CancelledSchedules;
use DimePayments\Sdk\DataObjects\Customer;
use DimePayments\Sdk\DataObjects\CustomerRemovalResult;
use DimePayments\Sdk\DataObjects\MessageResult;

it('creates a customer and returns a typed customer', function () {
    [$client, $history] = fakeClient([
        jsonResponse(['data' => [
            'uuid' => 'cus-abc-123',
            'first_name' => 'Jane',
            'last_name' => 'Doe',
            'email' => 'jane@example.com',
            'phone' => '5551234567',
            'addr1' => '12 Street Ave',
            'city' => 'Boulder',
            'state' => 'CO',
            'zip' => '80302',
            'country' => 'US',
        ]]),
    ]);

    $customer = $client->customers->create('000010', [
        'first_name' => 'Jane',
        'last_name' => 'Doe',
        'email' => 'jane@example.com',
    ]);

    expect($customer)->toBeInstanceOf(Customer::class)
        ->and($customer->uuid)->toBe('cus-abc-123')
        ->and($customer->firstName)->toBe('Jane')
        ->and($customer->lastName)->toBe('Doe')
        ->and($customer->email)->toBe('jane@example.com')
        ->and($customer->city)->toBe('Boulder');

    // Request was wrapped in the data envelope with the sid merged in.
    $sent = sentJson($history);
    expect($sent)->toBe([
        'data' => ['sid' => '000010', 'first_name' => 'Jane', 'last_name' => 'Doe', 'email' => 'jane@example.com'],
    ]);
});

it('paginates customers across cursors', function () {
    [$client] = fakeClient([
        jsonResponse([
            'data' => [['uuid' => 'cus-1', 'first_name' => 'Jane', 'last_name' => 'Doe']],
            'links' => ['next' => 'http://x/api/customer/list?cursor=page2'],
            'meta' => ['per_page' => 500, 'next_cursor' => 'page2', 'prev_cursor' => null],
        ]),
        jsonResponse([
            'data' => [['uuid' => 'cus-2', 'first_name' => 'John', 'last_name' => 'Smith']],
            'meta' => ['per_page' => 500, 'next_cursor' => null, 'prev_cursor' => 'page1'],
        ]),
    ]);

    $page = $client->customers->list('000010');

    expect($page->count())->toBe(1)
        ->and($page->hasMore())->toBeTrue()
        ->and($page->perPage)->toBe(500);

    $all = iterator_to_array($page->autoPaging());
    expect($all)->toHaveCount(2)
        ->and($all[0])->toBeInstanceOf(Customer::class)
        ->and($all[0]->uuid)->toBe('cus-1')
        ->and($all[1]->uuid)->toBe('cus-2');
});

it('shows a customer sending filters under the filters envelope key', function () {
    [$client, $history] = fakeClient([
        jsonResponse(['data' => [
            'uuid' => 'cus-abc-123',
            'first_name' => 'Jane',
            'last_name' => 'Doe',
            'email' => 'jane@example.com',
        ]]),
    ]);

    $customer = $client->customers->show('000010', ['uuid' => 'cus-abc-123']);

    expect($customer->uuid)->toBe('cus-abc-123')
        ->and($customer->firstName)->toBe('Jane');

    expect(sentJson($history))->toBe([
        'data' => ['sid' => '000010'],
        'filters' => ['uuid' => 'cus-abc-123'],
    ]);
});

it('reads whether a customer is off the merchant list, and null when the API does not say', function () {
    [$client] = fakeClient([
        jsonResponse(['data' => ['uuid' => 'cus-1', 'removed' => true]]),
        jsonResponse(['data' => ['uuid' => 'cus-2', 'removed' => false]]),
        jsonResponse(['data' => ['uuid' => 'cus-3']]),
    ]);

    expect($client->customers->show('000010', ['uuid' => 'cus-1'])->removed)->toBeTrue()
        ->and($client->customers->show('000010', ['uuid' => 'cus-2'])->removed)->toBeFalse()
        ->and($client->customers->show('000010', ['uuid' => 'cus-3'])->removed)->toBeNull();
});

it('filters the list by removed, sending false rather than dropping it', function () {
    [$client, $history] = fakeClient([
        jsonResponse(['data' => [['uuid' => 'cus-1', 'removed' => true]], 'meta' => ['next_cursor' => null]]),
        jsonResponse(['data' => [['uuid' => 'cus-2', 'removed' => false]], 'meta' => ['next_cursor' => null]]),
    ]);

    $removed = $client->customers->list('000010', ['removed' => true]);
    $listed = $client->customers->list('000010', ['removed' => false]);

    expect($removed->data[0]->removed)->toBeTrue()
        ->and($listed->data[0]->removed)->toBeFalse()
        ->and(sentJson($history, 0))
        ->toBe(['data' => ['sid' => '000010'], 'filters' => ['removed' => true]])
        ->and(sentJson($history, 1))
        ->toBe(['data' => ['sid' => '000010'], 'filters' => ['removed' => false]]);
});

it('returns what a removal changed, and still reads as a message result', function () {
    [$client, $history] = fakeClient([
        jsonResponse(['data' => [
            'message' => 'Customer removed successfully',
            'was_on_your_list' => true,
            'cancelled' => ['recurring_payments' => 1, 'subscriptions' => 0, 'recurring_invoices' => 2],
        ]]),
    ]);

    $result = $client->customers->delete('000010', ['uuid' => 'cus-1']);

    expect($result)->toBeInstanceOf(CustomerRemovalResult::class)
        ->toBeInstanceOf(MessageResult::class)
        ->and($result->message)->toBe('Customer removed successfully')
        ->and($result->wasOnYourList)->toBeTrue()
        ->and($result->cancelled)->toBeInstanceOf(CancelledSchedules::class)
        ->and($result->cancelled->recurringPayments)->toBe(1)
        ->and($result->cancelled->subscriptions)->toBe(0)
        ->and($result->cancelled->recurringInvoices)->toBe(2)
        ->and(sentJson($history))->toBe(['data' => ['sid' => '000010'], 'filters' => ['uuid' => 'cus-1']])
        ->and($history[0]['request']->getUri()->getPath())->toEndWith('customer/delete');
});

it('reads a removal from an API that predates the new fields', function () {
    [$client] = fakeClient([
        jsonResponse(['data' => ['message' => 'Customer removed successfully']]),
    ]);

    $result = $client->customers->delete('000010', ['uuid' => 'cus-1']);

    expect($result->message)->toBe('Customer removed successfully')
        ->and($result->wasOnYourList)->toBeNull()
        ->and($result->cancelled)->toBeNull();
});

it('restores a customer with a POST to customer/restore', function () {
    [$client, $history] = fakeClient([
        jsonResponse(['data' => ['message' => 'Customer added back to your list. Anything cancelled when they were removed stays cancelled.']]),
    ]);

    $result = $client->customers->restore('000010', ['email' => 'jane@example.com']);

    expect($result)->toBeInstanceOf(MessageResult::class)
        ->and($result->message)->toStartWith('Customer added back to your list.')
        ->and($history[0]['request']->getMethod())->toBe('POST')
        ->and($history[0]['request']->getUri()->getPath())->toEndWith('customer/restore')
        ->and(sentJson($history))->toBe(['data' => ['sid' => '000010'], 'filters' => ['email' => 'jane@example.com']]);
});

it('carries the warnings a create returns, including a removed customer not put back', function () {
    [$client] = fakeClient([
        jsonResponse([
            'data' => ['uuid' => 'cus-1', 'first_name' => 'Jane', 'removed' => true],
            'warnings' => ['removed' => 'This customer is on your list as removed, so their details were saved but they were not put back on it.'],
        ]),
        jsonResponse(['data' => ['uuid' => 'cus-2', 'first_name' => 'John']]),
    ]);

    $removed = $client->customers->create('000010', ['first_name' => 'Jane', 'last_name' => 'Doe', 'email' => 'jane@example.com']);
    $fresh = $client->customers->create('000010', ['first_name' => 'John', 'last_name' => 'Smith', 'email' => 'john@example.com']);

    expect($removed->removed)->toBeTrue()
        ->and($removed->warnings)->toHaveKey('removed')
        ->and($removed->warnings['removed'])->toStartWith('This customer is on your list as removed')
        ->and($fresh->warnings)->toBe([]);
});

it('sends your own customer id on create and reads it back', function () {
    [$client, $history] = fakeClient([
        jsonResponse(['data' => ['uuid' => 'cus-1', 'first_name' => 'Jane', 'last_name' => 'Doe', 'external_id_one' => 'CRM-4417']]),
    ]);

    $customer = $client->customers->create('000010', [
        'first_name' => 'Jane',
        'last_name' => 'Doe',
        'email' => 'jane@example.com',
        'external_id_one' => 'CRM-4417',
    ]);

    expect(sentJson($history)['data']['external_id_one'])->toBe('CRM-4417')
        ->and($customer->externalIdOne)->toBe('CRM-4417');
});

it('reads a missing or null customer id as null', function () {
    expect(Customer::fromArray(['uuid' => 'cus-1'])->externalIdOne)->toBeNull()
        ->and(Customer::fromArray(['uuid' => 'cus-1', 'external_id_one' => null])->externalIdOne)->toBeNull();
});

it('changes your customer id on update', function () {
    [$client, $history] = fakeClient([
        jsonResponse(['data' => ['uuid' => 'cus-1', 'external_id_one' => 'CRM-5001']]),
    ]);

    $customer = $client->customers->update('000010', ['uuid' => 'cus-1'], ['external_id_one' => 'CRM-5001']);

    expect(sentJson($history)['data']['external_id_one'])->toBe('CRM-5001')
        ->and($customer->externalIdOne)->toBe('CRM-5001');
});

it('sends an explicit null to clear your customer id, rather than dropping it', function () {
    [$client, $history] = fakeClient([
        jsonResponse(['data' => ['uuid' => 'cus-1', 'external_id_one' => null]]),
    ]);

    $client->customers->update('000010', ['uuid' => 'cus-1'], ['first_name' => 'Jane', 'city' => null, 'external_id_one' => null]);

    $data = sentJson($history)['data'];

    expect($data)->toHaveKey('external_id_one')
        ->and($data['external_id_one'])->toBeNull()
        // Every other null is still dropped.
        ->and($data)->not->toHaveKey('city');
});

it('leaves your customer id alone when an update does not mention it', function () {
    [$client, $history] = fakeClient([
        jsonResponse(['data' => ['uuid' => 'cus-1']]),
    ]);

    $client->customers->update('000010', ['uuid' => 'cus-1'], ['first_name' => 'Jane']);

    expect(sentJson($history)['data'])->not->toHaveKey('external_id_one');
});
