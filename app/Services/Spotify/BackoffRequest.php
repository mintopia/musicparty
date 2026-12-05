<?php

namespace App\Services\Spotify;

use App\Support\TuningSetting;
use Illuminate\Support\Facades\Cache;
use SpotifyWebAPI\Request;
use SpotifyWebAPI\SpotifyWebAPIException;

/**
 * Spotify HTTP transport that records a 429 backoff per client application
 * (e.g. "spotify" or "spotifysearch") and short-circuits calls while it lasts.
 */
class BackoffRequest extends Request
{
    private const int DEFAULT_RETRY_AFTER = 1;

    private const int CURL_TIMEOUT_ERRNO = 28;

    private const int RETRY_DELAY_MICROSECONDS = 400_000;

    private const array IDEMPOTENT_METHODS = ['GET', 'PUT'];

    private const array TRANSIENT_STATUSES = [500, 502, 503, 504];

    private const array RETRYABLE_STATUSES = [500, 502, 503];

    private bool $retried = false;

    /**
     * @param  array<string, mixed>  $options
     */
    public function __construct(protected string $application, array $options = [])
    {
        parent::__construct($options);
    }

    public static function forApplication(string $application): self
    {
        return new self($application, ['curl_options' => [
            CURLOPT_TIMEOUT => TuningSetting::int(TuningSetting::SPOTIFY_TIMEOUT_SECONDS),
            CURLOPT_CONNECTTIMEOUT => TuningSetting::int(TuningSetting::SPOTIFY_CONNECT_TIMEOUT_SECONDS),
        ]]);
    }

    public static function transportErrno(SpotifyWebAPIException $e): ?int
    {
        return preg_match('/^cURL transport error: (\d+)/', $e->getMessage(), $matches) === 1 ? (int) $matches[1] : null;
    }

    public static function isTimeout(SpotifyWebAPIException $e): bool
    {
        return self::transportErrno($e) === self::CURL_TIMEOUT_ERRNO;
    }

    public static function backoffRemaining(string $application): int
    {
        $until = Cache::get(self::cacheKey($application));

        return is_numeric($until) ? max(0, (int) $until - time()) : 0;
    }

    /**
     * @param  string|array<string, mixed>|object  $parameters
     * @param  array<string, string>  $headers
     * @return array<string, mixed>
     */
    public function send(string $method, string $url, string|array|object $parameters = [], array $headers = []): array
    {
        $metrics = app(SpotifyMetrics::class);

        $remaining = self::backoffRemaining($this->application);
        if ($remaining > 0) {
            $metrics->recordBackoffSkipped($this->application, $method, $url);

            throw new SpotifyBackoffException($remaining);
        }

        $started = hrtime(true);
        $this->retried = false;
        $failure = null;

        try {
            return $this->transportWithRetry($method, $url, $parameters, $headers);
        } catch (SpotifyWebAPIException $e) {
            $failure = $e;
            if ($e->isRateLimited()) {
                $this->startBackoff($this->retryAfterSeconds());
            }

            throw $e;
        } finally {
            $metrics->recordCall($this->application, $method, $url, $metrics->resultFor($failure), (hrtime(true) - $started) / 1e9, $this->retried);
        }
    }

    /**
     * Retries an idempotent request (GET, PUT) once after a transient upstream failure: a 500, 502 or 503 (a 504 already waited out the upstream), or a connection that failed outright.
     * A timeout is not retried because it would double the wait, and a POST is never retried because it may already have taken effect.
     *
     * @param  string|array<string, mixed>|object  $parameters
     * @param  array<string, string>  $headers
     * @return array<string, mixed>
     */
    private function transportWithRetry(string $method, string $url, string|array|object $parameters, array $headers): array
    {
        try {
            return $this->transport($method, $url, $parameters, $headers);
        } catch (SpotifyWebAPIException $e) {
            if (! in_array($method, self::IDEMPOTENT_METHODS, true) || ! self::isRetryable($e) || self::isTimeout($e)) {
                throw $e;
            }

            $this->retried = true;
            $this->pauseBeforeRetry();

            return $this->transport($method, $url, $parameters, $headers);
        }
    }

    public static function isRetryable(SpotifyWebAPIException $e): bool
    {
        return in_array($e->getCode(), self::RETRYABLE_STATUSES, true) || self::transportErrno($e) !== null;
    }

    public static function isTransient(SpotifyWebAPIException $e): bool
    {
        return in_array($e->getCode(), self::TRANSIENT_STATUSES, true) || self::transportErrno($e) !== null;
    }

    protected function pauseBeforeRetry(): void
    {
        usleep(self::RETRY_DELAY_MICROSECONDS);
    }

    /**
     * @param  string|array<string, mixed>|object  $parameters
     * @param  array<string, string>  $headers
     * @return array<string, mixed>
     */
    protected function transport(string $method, string $url, string|array|object $parameters, array $headers): array
    {
        return parent::send($method, $url, $parameters, $headers);
    }

    protected function handleResponseError(string $body, int $status): void
    {
        try {
            parent::handleResponseError($body, $status);
        } catch (SpotifyWebAPIException $e) {
            $error = json_decode($body)->error ?? null;
            if (is_string($error)) {
                $e->setReason($error);
            }

            throw $e;
        }
    }

    protected function retryAfterSeconds(): int
    {
        $header = $this->getLastResponse()['headers']['retry-after'] ?? null;

        return is_numeric($header) ? max(1, (int) $header) : self::DEFAULT_RETRY_AFTER;
    }

    protected function startBackoff(int $seconds): void
    {
        Cache::put(self::cacheKey($this->application), time() + $seconds, $seconds);
    }

    private static function cacheKey(string $application): string
    {
        return "spotify:backoff:{$application}";
    }
}
