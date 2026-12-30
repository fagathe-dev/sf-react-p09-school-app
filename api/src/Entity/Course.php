<?php

declare(strict_types=1);

namespace App\Entity;

use App\Repository\CourseRepository;
use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\Common\Collections\Collection;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;

/**
 * Cours (« chapitre » dans les fichiers JSON) : cours complet, fiche synthèse, mémo, exercices.
 * Le contenu riche (texte en mini-DSL) est stocké en JSON : il est affiché, jamais filtré en SQL.
 */
#[ORM\Entity(repositoryClass: CourseRepository::class)]
#[ORM\Index(columns: ['learning_module_id', 'position'])]
#[ORM\Index(name: 'idx_course_fulltext', columns: ['code', 'title'], flags: ['fulltext'])]
class Course extends AbstractContentEntity
{
    #[ORM\ManyToOne]
    #[ORM\JoinColumn(nullable: false, onDelete: 'RESTRICT')]
    private LearningModule $learningModule;

    #[ORM\Column(length: 40)]
    private string $code = '';

    #[ORM\Column(type: Types::TEXT)]
    private string $title = '';

    #[ORM\Column]
    private int $durationMinutes = 60;

    #[ORM\Column(type: Types::TEXT, nullable: true)]
    private ?string $sourceReference = null;

    /** @var array<string, mixed> */
    #[ORM\Column(type: Types::JSON)]
    private array $introduction = [];

    /** @var list<array<string, mixed>> */
    #[ORM\Column(type: Types::JSON)]
    private array $sections = [];

    /** @var array<string, mixed> */
    #[ORM\Column(type: Types::JSON)]
    private array $synthesis = [];

    /** @var array<string, mixed> */
    #[ORM\Column(type: Types::JSON)]
    private array $memo = [];

    /** @var array<string, mixed> */
    #[ORM\Column(type: Types::JSON)]
    private array $practice = [];

    /** @var Collection<int, GlossaryTerm> */
    #[ORM\ManyToMany(targetEntity: GlossaryTerm::class)]
    #[ORM\JoinTable(name: 'course_glossary_term')]
    private Collection $glossaryTerms;

    public function __construct(string $slug)
    {
        parent::__construct($slug);
        $this->glossaryTerms = new ArrayCollection();
    }

    public function applyContent(array $fields): void
    {
        $this->learningModule = $fields['@relations']['learningModule'];
        $this->code = self::str($fields, 'code');
        $this->title = self::str($fields, 'title');
        $this->durationMinutes = max(5, (int) ($fields['duration_minutes'] ?? 60));
        $this->sourceReference = self::nullableStr($fields, 'source_reference');
        $this->introduction = self::arr($fields, 'introduction');
        $this->sections = array_values(self::arr($fields, 'sections'));
        $this->synthesis = self::arr($fields, 'synthesis');
        $this->memo = self::arr($fields, 'memo');
        $this->practice = self::arr($fields, 'practice');

        /** @var list<GlossaryTerm> $terms */
        $terms = $fields['@relations']['glossaryTerms'] ?? [];
        $this->glossaryTerms->clear();
        foreach ($terms as $term) {
            $this->glossaryTerms->add($term);
        }
    }

    public function getLearningModule(): LearningModule
    {
        return $this->learningModule;
    }

    public function getCode(): string
    {
        return $this->code;
    }

    public function getTitle(): string
    {
        return $this->title;
    }

    public function getDurationMinutes(): int
    {
        return $this->durationMinutes;
    }

    public function getSourceReference(): ?string
    {
        return $this->sourceReference;
    }

    /** @return array<string, mixed> */
    public function getIntroduction(): array
    {
        return $this->introduction;
    }

    /** @return list<array<string, mixed>> */
    public function getSections(): array
    {
        return $this->sections;
    }

    /** @return array<string, mixed> */
    public function getSynthesis(): array
    {
        return $this->synthesis;
    }

    /** @return array<string, mixed> */
    public function getMemo(): array
    {
        return $this->memo;
    }

    /** @return array<string, mixed> */
    public function getPractice(): array
    {
        return $this->practice;
    }

    /** @return Collection<int, GlossaryTerm> */
    public function getGlossaryTerms(): Collection
    {
        return $this->glossaryTerms;
    }
}
