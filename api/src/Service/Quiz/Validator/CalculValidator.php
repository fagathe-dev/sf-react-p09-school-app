<?php

declare(strict_types=1);

namespace App\Service\Quiz\Validator;

use App\Entity\Question;
use App\Enum\QuestionTypeEnum;
use App\Service\Quiz\AmountParser;
use App\Service\Quiz\FormulaEvaluator;
use App\Service\Quiz\FormulaException;

/**
 * Calcul (KPI, statistiques, estimation de charge…) : la valeur attendue est recalculée côté serveur par
 * FormulaEvaluator à partir de la formule et des variables de la solution (jamais exposées au client).
 * À défaut, réponse de référence du contenu.
 */
final class CalculValidator extends AbstractQuestionValidator
{
    public function __construct(
        private readonly FormulaEvaluator $formulaEvaluator,
        private readonly AmountParser $amountParser,
    ) {
    }

    public function supports(QuestionTypeEnum $type): bool
    {
        return QuestionTypeEnum::Calcul === $type;
    }

    public function validate(Question $question, array $userSubmission, GradingContext $context): ValidationResultDto
    {
        $value = $this->amountParser->parse($userSubmission['value'] ?? null);
        if (null === $value) {
            return ValidationResultDto::wrong([['code' => 'NOT_A_NUMBER', 'message' => 'La saisie n\'est pas un nombre.']]);
        }
        $expected = $this->expectedValue($question, $context);
        if (null === $expected) {
            return ValidationResultDto::wrong([['code' => 'NOT_GRADABLE', 'message' => 'Question non corrigeable (contenu incomplet).']]);
        }
        $tolerance = max((float) ($question->getSolution()['tolerance'] ?? 0), 1e-9);
        $correct = abs($value - $expected) <= $tolerance;

        return new ValidationResultDto($correct, $correct ? 1.0 : 0.0);
    }

    public function expectedSolution(Question $question, GradingContext $context): array
    {
        return [
            'expected' => $this->expectedValue($question, $context),
            'unit' => (string) ($question->getSolution()['unit'] ?? ''),
            'tolerance' => (float) ($question->getSolution()['tolerance'] ?? 0),
        ];
    }

    public function expectedValue(Question $question, GradingContext $context): ?float
    {
        $solution = $question->getSolution();
        $variables = $context->variables(
            array_map('floatval', (array) ($solution['variables'] ?? [])),
            array_map('strval', (array) ($solution['bareme_refs'] ?? [])),
        );
        if ('' !== (string) ($solution['formula'] ?? '')) {
            try {
                return $this->formulaEvaluator->evaluate((string) $solution['formula'], $variables);
            } catch (FormulaException) {
                // repli sur la réponse de référence
            }
        }

        return is_numeric($solution['reference_answer'] ?? null) ? (float) $solution['reference_answer'] : null;
    }
}
