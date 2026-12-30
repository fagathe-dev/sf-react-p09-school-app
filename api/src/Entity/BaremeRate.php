<?php

declare(strict_types=1);

namespace App\Entity;

use App\Repository\BaremeRateRepository;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;

/** Taux ou seuil d'un jeu de barèmes (slug « <année>:<clé> », ex. 2026:tva.taux_normal). */
#[ORM\Entity(repositoryClass: BaremeRateRepository::class)]
#[ORM\UniqueConstraint(columns: ['bareme_set_id', 'rate_key'])]
class BaremeRate extends AbstractContentEntity
{
    #[ORM\ManyToOne]
    #[ORM\JoinColumn(nullable: false, onDelete: 'RESTRICT')]
    private BaremeSet $baremeSet;

    #[ORM\Column(length: 120)]
    private string $rateKey = '';

    #[ORM\Column(type: Types::DECIMAL, precision: 18, scale: 6)]
    private string $value = '0';

    #[ORM\Column(length: 20)]
    private string $unit = '';

    #[ORM\Column(length: 255)]
    private string $label = '';

    #[ORM\Column(length: 255)]
    private string $legalRef = '';

    #[ORM\Column(type: Types::TEXT, nullable: true)]
    private ?string $notes = null;

    #[ORM\Column(nullable: true)]
    private ?int $decimals = null;

    /** Clé alias (transitoire) : pointe vers une autre clé du même jeu. */
    #[ORM\Column(length: 120, nullable: true)]
    private ?string $aliasOf = null;

    public function applyContent(array $fields): void
    {
        $this->baremeSet = $fields['@relations']['baremeSet'];
        $this->rateKey = self::str($fields, 'key');
        $this->value = (string) (float) ($fields['value'] ?? 0);
        $this->unit = self::str($fields, 'unit');
        $this->label = mb_substr(self::str($fields, 'label'), 0, 255);
        $this->legalRef = mb_substr(self::str($fields, 'legal_ref'), 0, 255);
        $this->notes = self::nullableStr($fields, 'notes');
        $this->decimals = isset($fields['decimals']) ? (int) $fields['decimals'] : null;
        $this->aliasOf = self::nullableStr($fields, 'alias_of');
    }

    public function getBaremeSet(): BaremeSet
    {
        return $this->baremeSet;
    }

    public function getRateKey(): string
    {
        return $this->rateKey;
    }

    public function getValue(): float
    {
        return (float) $this->value;
    }

    public function getUnit(): string
    {
        return $this->unit;
    }

    public function getLabel(): string
    {
        return $this->label;
    }

    public function getLegalRef(): string
    {
        return $this->legalRef;
    }

    public function getNotes(): ?string
    {
        return $this->notes;
    }

    public function getDecimals(): ?int
    {
        return $this->decimals;
    }

    public function getAliasOf(): ?string
    {
        return $this->aliasOf;
    }
}
