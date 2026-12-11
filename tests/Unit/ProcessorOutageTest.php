<?php

declare(strict_types=1);

use DimePayments\Sdk\Config;
use DimePayments\Sdk\Exceptions\NotFoundException;
use DimePayments\Sdk\Exceptions\ProcessorNoAnswerException;
use DimePayments\Sdk\Exceptions\ProcessorUnreachableException;
use DimePayments\Sdk\Exceptions\ServerException;
use GuzzleHttp\Psr7\Response;
use Psr\Http\Message\RequestInterface;

function processorUnreachable(?string $retryAfter = '60'): Response
{
    return jsonResponse(
        ['data' => [
            'message' => 'We could not reach the payment processor, so nothing was sent. Try again shortly.',
            'code' => 'processor_unreachable',
            'retryable' => true,
        ]],
        503,
        $retryAfter === null ? [] : ['Retry-After' => $retryAfter],
    );
}

function processorNoAnswer(int $status = 504): Response
{
    return jsonResponse(['data' => [
        'message' => 'The payment processor did not answer. The request may have gone through.',
        'code' => 'processor_no_answer',
        'retryable' => false,
    ]], $status);
}

function chargeResponse(): Response
{
    return jsonResponse(['data' => ['transaction_number' => '1', 'pending' => false]]);
}

/**
 * The `Idempotency-Key` header on every recorded request, in order.
 *
 * @param  ArrayObject<int, array<string, mixed>>  $history
 * @return array<int, string|null>
 */
function sentIdempotencyKeys(ArrayObject $history): array
{
    return array_map(function (array $entry): ?string {
        /** @var RequestInterface $request */
        $request = $entry['request'];

        return $request->hasHeader('Idempotency-Key') ? $request->getHeaderLine('Idempotency-Key') : null;
    }, $history->getArrayCopy());
}

describe('error mapping', function () {
    it('maps a 503 processor_unreachable to ProcessorUnreachableException carrying Retry-After', function () {
        [$client] = fakeClient([processorUnreachable('60')]);

        try {
            $client->transactions->chargeAch('000010', ['amount' => 1]);
            $this->fail('Expected ProcessorUnreachableException');
        } catch (ProcessorUnreachableException $e) {
            expect($e)->toBeInstanceOf(ServerException::class)
                ->and($e->getStatusCode())->toBe(503)
                ->and($e->getRetryAfter())->toBe(60)
                ->and($e->getErrorCode())->toBe('processor_unreachable')
                ->and($e->isRetryable())->toBeTrue()
                ->and($e->getMessage())->toContain('nothing was sent');
        }
    });

    it('maps a 502 or 504 processor_no_answer to ProcessorNoAnswerException', function (int $status) {
        [$client] = fakeClient([processorNoAnswer($status)]);

        try {
            $client->transactions->refund('000010', ['amount' => 1, 'transaction_info_id' => 1]);
            $this->fail('Expected ProcessorNoAnswerException');
        } catch (ProcessorNoAnswerException $e) {
            expect($e)->toBeInstanceOf(ServerException::class)
                ->and($e->getStatusCode())->toBe($status)
                ->and($e->getErrorCode())->toBe('processor_no_answer')
                ->and($e->isRetryable())->toBeFalse();
        }
    })->with([502, 504]);

    it('maps a 502, 503 or 504 without a code (an older server) to a plain ServerException', function (int $status) {
        [$client] = fakeClient([jsonResponse(['message' => 'Server Error'], $status, ['Retry-After' => '60'])]);

        try {
            $client->transactions->chargeAch('000010', ['amount' => 1]);
            $this->fail('Expected ServerException');
        } catch (ServerException $e) {
            expect($e)->not->toBeInstanceOf(ProcessorUnreachableException::class)
                ->and($e)->not->toBeInstanceOf(ProcessorNoAnswerException::class)
                ->and($e->getStatusCode())->toBe($status)
                ->and($e->getErrorCode())->toBeNull()
                ->and($e->isRetryable())->toBeFalse();
        }
    })->with([502, 503, 504]);

    it('does not take a code meant for another status', function () {
        [$client] = fakeClient([jsonResponse(['data' => ['message' => 'x', 'code' => 'processor_unreachable', 'retryable' => true]], 500)]);

        expect(fn () => $client->transactions->chargeAch('000010', ['amount' => 1]))
            ->toThrow(fn (ServerException $e) => expect($e)->not->toBeInstanceOf(ProcessorUnreachableException::class));
    });

    it('surfaces no code and not retryable on other errors', function () {
        [$client] = fakeClient([jsonResponse(['data' => ['message' => 'No such Merchant']], 404)]);

        try {
            $client->transactions->show('000010', ['transaction_info_id' => 1]);
            $this->fail('Expected NotFoundException');
        } catch (NotFoundException $e) {
            expect($e->getErrorCode())->toBeNull()
                ->and($e->isRetryable())->toBeFalse();
        }
    });
});

describe('processor retries', function () {
    it('are off by default: a 503 processor_unreachable throws after one call', function () {
        // The defaults, including the general maxRetries of 2.
        [$client, $history] = fakeClient([processorUnreachable(), chargeResponse()], ['maxRetries' => 2]);

        expect(fn () => $client->transactions->chargeAch('000010', ['amount' => 1]))
            ->toThrow(ProcessorUnreachableException::class)
            ->and($history)->toHaveCount(1);
    });

    it('resend with the same key and honour Retry-After when enabled', function () {
        $slept = new ArrayObject;
        [$client, $history] = fakeClient(
            [processorUnreachable('5'), processorUnreachable('12'), chargeResponse()],
            ['maxProcessorRetries' => 3, 'sleeper' => function (float $seconds) use ($slept): void {
                $slept[] = $seconds;
            }],
        );

        $txn = $client->transactions->chargeAch('000010', ['amount' => 1], idempotencyKey: 'order-1234');

        expect($txn->transactionNumber)->toBe('1')
            ->and($history)->toHaveCount(3)
            ->and(sentIdempotencyKeys($history))->toBe(['order-1234', 'order-1234', 'order-1234'])
            ->and($slept->getArrayCopy())->toEqual([5, 12]);
    });

    it('cap the wait at the most the SDK will wait', function () {
        $slept = new ArrayObject;
        [$client] = fakeClient(
            [processorUnreachable('600'), chargeResponse()],
            ['maxProcessorRetries' => 1, 'sleeper' => function (float $seconds) use ($slept): void {
                $slept[] = $seconds;
            }],
        );

        $client->transactions->chargeAch('000010', ['amount' => 1]);

        expect($slept->getArrayCopy())->toEqual([Config::MAX_PROCESSOR_RETRY_DELAY]);
    });

    it('give up after the configured number of resends', function () {
        [$client, $history] = fakeClient(
            [processorUnreachable(), processorUnreachable(), processorUnreachable(), chargeResponse()],
            ['maxProcessorRetries' => 2, 'maxRetries' => 2],
        );

        expect(fn () => $client->transactions->chargeAch('000010', ['amount' => 1]))
            ->toThrow(ProcessorUnreachableException::class)
            ->and($history)->toHaveCount(3);
    });

    it('never resend a 502 or 504 processor_no_answer', function (int $status) {
        [$client, $history] = fakeClient(
            [processorNoAnswer($status), chargeResponse()],
            ['maxProcessorRetries' => 3, 'maxRetries' => 3],
        );

        expect(fn () => $client->transactions->chargeAch('000010', ['amount' => 1]))
            ->toThrow(ProcessorNoAnswerException::class)
            ->and($history)->toHaveCount(1);
    })->with([502, 504]);

    it('leave a 502 or 504 without a code to the general retries, on any method', function (int $status, Closure $call) {
        $slept = new ArrayObject;
        [$client, $history] = fakeClient(
            [jsonResponse(['message' => 'Gateway error'], $status), jsonResponse(['message' => 'Gateway error'], $status), chargeResponse()],
            ['maxRetries' => 2, 'sleeper' => function (float $seconds) use ($slept): void {
                $slept[] = $seconds;
            }],
        );

        $call($client);

        expect($history)->toHaveCount(3)
            ->and($slept)->toHaveCount(2);
    })->with([502, 504])->with([
        'POST' => [fn ($client) => $client->transactions->chargeAch('000010', ['amount' => 1])],
        'GET' => [fn ($client) => $client->transactions->show('000010', ['transaction_info_id' => 1])],
    ]);

    it('still throw a 502 or 504 without a code once the general retries run out', function (int $status) {
        [$client, $history] = fakeClient(
            [jsonResponse(['message' => 'Gateway error'], $status), jsonResponse(['message' => 'Gateway error'], $status)],
            ['maxRetries' => 1],
        );

        expect(fn () => $client->transactions->chargeAch('000010', ['amount' => 1]))
            ->toThrow(fn (ServerException $e) => expect($e)->not->toBeInstanceOf(ProcessorNoAnswerException::class))
            ->and($history)->toHaveCount(2);
    })->with([502, 504]);

    it('generate one key for a POST that has none, and send it on every attempt', function () {
        [$client, $history] = fakeClient(
            [processorUnreachable(), jsonResponse(['data' => ['token' => 'tok_1']])],
            ['maxProcessorRetries' => 1],
        );

        $client->transactions->tokenizeCard('000010', ['cardholder_name' => 'A', 'card_number' => '4111', 'expiration_date' => '01/30']);

        $keys = sentIdempotencyKeys($history);

        expect($keys)->toHaveCount(2)
            ->and($keys[0])->toMatch('/^[0-9a-f]{8}-[0-9a-f]{4}-4[0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}$/')
            ->and($keys[1])->toBe($keys[0]);
    });

    it('leave requests alone when off, or when they are not a POST or PATCH', function () {
        [$off, $offHistory] = fakeClient([jsonResponse(['data' => ['token' => 'tok_1']])]);
        $off->transactions->tokenizeCard('000010', ['cardholder_name' => 'A', 'card_number' => '4111', 'expiration_date' => '01/30']);

        [$on, $onHistory] = fakeClient([chargeResponse()], ['maxProcessorRetries' => 2]);
        $on->transactions->show('000010', ['transaction_info_id' => 1]);

        expect(sentIdempotencyKeys($offHistory))->toBe([null])
            ->and(sentIdempotencyKeys($onHistory))->toBe([null]);
    });

    it('leave a 503 without a code to the general retries, as before', function () {
        [$client, $history] = fakeClient(
            [jsonResponse(['message' => 'Service Unavailable'], 503), chargeResponse()],
            ['maxRetries' => 1],
        );

        $client->transactions->chargeAch('000010', ['amount' => 1]);

        expect($history)->toHaveCount(2);
    });
});
