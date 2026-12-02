<?php

declare(strict_types=1);

namespace YourStoryz\Api;

use RuntimeException;
use Throwable;

final class ApiException extends RuntimeException
{
    public const KIND_UNAUTHORIZED = 'unauthorized';

    public const KIND_UNREACHABLE = 'unreachable';

    public const KIND_HTTP = 'http';

    public function __construct(
        public readonly string $kind,
        public readonly int $status = 0,
        string $message = '',
        ?Throwable $previous = null,
    ) {
        parent::__construct($message, $status, $previous);
    }

    /**
     * No response (connection error, timeout), a 408, 429 or 5xx is worth a retry; 401, 404 and the like will not change.
     */
    public function isTransient(): bool
    {
        return $this->kind === self::KIND_UNREACHABLE || in_array($this->status, [408, 429], true) || $this->status >= 500;
    }

    public function userMessage(): string
    {
        return match ($this->kind) {
            self::KIND_UNAUTHORIZED => __('Invalid token', 'yourstoryz'),
            self::KIND_UNREACHABLE => __('YourStoryz is unreachable', 'yourstoryz'),
            /* translators: %d: HTTP status code. */
            default => sprintf(__('Error %d', 'yourstoryz'), $this->status),
        };
    }
}
