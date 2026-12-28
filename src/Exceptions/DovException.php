<?php

namespace Darory\Dov\Exceptions;

use RuntimeException;
use Throwable;

/**
 * Base class for every error DOV returns. Catch it to handle all of them at once.
 */
class DovException extends RuntimeException
{
    /**
     * @param  array<string, mixed>  $response  The decoded error body, when there is one.
     */
    public function __construct(
        string $message,
        protected int $statusCode = 0,
        protected array $response = [],
        ?Throwable $previous = null,
    ) {
        parent::__construct($message, $statusCode, $previous);
    }

    /**
     * @param  array<string, mixed>  $body
     */
    public static function fromResponse(int $status, array $body): self
    {
        $message = $body['error'] ?? $body['message'] ?? null;
        $message = is_string($message) && $message !== '' ? $message : "DOV returned an unexpected response (HTTP {$status}).";

        $class = match ($status) {
            401 => AuthenticationException::class,
            403 => DomainNotAllowedException::class,
            404 => VideoNotFoundException::class,
            400, 413, 422 => InvalidRequestException::class,
            default => self::class,
        };

        return new $class($message, $status, $body);
    }

    /**
     * The HTTP status code, or 0 when DOV could not be reached.
     */
    public function statusCode(): int
    {
        return $this->statusCode;
    }

    /**
     * @return array<string, mixed>
     */
    public function response(): array
    {
        return $this->response;
    }
}
