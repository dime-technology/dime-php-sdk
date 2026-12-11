<?php

declare(strict_types=1);

namespace DimePayments\Sdk\Exceptions;

use RuntimeException;
use Throwable;

/**
 * Base exception for every error surfaced by the Dime SDK.
 */
class DimeException extends RuntimeException
{
    /**
     * @param  array<string, mixed>  $responseBody  The decoded JSON body returned by the API, if any.
     */
    public function __construct(
        string $message,
        public readonly ?int $statusCode = null,
        public readonly array $responseBody = [],
        ?Throwable $previous = null,
    ) {
        parent::__construct($message, 0, $previous);
    }

    public function getStatusCode(): ?int
    {
        return $this->statusCode;
    }

    /**
     * @return array<string, mixed>
     */
    public function getResponseBody(): array
    {
        return $this->responseBody;
    }

    /**
     * The machine-readable error code the API sent as `data.code` (for example
     * `processor_unreachable`), or null when the response carried none. Older
     * servers send no code, so treat null as "unknown", never as "safe".
     */
    public function getErrorCode(): ?string
    {
        $data = $this->responseBody['data'] ?? null;

        return is_array($data) && isset($data['code']) && is_string($data['code']) ? $data['code'] : null;
    }

    /**
     * Whether the API said this request is safe to send again (`data.retryable`).
     * False when the response did not say so, which includes every response from
     * an older server.
     */
    public function isRetryable(): bool
    {
        $data = $this->responseBody['data'] ?? null;

        return is_array($data) && ($data['retryable'] ?? null) === true;
    }
}
