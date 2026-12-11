<?php

declare(strict_types=1);

namespace DimePayments\Sdk\Exceptions;

/**
 * HTTP 504 (timed out after sending) or 502 with code `processor_no_answer`:
 * the request reached the payment processor but no usable answer came back.
 *
 * The request MAY have gone through. Never retry it blindly: check the
 * transaction (for example with `transactions->list()`) before deciding to
 * charge, refund or void again. A retry with the same `Idempotency-Key` only
 * replays this answer; a retry with a new key risks doing it twice. The SDK
 * never retries this on its own, whatever the configuration.
 *
 * A 502 or 504 without this code (an older server, a gateway in front of the
 * API) is a plain {@see ServerException}, retried under `maxRetries` like any
 * other 5xx.
 */
class ProcessorNoAnswerException extends ServerException
{
    public const ERROR_CODE = 'processor_no_answer';
}
