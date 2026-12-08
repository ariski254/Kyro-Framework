<?php

declare(strict_types=1);

namespace Core\Exceptions;

use RuntimeException;
use Throwable;

/**
 * HTTP-level exception carrying status code and optional headers.
 */
class HttpException extends RuntimeException {
    private int $statusCode;
    private array $headers;

    public function __construct(
        int $statusCode,
        string $message = '',
        array $headers = [],
        ?Throwable $previous = null
    ) {
        $this->statusCode = $statusCode;
        $this->headers = $headers;
        parent::__construct($message, $statusCode, $previous);
    }

    public function getStatusCode(): int {
        return $this->statusCode;
    }

    public function getHeaders(): array {
        return $this->headers;
    }
}
