# Changelog

Release notes for each version are also published on the
[GitHub releases page](https://github.com/dime-technology/dime-php-sdk/releases).

## 1.9.0 (unreleased)

Tells a payment-processor outage apart from any other server error, and says whether the request
went through. Matches the Dime Payments API once it answers processor outages with a code; against
an older server nothing changes.

- `ProcessorUnreachableException` (HTTP 503, code `processor_unreachable`): nothing was sent, safe
  to retry with the same `Idempotency-Key`. Carries `getRetryAfter()`.
- `ProcessorNoAnswerException` (HTTP 504 or 502, code `processor_no_answer`): the request may have
  gone through. Check the transaction before retrying.
- Both extend `ServerException`, so existing `catch (ServerException $e)` blocks still catch them.
- Every `DimeException` has `getErrorCode()` (the API's `data.code`, or null) and `isRetryable()`
  (the API's `data.retryable`, false when absent).
- New `Config` option `maxProcessorRetries` (default 0, off): resends a `processor_unreachable`
  request, waiting for `Retry-After` (at most `Config::MAX_PROCESSOR_RETRY_DELAY`, 60 seconds) and
  reusing the same `Idempotency-Key`. With it on, a POST or PATCH that has no key gets a generated
  one before its first attempt.
- Changed: the general retries (`maxRetries`) no longer resend an HTTP 502 or 504, since the
  request may have reached the payment processor. A `processor_unreachable` 503 is resent only
  under `maxProcessorRetries`, so by default it throws after one attempt instead of waiting out
  `Retry-After` twice.
