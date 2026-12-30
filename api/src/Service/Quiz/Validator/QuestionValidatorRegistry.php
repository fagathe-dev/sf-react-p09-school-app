<?php

declare(strict_types=1);

namespace App\Service\Quiz\Validator;

use App\Entity\Question;
use Symfony\Component\DependencyInjection\Attribute\AutowireIterator;

/** Registre des validateurs tagués `app.quiz_validator` : un validateur par type de question. */
final readonly class QuestionValidatorRegistry
{
    /** @var list<QuestionValidatorInterface> */
    private array $validators;

    /** @param iterable<QuestionValidatorInterface> $validators */
    public function __construct(#[AutowireIterator('app.quiz_validator')] iterable $validators)
    {
        $this->validators = [...$validators];
    }

    public function for(Question $question): QuestionValidatorInterface
    {
        foreach ($this->validators as $validator) {
            if ($validator->supports($question->getType())) {
                return $validator;
            }
        }

        throw new \LogicException(\sprintf('Aucun validateur pour le type « %s ».', $question->getType()->value));
    }
}
