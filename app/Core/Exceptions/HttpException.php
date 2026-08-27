<?php

declare(strict_types=1);

namespace App\Core\Exceptions;

use RuntimeException;

/**
 * Exception whose message is safe to show to the end user.
 */
class HttpException extends RuntimeException
{
    private int $statusCode;

    public function __construct(int $statusCode, string $message = '', ?\Throwable $previous = null)
    {
        $this->statusCode = $statusCode;
        parent::__construct($message !== '' ? $message : self::defaultMessage($statusCode), $statusCode, $previous);
    }

    public function statusCode(): int
    {
        return $this->statusCode;
    }

    private static function defaultMessage(int $code): string
    {
        return match ($code) {
            400     => 'The request could not be understood.',
            401     => 'Please sign in to continue.',
            403     => 'You do not have permission to perform this action.',
            404     => 'The page you are looking for does not exist.',
            405     => 'Method not allowed.',
            419     => 'Your session expired. Please try again.',
            429     => 'Too many requests. Please slow down and try again shortly.',
            503     => 'The service is temporarily unavailable.',
            default => 'Something went wrong. Please try again.',
        };
    }
}
