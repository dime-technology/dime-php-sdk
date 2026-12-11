<?php

declare(strict_types=1);

namespace DimePayments\Sdk\Http;

use DimePayments\Sdk\Config;
use DimePayments\Sdk\Exceptions\ConnectionException;
use DimePayments\Sdk\Exceptions\ProcessorNoAnswerException;
use DimePayments\Sdk\Exceptions\ProcessorUnreachableException;
use DimePayments\Sdk\Support\Uuid;
use GuzzleHttp\Client as GuzzleClient;
use GuzzleHttp\Exception\ConnectException;
use GuzzleHttp\Exception\GuzzleException;
use Psr\Http\Message\ResponseInterface;

/**
 * Thin wrapper over the underlying HTTP client: builds authenticated requests,
 * applies retry/backoff for transient failures, decodes JSON, and delegates
 * non-2xx responses to {@see ErrorHandler}.
 *
 * Two retry budgets apply. `maxRetries` covers 429, 5xx and connection errors,
 * except the two payment-processor answers: a 502/504 `processor_no_answer`
 * (the request may have gone through, so it is never resent) and a 503
 * `processor_unreachable`, which is resent only under `maxProcessorRetries`
 * (off by default). A 502, 503 or 504 without one of those codes is an
 * ordinary 5xx.
 *
 * Note: the Dime API accepts (and for read endpoints, expects) a JSON body on
 * GET requests, so this transport always sends the payload as a JSON body
 * regardless of HTTP method. The one exception is document upload, which is
 * `multipart/form-data` and goes through {@see multipart()}.
 */
final class Transport
{
    private readonly GuzzleClient $client;

    public function __construct(private readonly Config $config)
    {
        $this->client = $config->httpClient ?? new GuzzleClient([
            'base_uri' => $config->baseUri(),
            'timeout' => $config->timeout,
            'http_errors' => false,
        ]);
    }

    /**
     * Execute a request and return the decoded JSON body.
     *
     * @param  array<string, mixed>  $body  Request payload (sent as a JSON body).
     * @param  array<string, scalar>  $query  Query string parameters (e.g. pagination cursor).
     * @param  array<string, string>  $headers  Extra headers for this request only. They are sent on
     *                                          every retry of it, which is what keeps an `Idempotency-Key`
     *                                          the same across the SDK's own retries.
     * @return array<string, mixed>
     */
    public function request(string $method, string $path, array $body = [], array $query = [], array $headers = []): array
    {
        $options = [
            'headers' => $headers + $this->headers() + ['Content-Type' => 'application/json'],
        ];

        if ($body !== []) {
            $options['json'] = $body;
        }

        if ($query !== []) {
            $options['query'] = $query;
        }

        return $this->execute($method, $path, $options);
    }

    /**
     * Execute a `multipart/form-data` request (used for file uploads) and return
     * the decoded JSON body. The multipart boundary sets the Content-Type, so no
     * JSON header is sent.
     *
     * @param  array<int, array{name: string, contents: mixed, filename?: string}>  $multipart  Guzzle multipart parts.
     * @return array<string, mixed>
     */
    public function multipart(string $method, string $path, array $multipart): array
    {
        return $this->execute($method, $path, [
            'headers' => $this->headers(),
            'multipart' => $multipart,
        ]);
    }

    /**
     * Headers sent on every request regardless of body encoding.
     *
     * @return array<string, string>
     */
    private function headers(): array
    {
        return [
            'Authorization' => 'Bearer '.$this->config->token,
            'Accept' => 'application/json',
            'User-Agent' => $this->config->userAgent(),
        ];
    }

    /**
     * @param  array<string, mixed>  $options
     * @return array<string, mixed>
     */
    private function execute(string $method, string $path, array $options): array
    {
        $options = $this->withIdempotencyKeyForProcessorRetries($method, $options);
        $response = $this->send($method, ltrim($path, '/'), $options);
        $status = $response->getStatusCode();
        $decoded = $this->decode($response);

        if ($status < 200 || $status >= 300) {
            ErrorHandler::throw($status, $decoded, self::retryAfter($response));
        }

        return $decoded;
    }

    /**
     * With processor retries on, a POST or PATCH that has no `Idempotency-Key` gets
     * one before its first attempt, so a resend can never be processed twice.
     *
     * @param  array<string, mixed>  $options
     * @return array<string, mixed>
     */
    private function withIdempotencyKeyForProcessorRetries(string $method, array $options): array
    {
        if ($this->config->maxProcessorRetries < 1 || ! in_array(strtoupper($method), ['POST', 'PATCH'], true)) {
            return $options;
        }

        /** @var array<string, string> $headers */
        $headers = $options['headers'] ?? [];

        foreach (array_keys($headers) as $name) {
            if (strcasecmp($name, 'Idempotency-Key') === 0) {
                return $options;
            }
        }

        $options['headers'] = ['Idempotency-Key' => Uuid::v4()] + $headers;

        return $options;
    }

    /**
     * @param  array<string, mixed>  $options
     */
    private function send(string $method, string $path, array $options): ResponseInterface
    {
        $attempt = 0;
        $processorAttempt = 0;

        while (true) {
            try {
                $response = $this->client->request($method, $path, $options);
            } catch (ConnectException $e) {
                if ($attempt < $this->config->maxRetries) {
                    $this->sleep($this->backoff($attempt));
                    $attempt++;

                    continue;
                }

                throw new ConnectionException(
                    'Could not reach the Dime API: '.$e->getMessage(),
                    previous: $e,
                );
            } catch (GuzzleException $e) {
                throw new ConnectionException(
                    'HTTP transport error: '.$e->getMessage(),
                    previous: $e,
                );
            }

            $status = $response->getStatusCode();
            $code = $this->processorErrorCode($response);

            if ($status === 503 && $code === ProcessorUnreachableException::ERROR_CODE) {
                if ($processorAttempt < $this->config->maxProcessorRetries) {
                    $retryAfter = self::retryAfter($response) ?? $this->backoff($processorAttempt);
                    $this->sleep(min($retryAfter, Config::MAX_PROCESSOR_RETRY_DELAY));
                    $processorAttempt++;

                    continue;
                }

                return $response;
            }

            // It may have gone through: never resend it, whatever the settings.
            if (in_array($status, [502, 504], true) && $code === ProcessorNoAnswerException::ERROR_CODE) {
                return $response;
            }

            if (self::isRetryable($status) && $attempt < $this->config->maxRetries) {
                $this->sleep(self::retryAfter($response) ?? $this->backoff($attempt));
                $attempt++;

                continue;
            }

            return $response;
        }
    }

    private static function isRetryable(int $status): bool
    {
        return $status === 429 || $status >= 500;
    }

    /**
     * The `data.code` of a 502, 503 or 504, where the API puts its payment-processor
     * codes; null for any other status, or when the body carries none.
     */
    private function processorErrorCode(ResponseInterface $response): ?string
    {
        if (! in_array($response->getStatusCode(), [502, 503, 504], true)) {
            return null;
        }

        return ErrorHandler::errorCode($this->decode($response));
    }

    private static function retryAfter(ResponseInterface $response): ?int
    {
        $header = $response->getHeaderLine('Retry-After');

        return is_numeric($header) ? (int) $header : null;
    }

    /**
     * Exponential backoff for the given zero-based attempt, capped at 30 seconds.
     */
    private function backoff(int $attempt): float
    {
        return min(2 ** $attempt * $this->config->retryBaseDelay, 30);
    }

    private function sleep(float $seconds): void
    {
        if ($this->config->sleeper !== null) {
            ($this->config->sleeper)($seconds);

            return;
        }

        usleep((int) ($seconds * 1_000_000));
    }

    /**
     * @return array<string, mixed>
     */
    private function decode(ResponseInterface $response): array
    {
        $contents = (string) $response->getBody();

        if ($contents === '') {
            return [];
        }

        /** @var mixed $decoded */
        $decoded = json_decode($contents, true);

        return is_array($decoded) ? $decoded : ['message' => $contents];
    }
}
