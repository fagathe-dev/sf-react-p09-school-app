<?php

declare(strict_types=1);

namespace App\Entity;

use App\Repository\BaremeSetRepository;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;

/**
 * Jeu de barèmes d'une année (slug « ref-baremes-fiscaux-sociaux-<année> »).
 * Chaque année importée crée un jeu ; les anciens restent pour l'historique des tentatives.
 */
#[ORM\Entity(repositoryClass: BaremeSetRepository::class)]
class BaremeSet extends AbstractContentEntity
{
    #[ORM\Column]
    private int $effectiveYear = 0;

    #[ORM\Column(length: 10)]
    private string $schemaVersion = '';

    #[ORM\Column(type: Types::DATE_IMMUTABLE, nullable: true)]
    private ?\DateTimeImmutable $lastUpdated = null;

    #[ORM\Column(type: Types::TEXT, nullable: true)]
    private ?string $sourceNotes = null;

    /** Un seul jeu courant : celui de l'année la plus récente active. */
    #[ORM\Column]
    private bool $isCurrent = false;

    public function applyContent(array $fields): void
    {
        $this->effectiveYear = (int) ($fields['effective_year'] ?? 0);
        $this->schemaVersion = self::str($fields, 'schema_version');
        $date = self::nullableStr($fields, 'last_updated');
        $this->lastUpdated = null !== $date ? (\DateTimeImmutable::createFromFormat('!Y-m-d', $date) ?: null) : null;
        $this->sourceNotes = self::nullableStr($fields, 'source_notes');
    }

    public function getEffectiveYear(): int
    {
        return $this->effectiveYear;
    }

    public function getSchemaVersion(): string
    {
        return $this->schemaVersion;
    }

    public function getLastUpdated(): ?\DateTimeImmutable
    {
        return $this->lastUpdated;
    }

    public function getSourceNotes(): ?string
    {
        return $this->sourceNotes;
    }

    public function isCurrent(): bool
    {
        return $this->isCurrent;
    }

    public function setIsCurrent(bool $isCurrent): static
    {
        $this->isCurrent = $isCurrent;

        return $this;
    }
}
