<?php

declare(strict_types=1);

namespace App\Core\Exceptions;

use RuntimeException;

/**
 * Thrown when user input fails validation. Carries per-field messages.
 */
class ValidationException extends RuntimeException
{
    /** @var array<string,string> */
    private array $errors;

    /**
     * @param array<string,string> $errors
     */
    public function __construct(array $errors, string $message = 'Please correct the highlighted fields.')
    {
        $this->errors = $errors;
        parent::__construct($message);
    }

    /** @return array<string,string> */
    public function errors(): array
    {
        return $this->errors;
    }
}
