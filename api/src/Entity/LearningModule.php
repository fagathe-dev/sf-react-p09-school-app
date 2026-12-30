<?php

declare(strict_types=1);

namespace App\Entity;

use App\Repository\LearningModuleRepository;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;

/**
 * Module de formation (fichier mod-<slug>.json) : unité pédagogique autonome et mutualisable entre parcours.
 *
 * Il porte les règles de validation de ses chapitres (seuil, essais, verrou, déblocage séquentiel),
 * qui étaient auparavant portées par l'UE comptable.
 */
#[ORM\Entity(repositoryClass: LearningModuleRepository::class)]
#[ORM\Index(name: 'idx_learning_module_fulltext', columns: ['title', 'description'], flags: ['fulltext'])]
class LearningModule extends AbstractContentEntity
{
    #[ORM\Column(length: 60)]
    private string $code = '';

    #[ORM\Column(length: 255)]
    private string $title = '';

    #[ORM\Column(type: Types::TEXT)]
    private string $description = '';

    /** Domaine du module (SQL, Python, BI, Data Engineering, Gestion de projet…). */
    #[ORM\Column(length: 80)]
    private string $domain = '';

    #[ORM\Column(length: 40)]
    private string $level = '';

    #[ORM\Column(nullable: true)]
    private ?float $estimatedHours = null;

    /** @var list<string> */
    #[ORM\Column(type: Types::JSON)]
    private array $tags = [];

    /** @var list<string> outils installés en local par l'apprenant (DBeaver, VS Code/Jupyter, Excel, Power BI, Draw.io) */
    #[ORM\Column(type: Types::JSON)]
    private array $tools = [];

    /** @var list<string> */
    #[ORM\Column(type: Types::JSON)]
    private array $allowedQuestionTypes = [];

    #[ORM\Column]
    private float $passThresholdPercent = 75;

    #[ORM\Column]
    private int $maxAttempts = 3;

    #[ORM\Column]
    private int $lockoutHours = 24;

    /** validation_rules.sequential_lock : chapitres débloqués un à un dans le module. */
    #[ORM\Column(options: ['default' => true])]
    private bool $sequentialLock = true;

    /** @var array<string, mixed> cas fil rouge (entreprise fictive, jeu de données de référence) */
    #[ORM\Column(type: Types::JSON)]
    private array $businessCase = [];

    /** @var array<string, mixed> */
    #[ORM\Column(type: Types::JSON)]
    private array $sourceMeta = [];

    /**
     * Unité d'enseignement de rattachement (diplômes comptables : une partie d'UE = un module) :
     * { slug, code, title, number, pole, is_mandatory }. Null pour un module Data & Digital.
     *
     * @var array<string, mixed>|null
     */
    #[ORM\Column(type: Types::JSON, nullable: true)]
    private ?array $unit = null;

    /**
     * Cas de synthèse de fin de partie : { slug, title, duration_label, context, annexes, questions, correction }.
     *
     * @var array<string, mixed>|null
     */
    #[ORM\Column(type: Types::JSON, nullable: true)]
    private ?array $synthesisCase = null;

    public function applyContent(array $fields): void
    {
        $this->code = self::str($fields, 'code');
        $this->title = mb_substr(self::str($fields, 'title'), 0, 255);
        $this->description = self::str($fields, 'description');
        $this->domain = self::str($fields, 'domain');
        $this->level = self::str($fields, 'level');
        $this->estimatedHours = isset($fields['estimated_hours']) ? (float) $fields['estimated_hours'] : null;
        $this->tags = array_values(array_map('strval', self::arr($fields, 'tags')));
        $this->tools = array_values(array_map('strval', self::arr($fields, 'tools')));
        $this->allowedQuestionTypes = array_values(array_map('strval', self::arr($fields, 'allowed_question_types')));
        $this->passThresholdPercent = (float) ($fields['pass_threshold_percent'] ?? 75);
        $this->maxAttempts = (int) ($fields['max_attempts'] ?? 3);
        $this->lockoutHours = (int) ($fields['lockout_hours'] ?? 24);
        $this->sequentialLock = (bool) ($fields['sequential_lock'] ?? true);
        $this->businessCase = self::arr($fields, 'business_case');
        $this->sourceMeta = self::arr($fields, 'source_meta');
        $this->unit = \is_array($fields['unit'] ?? null) && [] !== $fields['unit'] ? $fields['unit'] : null;
        $this->synthesisCase = \is_array($fields['synthesis_case'] ?? null) && [] !== $fields['synthesis_case'] ? $fields['synthesis_case'] : null;
    }

    /** @return array<string, mixed>|null */
    public function getUnit(): ?array
    {
        return $this->unit;
    }

    /** @return array<string, mixed>|null */
    public function getSynthesisCase(): ?array
    {
        return $this->synthesisCase;
    }

    public function getCode(): string
    {
        return $this->code;
    }

    public function getTitle(): string
    {
        return $this->title;
    }

    public function getDescription(): string
    {
        return $this->description;
    }

    public function getDomain(): string
    {
        return $this->domain;
    }

    public function getLevel(): string
    {
        return $this->level;
    }

    public function getEstimatedHours(): ?float
    {
        return $this->estimatedHours;
    }

    /** @return list<string> */
    public function getTags(): array
    {
        return $this->tags;
    }

    /** @return list<string> */
    public function getTools(): array
    {
        return $this->tools;
    }

    /** @return list<string> */
    public function getAllowedQuestionTypes(): array
    {
        return $this->allowedQuestionTypes;
    }

    public function getPassThresholdPercent(): float
    {
        return $this->passThresholdPercent;
    }

    public function getMaxAttempts(): int
    {
        return $this->maxAttempts;
    }

    public function getLockoutHours(): int
    {
        return $this->lockoutHours;
    }

    public function hasSequentialLock(): bool
    {
        return $this->sequentialLock;
    }

    /** @return array<string, mixed> */
    public function getBusinessCase(): array
    {
        return $this->businessCase;
    }

    /** @return array<string, mixed> */
    public function getSourceMeta(): array
    {
        return $this->sourceMeta;
    }
}
