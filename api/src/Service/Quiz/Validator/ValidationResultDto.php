<?php

declare(strict_types=1);

namespace App\Service\Quiz\Validator;

/**
 * Résultat de la correction d'une réponse.
 *
 * - `feedback` : diagnostics métier (code + message), jamais la réponse attendue ;
 * - `details` : détail structuré non révélateur (statut de chaque ligne / cellule, équilibre, lignes manquantes) ;
 * - `expectedSolution` / `explanationCorrect` : corrigé, servi seulement quand la politique d'affichage l'autorise.
 */
final readonly class ValidationResultDto
{
    /**
     * @param list<array{code: string, message: string}> $feedback
     * @param array<string, mixed>                        $details
     * @param array<string, mixed>|null                   $expectedSolution
     */
    public function __construct(
        public bool $isCorrect,
        public float $scoreRatio,
        public array $feedback = [],
        public array $details = [],
        public ?array $expectedSolution = null,
        public ?string $explanationCorrect = null,
    ) {
    }

    /** @param list<array{code: string, message: string}> $feedback */
    public static function wrong(array $feedback): self
    {
        return new self(false, 0.0, $feedback);
    }

    /** @param array<string, mixed> $expectedSolution */
    public function revealed(array $expectedSolution, string $explanation): self
    {
        return new self($this->isCorrect, $this->scoreRatio, $this->feedback, $this->details, $expectedSolution, $explanation);
    }

    /** @return array<string, mixed> */
    public function toArray(): array
    {
        return [
            'is_correct' => $this->isCorrect,
            'score_ratio' => round($this->scoreRatio, 4),
            'feedback' => $this->feedback,
            'details' => $this->details,
            'expected_solution' => $this->expectedSolution,
            'explanation_correct' => $this->explanationCorrect,
        ];
    }
}
