<?php

namespace App\Services;

use RuntimeException;

/**
 * The backend API answered with an error (or could not be reached: status 0).
 * Rendered in bootstrap/app.php: 401 → sign-in page, 422 → form errors, others → error page.
 */
class ApiException extends RuntimeException
{
    /**
     * @param  array<string, list<string>>  $errors  Validation messages per field (422).
     */
    public function __construct(
        public readonly int $status,
        string $message,
        public readonly array $errors = [],
        public readonly ?string $apiCode = null,
    ) {
        parent::__construct($message, $status);
    }
}
