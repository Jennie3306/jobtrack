<?php

declare(strict_types=1);

namespace App\Core;

/**
 * An error that maps directly to an HTTP response (status code + JSON body).
 */
final class HttpException extends \RuntimeException
{
    /**
     * @param array<string, string> $errors Field-level validation errors, if any.
     */
    public function __construct(
        private readonly int $status,
        string $message,
        private readonly array $errors = [],
    ) {
        parent::__construct($message);
    }

    public function status(): int
    {
        return $this->status;
    }

    /** @return array<string, string> */
    public function errors(): array
    {
        return $this->errors;
    }

    public static function badRequest(string $message): self
    {
        return new self(400, $message);
    }

    public static function unauthorized(string $message = 'Authentication required.'): self
    {
        return new self(401, $message);
    }

    public static function notFound(string $message = 'Resource not found.'): self
    {
        return new self(404, $message);
    }

    public static function conflict(string $message): self
    {
        return new self(409, $message);
    }

    /** @param array<string, string> $errors */
    public static function validation(array $errors): self
    {
        return new self(422, 'The given data was invalid.', $errors);
    }
}
