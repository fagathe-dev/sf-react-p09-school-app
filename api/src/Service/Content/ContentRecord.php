<?php

declare(strict_types=1);

namespace App\Service\Content;

use App\Entity\AbstractContentEntity;

/**
 * Élément de contenu normalisé, prêt à être écrit par l'importeur.
 *
 * - $fields     : champs propres (hydratés par AbstractContentEntity::applyContent), servent au calcul du hash ;
 * - $relations  : propriété => [classe cible, slug] (ou liste de slugs pour une relation multiple).
 */
final class ContentRecord
{
    /**
     * @param class-string<AbstractContentEntity>                                    $class
     * @param array<string, mixed>                                                   $fields
     * @param array<string, array{0: class-string<AbstractContentEntity>, 1: string|list<string>|null}> $relations
     * @param list<string>                                                           $previousSlugs
     */
    public function __construct(
        public readonly string $class,
        public readonly string $slug,
        public readonly int $position,
        public array $fields,
        public readonly array $relations = [],
        public readonly string $sourceFile = '',
        public readonly ?string $contentUpdatedAt = null,
        public readonly array $previousSlugs = [],
    ) {
    }

    public function shortClass(): string
    {
        $parts = explode('\\', $this->class);

        return end($parts);
    }
}
