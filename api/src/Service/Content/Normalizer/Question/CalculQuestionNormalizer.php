<?php

declare(strict_types=1);

namespace App\Service\Content\Normalizer\Question;

use App\Enum\QuestionTypeEnum;
use App\Service\Content\ImportReport;

/**
 * Calcul numérique (KPI, taux de conversion, écart-type, estimation de charge…). La formule et ses variables
 * restent côté serveur (FormulaEvaluator) : le client ne reçoit que l'unité et le nombre de décimales.
 *
 * Variables numériques à plat dans formula_config acceptées en plus de formula_config.variables.
 */
final class CalculQuestionNormalizer implements QuestionNormalizerInterface
{
    private const array RESERVED = ['formula', 'unit', 'tolerance', 'decimals', 'variables', 'bareme_refs', 'bareme_ref', 'reference_year'];

    public function supports(string $type): bool
    {
        return QuestionTypeEnum::Calcul->value === $type;
    }

    public function normalize(array $question, string $file, ImportReport $report): array
    {
        $config = (array) ($question['formula_config'] ?? []);
        $variables = array_map('floatval', array_filter((array) ($config['variables'] ?? []), 'is_numeric'));
        foreach ($config as $key => $value) {
            if (!\in_array($key, self::RESERVED, true) && (\is_int($value) || \is_float($value))) {
                $variables[(string) $key] = (float) $value;
            }
        }
        if (!isset($question['answer']) || !is_numeric($question['answer'])) {
            $report->error('CALCUL_ANSWER_MISSING', 'Réponse de référence absente ou non numérique.', $file, (string) ($question['slug'] ?? ''));
        }

        // Barèmes fiscaux et sociaux (questions comptables) : variable de formule => clé de barème, résolue avec
        // le barème figé de la tentative (une mise à jour annuelle des taux met à jour la bonne réponse)
        /** @var array<string, string> $refs */
        $refs = array_map('strval', (array) ($config['bareme_refs'] ?? []));
        if (isset($config['bareme_ref']) && \is_string($config['bareme_ref'])) {
            $refs['rate'] = $config['bareme_ref'];
        }
        $normalized = $this->base($question, $config, $variables);
        if ([] !== $refs) {
            $normalized['solution']['bareme_refs'] = $refs;
            $normalized['bareme_keys'] = array_values(array_unique(array_values($refs)));
        }

        return $normalized;
    }

    /**
     * @param array<string, mixed> $question
     * @param array<string, mixed> $config
     * @param array<string, float> $variables
     *
     * @return array{payload: array<string, mixed>, solution: array<string, mixed>, feedback: array<string, mixed>}
     */
    private function base(array $question, array $config, array $variables): array
    {
        return [
            'payload' => [
                'unit' => (string) ($config['unit'] ?? ''),
                'decimals' => isset($config['decimals']) ? (int) $config['decimals'] : null,
            ],
            'solution' => [
                'formula' => (string) ($config['formula'] ?? ''),
                'variables' => $variables,
                'tolerance' => (float) ($config['tolerance'] ?? 0),
                'reference_answer' => is_numeric($question['answer'] ?? null) ? (float) $question['answer'] : null,
                'unit' => (string) ($config['unit'] ?? ''),
            ],
            'feedback' => [
                'explanation' => (string) ($question['explanation_correct'] ?? ''),
            ],
        ];
    }
}
