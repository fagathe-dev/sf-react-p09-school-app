<?php

declare(strict_types=1);

namespace App\Service\Content\Normalizer;

use App\Service\Content\ContentRecord;
use App\Service\Content\ImportReport;
use Symfony\Component\DependencyInjection\Attribute\AutoconfigureTag;

/**
 * Normaliseur d'un format de fichier du Drive vers des enregistrements canoniques.
 * Ajouter un format = ajouter une classe (découverte par le tag app.content_normalizer).
 */
#[AutoconfigureTag('app.content_normalizer')]
interface ContentNormalizerInterface
{
    /** @param array<string, mixed> $data */
    public function supports(array $data): bool;

    /**
     * @param array<string, mixed> $data
     *
     * @return iterable<ContentRecord>
     */
    public function normalize(array $data, string $file, ImportReport $report): iterable;
}
