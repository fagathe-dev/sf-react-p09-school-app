<?php

declare(strict_types=1);

namespace App\Exception;

/**
 * Refus métier exposé tel quel au client : `{ code, message, ...extra }` avec le statut HTTP donné.
 * Converti en réponse JSON par App\EventListener\ApiExceptionListener.
 */
final class ApiException extends \RuntimeException
{
    /** @param array<string, mixed> $extra */
    public function __construct(
        string $message,
        private readonly int $status = 400,
        private readonly ?string $errorCode = null,
        private readonly array $extra = [],
    ) {
        parent::__construct($message);
    }

    public function getStatus(): int
    {
        return $this->status;
    }

    public function getErrorCode(): ?string
    {
        return $this->errorCode;
    }

    /** @return array<string, mixed> */
    public function getExtra(): array
    {
        return $this->extra;
    }
}
