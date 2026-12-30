<?php

declare(strict_types=1);

namespace App\Entity;

use App\Repository\GlossaryTermRepository;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;

/** Terme du glossaire (slug global), avec double définition « simple » / « technique ». */
#[ORM\Entity(repositoryClass: GlossaryTermRepository::class)]
#[ORM\Index(name: 'idx_glossary_term_fulltext', columns: ['term', 'search_text'], flags: ['fulltext'])]
class GlossaryTerm extends AbstractContentEntity
{
    #[ORM\Column(length: 255)]
    private string $term = '';

    #[ORM\Column(length: 255, nullable: true)]
    private ?string $englishTerm = null;

    #[ORM\Column(type: Types::TEXT)]
    private string $simpleDefinition = '';

    /** Définition technique (anciennement dcg_definition / examDefinition). */
    #[ORM\Column(type: Types::TEXT)]
    private string $technicalDefinition = '';

    #[ORM\Column(type: Types::TEXT, nullable: true)]
    private ?string $example = null;

    #[ORM\Column(type: Types::TEXT, nullable: true)]
    private ?string $confusionNote = null;

    /** @var list<string> domaines du terme (SQL, Pandas, DAX, VBA, Agile, BPMN, Stats…) */
    #[ORM\Column(type: Types::JSON)]
    private array $tags = [];

    /** Module de première définition (filtre du glossaire). */
    #[ORM\ManyToOne]
    #[ORM\JoinColumn(name: 'module_id', onDelete: 'RESTRICT')]
    private ?LearningModule $module = null;

    #[ORM\Column(type: Types::TEXT)]
    private string $searchText = '';

    public function applyContent(array $fields): void
    {
        $this->term = mb_substr(self::str($fields, 'term'), 0, 255);
        $this->englishTerm = self::nullableStr($fields, 'english_term');
        $this->simpleDefinition = self::str($fields, 'simple_definition');
        $this->technicalDefinition = self::str($fields, 'technical_definition');
        $this->example = self::nullableStr($fields, 'example');
        $this->confusionNote = self::nullableStr($fields, 'confusion_note');
        $this->tags = array_values(array_map('strval', self::arr($fields, 'tags')));
        $module = $fields['@relations']['module'] ?? null;
        $this->module = $module instanceof LearningModule ? $module : null;
        $this->searchText = self::str($fields, 'search_text');
    }

    public function getTerm(): string
    {
        return $this->term;
    }

    public function getEnglishTerm(): ?string
    {
        return $this->englishTerm;
    }

    public function getSimpleDefinition(): string
    {
        return $this->simpleDefinition;
    }

    public function getTechnicalDefinition(): string
    {
        return $this->technicalDefinition;
    }

    public function getExample(): ?string
    {
        return $this->example;
    }

    public function getConfusionNote(): ?string
    {
        return $this->confusionNote;
    }

    /** @return list<string> */
    public function getTags(): array
    {
        return $this->tags;
    }

    public function getModule(): ?LearningModule
    {
        return $this->module;
    }
}
