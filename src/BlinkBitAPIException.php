<?php

/**
 * Exception thrown by BlinkBitAPI on API-level errors.
 *
 * Contains the full error payload from the API for debugging.
 */
class BlinkBitAPIException extends RuntimeException
{
    private array $errorData;

    public function __construct(string $message, array $errorData = [], int $code = 0, ?\Throwable $previous = null)
    {
        $this->errorData = $errorData;
        parent::__construct($message, $code, $previous);
    }

    public function getErrorData(): array
    {
        return $this->errorData;
    }
}
