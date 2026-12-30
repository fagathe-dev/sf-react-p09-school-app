<?php

declare(strict_types=1);

namespace App\Entity;

use App\Enum\QuestionTypeEnum;
use App\Repository\QuestionRepository;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;

/**
 * Question d'une banque de quiz.
 *
 * Le découpage est fait une fois pour toutes à l'import :
 * - payload  : servi pendant le quiz (choix, unité, extrait de code à auditer…), sans aucune réponse ;
 * - solution : JAMAIS sérialisée (clé de réponse, formule, variables, tolérance) ;
 * - feedback : servi seulement après correction (explications, raisons des distracteurs).
 */
#[ORM\Entity(repositoryClass: QuestionRepository::class)]
#[ORM\Index(columns: ['quiz_id', 'position'])]
class Question extends AbstractContentEntity
{
    /** Délai de réponse minimal d'une question (secondes), appliqué à l'import quel que soit le contenu. */
    public const int MIN_TIMEOUT_SECONDS = 45;

    /**
     * Délais minimaux plus longs pour les questions de calcul (KPI, statistiques, estimations de charge).
     * Les questions d'audit de code (code_snippet) ajoutent 30 s de lecture (voir applyContent).
     */
    public const array MIN_TIMEOUT_BY_TYPE = [
        'calcul' => 90,
        // exercices comptables : calculs à la calculatrice puis saisie de plusieurs lignes ou cellules
        'bordereau' => 240,
        'tableau_interactif' => 240,
    ];

    /** Temps de lecture ajouté quand la question présente un extrait de code à auditer. */
    public const int CODE_SNIPPET_EXTRA_SECONDS = 30;

    /** Délai minimal d'un type de question (le délai du contenu s'applique s'il est plus long). */
    public static function minTimeoutFor(QuestionTypeEnum|string $type): int
    {
        $value = $type instanceof QuestionTypeEnum ? $type->value : $type;

        return self::MIN_TIMEOUT_BY_TYPE[$value] ?? self::MIN_TIMEOUT_SECONDS;
    }

    #[ORM\ManyToOne]
    #[ORM\JoinColumn(nullable: false, onDelete: 'RESTRICT')]
    private Quiz $quiz;

    #[ORM\Column(length: 30, enumType: QuestionTypeEnum::class)]
    private QuestionTypeEnum $type = QuestionTypeEnum::Qcm;

    #[ORM\Column(length: 20)]
    private string $difficulty = 'entrainement';

    #[ORM\Column]
    private int $timeoutSeconds = 45;

    #[ORM\Column]
    private float $points = 1;

    #[ORM\Column(length: 255)]
    private string $notionTested = '';

    #[ORM\Column(type: Types::TEXT)]
    private string $prompt = '';

    /** @var array<string, mixed> */
    #[ORM\Column(type: Types::JSON)]
    private array $payload = [];

    /** @var array<string, mixed> */
    #[ORM\Column(type: Types::JSON)]
    private array $solution = [];

    /** @var array<string, mixed> */
    #[ORM\Column(type: Types::JSON)]
    private array $feedback = [];

    /** @var list<string> clés de barème utilisées par la correction (taux figés au démarrage de la tentative) */
    #[ORM\Column(type: Types::JSON)]
    private array $baremeKeys = [];

    public function applyContent(array $fields): void
    {
        $this->quiz = $fields['@relations']['quiz'];
        $this->type = QuestionTypeEnum::from(self::str($fields, 'type'));
        $this->difficulty = self::str($fields, 'difficulty', 'entrainement');
        $this->payload = self::arr($fields, 'payload');
        $minimum = self::minTimeoutFor($this->type) + (isset($this->payload['code_snippet']) ? self::CODE_SNIPPET_EXTRA_SECONDS : 0);
        $this->timeoutSeconds = max($minimum, (int) ($fields['timeout_seconds'] ?? 0));
        $this->points = (float) ($fields['points'] ?? 1);
        $this->notionTested = mb_substr(self::str($fields, 'notion_tested'), 0, 255);
        $this->prompt = self::str($fields, 'prompt');
        $this->solution = self::arr($fields, 'solution');
        $this->feedback = self::arr($fields, 'feedback');
        $this->baremeKeys = array_values(array_map('strval', self::arr($fields, 'bareme_keys')));
    }

    /** @return list<string> */
    public function getBaremeKeys(): array
    {
        return $this->baremeKeys;
    }

    public function getQuiz(): Quiz
    {
        return $this->quiz;
    }

    public function getType(): QuestionTypeEnum
    {
        return $this->type;
    }

    public function getDifficulty(): string
    {
        return $this->difficulty;
    }

    public function getTimeoutSeconds(): int
    {
        return $this->timeoutSeconds;
    }

    public function getPoints(): float
    {
        return $this->points;
    }

    public function getNotionTested(): string
    {
        return $this->notionTested;
    }

    public function getPrompt(): string
    {
        return $this->prompt;
    }

    /** @return array<string, mixed> */
    public function getPayload(): array
    {
        return $this->payload;
    }

    /** @return array<string, mixed> */
    public function getSolution(): array
    {
        return $this->solution;
    }

    /** @return array<string, mixed> */
    public function getFeedback(): array
    {
        return $this->feedback;
    }

    /** @return array{language: string, code: string}|null extrait de code à auditer (servi avec la question) */
    public function getCodeSnippet(): ?array
    {
        $snippet = $this->payload['code_snippet'] ?? null;

        return \is_array($snippet) ? $snippet : null;
    }
}
