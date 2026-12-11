<?php

declare(strict_types=1);

namespace DimePayments\Sdk\Exceptions;

use Throwable;

/**
 * HTTP 503 with code `processor_unreachable`: the API could not reach the
 * payment processor, so the request was never sent to it. Nothing was charged,
 * refunded or voided.
 *
 * It is safe to send again, with the same `Idempotency-Key` (the API frees the
 * key on this answer), after `getRetryAfter()` seconds. Set
 * `Config::$maxProcessorRetries` to have the SDK do that for you.
 *
 * A 503 without this code (an older server, a maintenance page) is a plain
 * {@see ServerException}.
 */
class ProcessorUnreachableException extends ServerException
{
    public const ERROR_CODE = 'processor_unreachable';

    /**
     * @param  array<string, mixed>  $responseBody
     */
    public function __construct(
        string $message,
        public readonly ?int $retryAfter = null,
        ?int $statusCode = 503,
        array $responseBody = [],
        ?Throwable $previous = null,
    ) {
        parent::__construct($message, $statusCode, $responseBody, $previous);
    }

    /**
     * Seconds the API asked us to wait before trying again, from the Retry-After header.
     */
    public function getRetryAfter(): ?int
    {
        return $this->retryAfter;
    }
}
