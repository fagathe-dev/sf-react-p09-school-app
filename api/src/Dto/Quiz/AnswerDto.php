<?php

declare(strict_types=1);

namespace App\Dto\Quiz;

use Symfony\Component\Validator\Constraints as Assert;

/**
 * Réponse à la question en cours. `response` dépend du type :
 * { key } (QCM, vrai/faux), { value } (calcul).
 */
final readonly class AnswerDto
{
    /** @param array<string, mixed> $response */
    public function __construct(
        #[Assert\NotBlank(message: 'La question est obligatoire.')]
        public string $questionSlug = '',
        #[Assert\Type('array')]
        public array $response = [],
    ) {
    }
}
