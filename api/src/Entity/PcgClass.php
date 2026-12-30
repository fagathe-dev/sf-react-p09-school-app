<?php

declare(strict_types=1);

namespace App\Entity;

use App\Repository\PcgClassRepository;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;

/** Classe du PCG (1 à 8). Slug : « classe-<n> ». */
#[ORM\Entity(repositoryClass: PcgClassRepository::class)]
class PcgClass extends AbstractContentEntity
{
    #[ORM\Column(unique: true)]
    private int $number = 0;

    #[ORM\Column(length: 180)]
    private string $title = '';

    #[ORM\Column(length: 60)]
    private string $statement = '';

    #[ORM\Column(length: 60)]
    private string $defaultSide = '';

    #[ORM\Column(length: 20)]
    private string $increasesOn = '';

    #[ORM\Column(type: Types::TEXT)]
    private string $summary = '';

    public function applyContent(array $fields): void
    {
        $this->number = (int) ($fields['number'] ?? 0);
        $this->title = self::str($fields, 'title');
        $this->statement = self::str($fields, 'statement');
        $this->defaultSide = self::str($fields, 'default_side');
        $this->increasesOn = self::str($fields, 'increases_on');
        $this->summary = self::str($fields, 'summary');
    }

    public function getNumber(): int
    {
        return $this->number;
    }

    public function getTitle(): string
    {
        return $this->title;
    }

    public function getStatement(): string
    {
        return $this->statement;
    }

    public function getDefaultSide(): string
    {
        return $this->defaultSide;
    }

    public function getIncreasesOn(): string
    {
        return $this->increasesOn;
    }

    public function getSummary(): string
    {
        return $this->summary;
    }
}
