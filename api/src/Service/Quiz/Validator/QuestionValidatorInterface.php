<?php

declare(strict_types=1);

namespace App\Service\Quiz\Validator;

use App\Entity\Question;
use App\Enum\QuestionTypeEnum;
use Symfony\Component\DependencyInjection\Attribute\AutoconfigureTag;

/**
 * Validateur d'un type de question (patron Stratégie, choisi par QuestionValidatorRegistry).
 * Ajouter un type = ajouter une classe taguée `app.quiz_validator`.
 *
 * Le validateur reçoit l'entité Question (payload, solution et feedback sont stockés séparément) et un
 * GradingContext (constantes nommées des formules). Aucune exécution de code : les questions d'audit de
 * code sont des QCM / vrai-faux dont l'extrait (`code_snippet`) est seulement affiché.
 */
#[AutoconfigureTag('app.quiz_validator')]
interface QuestionValidatorInterface
{
    public function supports(QuestionTypeEnum $type): bool;

    /**
     * Partie publique de la question : supprime toute clé de corrigé (answer, formula, variables,
     * explanation_correct…) avant sérialisation API.
     *
     * @param array<string, mixed> $questionPayload
     *
     * @return array<string, mixed>
     */
    public function sanitizeForClient(array $questionPayload): array;

    /** @param array<string, mixed> $userSubmission saisie brute de l'apprenant */
    public function validate(Question $question, array $userSubmission, GradingContext $context): ValidationResultDto;

    /**
     * Corrigé affichable (servi uniquement quand la politique d'affichage l'autorise).
     *
     * @return array<string, mixed>
     */
    public function expectedSolution(Question $question, GradingContext $context): array;
}
