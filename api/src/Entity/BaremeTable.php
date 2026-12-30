<?php

declare(strict_types=1);

namespace App\Entity;

use App\Repository\BaremeTableRepository;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;

/** Barème multi-tranches d'un jeu (ex. ir.bareme_progressif). */
#[ORM\Entity(repositoryClass: BaremeTableRepository::class)]
class BaremeTable extends AbstractContentEntity
{
    #[ORM\ManyToOne]
    #[ORM\JoinColumn(nullable: false, onDelete: 'RESTRICT')]
    private BaremeSet $baremeSet;

    #[ORM\Column(length: 120)]
    private string $tableKey = '';

    #[ORM\Column(length: 255)]
    private string $label = '';

    #[ORM\Column(length: 20)]
    private string $unit = '';

    #[ORM\Column(length: 255)]
    private string $legalRef = '';

    /** @var list<array{min: float|int, max: float|int|null, rate: float|int}> */
    #[ORM\Column(type: Types::JSON)]
    private array $brackets = [];

    public function applyContent(array $fields): void
    {
        $this->baremeSet = $fields['@relations']['baremeSet'];
        $this->tableKey = self::str($fields, 'key');
        $this->label = self::str($fields, 'label');
        $this->unit = self::str($fields, 'unit');
        $this->legalRef = self::str($fields, 'legal_ref');
        /** @var list<array{min: float|int, max: float|int|null, rate: float|int}> $brackets */
        $brackets = array_values(self::arr($fields, 'brackets'));
        $this->brackets = $brackets;
    }

    public function getBaremeSet(): BaremeSet
    {
        return $this->baremeSet;
    }

    public function getTableKey(): string
    {
        return $this->tableKey;
    }

    public function getLabel(): string
    {
        return $this->label;
    }

    public function getUnit(): string
    {
        return $this->unit;
    }

    public function getLegalRef(): string
    {
        return $this->legalRef;
    }

    /** @return list<array{min: float|int, max: float|int|null, rate: float|int}> */
    public function getBrackets(): array
    {
        return $this->brackets;
    }
}
