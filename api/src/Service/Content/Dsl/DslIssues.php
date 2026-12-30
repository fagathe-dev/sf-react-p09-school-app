<?php

declare(strict_types=1);

namespace App\Service\Content\Dsl;

/** Problèmes de syntaxe relevés par DslParser (erreurs bloquantes ou avertissements). */
final class DslIssues
{
    /** @var list<array{code: string, message: string, warning: bool}> */
    private array $issues = [];

    public function add(string $code, string $message, bool $warning = false): void
    {
        $this->issues[] = ['code' => $code, 'message' => $message, 'warning' => $warning];
    }

    /** @return list<array{code: string, message: string, warning: bool}> */
    public function all(): array
    {
        return $this->issues;
    }

    public function isEmpty(): bool
    {
        return [] === $this->issues;
    }
}
