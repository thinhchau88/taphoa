<?php

declare(strict_types=1);

namespace App\Shared\Exceptions;

use RuntimeException;

/**
 * Base class for expected business-rule violations (insufficient stock,
 * price changed, credit not allowed...). They are not bugs: they are shown to
 * the user and are not reported to the error log.
 *
 * Subclasses give a stable machine-readable code; the message is the
 * user-facing text (Vietnamese). Rendering is configured in bootstrap/app.php.
 */
class BusinessException extends RuntimeException
{
    /**
     * @param  array<string, mixed>  $context  extra data returned to AJAX callers
     */
    public function __construct(
        string $message,
        private readonly string $errorCode = 'business_rule_violation',
        private readonly array $context = [],
        private readonly int $status = 422,
    ) {
        parent::__construct($message);
    }

    public function errorCode(): string
    {
        return $this->errorCode;
    }

    /**
     * @return array<string, mixed>
     */
    public function context(): array
    {
        return $this->context;
    }

    public function status(): int
    {
        return $this->status;
    }
}
