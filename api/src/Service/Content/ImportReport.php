<?php

declare(strict_types=1);

namespace App\Service\Content;

/** Rapport d'import : erreurs bloquantes, avertissements et statistiques par type d'entité. */
final class ImportReport
{
    /** @var list<array{code: string, message: string, file: string, slug: string}> */
    private array $errors = [];

    /** @var list<array{code: string, message: string, file: string, slug: string}> */
    private array $warnings = [];

    /** @var array<string, array<string, int>> */
    private array $stats = [];

    private bool $applied = false;

    private ?string $abortReason = null;

    public function error(string $code, string $message, string $file = '', string $slug = ''): void
    {
        $this->errors[] = compact('code', 'message', 'file', 'slug');
    }

    public function warning(string $code, string $message, string $file = '', string $slug = ''): void
    {
        $this->warnings[] = compact('code', 'message', 'file', 'slug');
    }

    /** En mode tolérant (fixtures), les erreurs de contenu sont rétrogradées en avertissements. */
    public function demoteErrorsToWarnings(): void
    {
        foreach ($this->errors as $error) {
            $this->warnings[] = $error;
        }
        $this->errors = [];
    }

    public function count(string $entity, string $action, int $increment = 1): void
    {
        $this->stats[$entity][$action] = ($this->stats[$entity][$action] ?? 0) + $increment;
    }

    public function hasErrors(): bool
    {
        return [] !== $this->errors;
    }

    /** @return list<array{code: string, message: string, file: string, slug: string}> */
    public function getErrors(): array
    {
        return $this->errors;
    }

    /** @return list<array{code: string, message: string, file: string, slug: string}> */
    public function getWarnings(): array
    {
        return $this->warnings;
    }

    /** @return array<string, array<string, int>> */
    public function getStats(): array
    {
        return $this->stats;
    }

    public function markApplied(): void
    {
        $this->applied = true;
    }

    public function isApplied(): bool
    {
        return $this->applied;
    }

    public function abort(string $reason): void
    {
        $this->abortReason = $reason;
    }

    public function getAbortReason(): ?string
    {
        return $this->abortReason;
    }

    public function totalWrites(): int
    {
        $total = 0;
        foreach ($this->stats as $actions) {
            foreach (['inserted', 'updated', 'archived', 'reactivated'] as $action) {
                $total += $actions[$action] ?? 0;
            }
        }

        return $total;
    }

    /** @return array<string, int> nombre d'occurrences par code (erreurs puis avertissements) */
    public function countByCode(bool $warnings = false): array
    {
        $counts = [];
        foreach ($warnings ? $this->warnings : $this->errors as $item) {
            $counts[$item['code']] = ($counts[$item['code']] ?? 0) + 1;
        }
        ksort($counts);

        return $counts;
    }
}
