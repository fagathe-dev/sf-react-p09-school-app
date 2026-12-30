<?php

declare(strict_types=1);

namespace App\Service\Quiz\Validator;

/** Nettoyage commun de la partie publique d'une question (défense en profondeur : le payload n'en contient normalement pas). */
abstract class AbstractQuestionValidator implements QuestionValidatorInterface
{
    /** Clés de corrigé interdites dans une réponse API avant soumission, à toute profondeur. */
    public const array FORBIDDEN_KEYS = [
        'answer',
        'expected',
        'expected_entries',
        'expected_lines',
        'expected_formula',
        'accepted_codes',
        'formula',
        'formula_config',
        'journal_expected',
        'explanation_correct',
        'distractor_explanations',
        'reference_answer',
        'variables',
        'solution',
    ];

    public function sanitizeForClient(array $questionPayload): array
    {
        $clean = [];
        foreach ($questionPayload as $key => $value) {
            if (\is_string($key) && \in_array($key, self::FORBIDDEN_KEYS, true)) {
                continue;
            }
            $clean[$key] = \is_array($value) ? $this->sanitizeForClient($value) : $value;
        }

        return $clean;
    }
}
