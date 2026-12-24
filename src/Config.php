<?php

declare(strict_types=1);

namespace DimePayments\Sdk;

use Closure;
use GuzzleHttp\Client as GuzzleClient;

/**
 * Immutable configuration for the SDK client.
 */
final class Config
{
    public const DEFAULT_BASE_URL = 'https://app.dimepayments.com';

    public const VERSION = '1.11.0';

    /**
     * The longest the SDK waits between two attempts at a request the payment
     * processor could not be reached for, whatever Retry-After asks for.
     */
    public const MAX_PROCESSOR_RETRY_DELAY = 60;

    /**
     * @param  string  $token  Sanctum personal access token (sent as a Bearer token).
     * @param  string  $baseUrl  The Dime application base URL; "/api" is appended automatically.
     * @param  float  $timeout  Per-request timeout in seconds.
     * @param  int  $maxRetries  How many times to retry transient failures (429/5xx/connection errors).
     *                           The payment-processor answers are left out: a 503 `processor_unreachable`
     *                           (see $maxProcessorRetries) and a 502/504 `processor_no_answer` (never retried).
     * @param  float  $retryBaseDelay  Base seconds for exponential backoff between retries.
     * @param  GuzzleClient|null  $httpClient  Optional custom Guzzle client (primarily for testing).
     * @param  (Closure(float): void)|null  $sleeper  Optional sleep override (primarily for testing).
     * @param  int  $maxProcessorRetries  How many times to resend a request the API could not pass to the
     *                                    payment processor (HTTP 503, code `processor_unreachable`; nothing
     *                                    was sent). 0, the default, never resends: the call throws
     *                                    ProcessorUnreachableException. Each resend waits for Retry-After
     *                                    (at most MAX_PROCESSOR_RETRY_DELAY seconds) and carries the same
     *                                    Idempotency-Key. A 502/504 `processor_no_answer` is never resent,
     *                                    whatever this is set to.
     */
    public function __construct(
        public readonly string $token,
        public readonly string $baseUrl = self::DEFAULT_BASE_URL,
        public readonly float $timeout = 30.0,
        public readonly int $maxRetries = 2,
        public readonly float $retryBaseDelay = 0.5,
        public readonly ?GuzzleClient $httpClient = null,
        public readonly ?Closure $sleeper = null,
        public readonly int $maxProcessorRetries = 0,
    ) {}

    /**
     * Base URI for all requests, including the trailing "/api/" path.
     */
    public function baseUri(): string
    {
        return rtrim($this->baseUrl, '/').'/api/';
    }

    public function userAgent(): string
    {
        return 'dime-php-sdk/'.self::VERSION.' (php/'.PHP_VERSION.')';
    }
}
