<?php

declare(strict_types=1);

namespace App\Service\Content\Normalizer\Question;

use App\Service\Content\ImportReport;
use Symfony\Component\DependencyInjection\Attribute\AutoconfigureTag;

/**
 * Découpe une question brute en trois parties, une fois pour toutes à l'import :
 * payload (servi pendant le quiz), solution (jamais servie), feedback (servi après correction),
 * et, pour les questions comptables, les clés de barème dont dépend la correction (bareme_keys).
 */
#[AutoconfigureTag('app.question_normalizer')]
interface QuestionNormalizerInterface
{
    public function supports(string $type): bool;

    /**
     * @param array<string, mixed> $question
     *
     * @return array{payload: array<string, mixed>, solution: array<string, mixed>, feedback: array<string, mixed>, bareme_keys?: list<string>}
     */
    public function normalize(array $question, string $file, ImportReport $report): array;
}
