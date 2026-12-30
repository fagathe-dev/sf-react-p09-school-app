<?php

declare(strict_types=1);

namespace App\Entity;

use App\Repository\MementoBoardRepository;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;

/**
 * Planche « Mémento & Antisèche » (syntaxe SQL, Pandas, DAX, VBA, cérémonies Agile, notation BPMN, tests stats…).
 * Filtrable par tags (domaine) et par parcours / modules liés.
 */
#[ORM\Entity(repositoryClass: MementoBoardRepository::class)]
#[ORM\Index(name: 'idx_memento_board_fulltext', columns: ['title', 'description'], flags: ['fulltext'])]
class MementoBoard extends AbstractContentEntity
{
    #[ORM\Column(length: 255)]
    private string $title = '';

    #[ORM\Column(type: Types::TEXT, nullable: true)]
    private ?string $description = null;

    /** @var list<string> SQL, Pandas, DAX, VBA, Agile, BPMN, Stats… */
    #[ORM\Column(type: Types::JSON)]
    private array $tags = [];

    /** @var list<string> slugs des parcours concernés (vide = tous) */
    #[ORM\Column(type: Types::JSON)]
    private array $linkedTrackSlugs = [];

    /** @var list<string> slugs des modules concernés */
    #[ORM\Column(type: Types::JSON)]
    private array $linkedModuleSlugs = [];

    /** @var list<array<string, mixed>> */
    #[ORM\Column(type: Types::JSON)]
    private array $blocks = [];

    /** @var array<string, mixed>|null */
    #[ORM\Column(type: Types::JSON, nullable: true)]
    private ?array $comparisonTable = null;

    public function applyContent(array $fields): void
    {
        $this->title = mb_substr(self::str($fields, 'title'), 0, 255);
        $this->description = self::nullableStr($fields, 'description');
        $this->tags = array_values(array_map('strval', self::arr($fields, 'tags')));
        $this->linkedTrackSlugs = array_values(array_map('strval', self::arr($fields, 'linked_tracks')));
        $this->linkedModuleSlugs = array_values(array_map('strval', self::arr($fields, 'linked_modules')));
        $this->blocks = array_values(self::arr($fields, 'blocks'));
        $table = $fields['comparison_table'] ?? null;
        $this->comparisonTable = \is_array($table) ? $table : null;
    }

    public function getTitle(): string
    {
        return $this->title;
    }

    public function getDescription(): ?string
    {
        return $this->description;
    }

    /** @return list<string> */
    public function getTags(): array
    {
        return $this->tags;
    }

    /** @return list<string> */
    public function getLinkedTrackSlugs(): array
    {
        return $this->linkedTrackSlugs;
    }

    /** @return list<string> */
    public function getLinkedModuleSlugs(): array
    {
        return $this->linkedModuleSlugs;
    }

    /** @return list<array<string, mixed>> */
    public function getBlocks(): array
    {
        return $this->blocks;
    }

    /** @return array<string, mixed>|null */
    public function getComparisonTable(): ?array
    {
        return $this->comparisonTable;
    }
}
