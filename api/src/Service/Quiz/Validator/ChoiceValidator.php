<?php

declare(strict_types=1);

namespace App\Service\Quiz\Validator;

use App\Entity\Question;
use App\Enum\QuestionTypeEnum;

/** QCM et vrai/faux : la clé choisie doit être la clé de réponse. */
final class ChoiceValidator extends AbstractQuestionValidator
{
    public function supports(QuestionTypeEnum $type): bool
    {
        return QuestionTypeEnum::Qcm === $type || QuestionTypeEnum::TrueFalse === $type;
    }

    public function validate(Question $question, array $userSubmission, GradingContext $context): ValidationResultDto
    {
        $key = \is_scalar($userSubmission['key'] ?? null) ? (string) $userSubmission['key'] : '';
        if ('' === $key) {
            return ValidationResultDto::wrong([['code' => 'NO_ANSWER', 'message' => 'Aucune réponse sélectionnée.']]);
        }
        $expected = (string) ($question->getSolution()['answer'] ?? '');
        $correct = '' !== $expected && $key === $expected;

        return new ValidationResultDto($correct, $correct ? 1.0 : 0.0);
    }

    public function expectedSolution(Question $question, GradingContext $context): array
    {
        $answer = (string) ($question->getSolution()['answer'] ?? '');
        $label = '';
        foreach ((array) ($question->getPayload()['choices'] ?? []) as $choice) {
            if (($choice['key'] ?? null) === $answer) {
                $label = (string) ($choice['label'] ?? '');
            }
        }

        return ['answerKey' => $answer, 'answerLabel' => $label];
    }
}
