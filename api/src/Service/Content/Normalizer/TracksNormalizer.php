<?php

declare(strict_types=1);

namespace App\Service\Content\Normalizer;

use App\Entity\LearningModule;
use App\Entity\Track;
use App\Entity\TrackModule;
use App\Service\Content\ContentRecord;
use App\Service\Content\ImportReport;

/**
 * tracks.json → parcours (Track) et leurs liaisons ordonnées aux modules (TrackModule).
 *
 * {
 *   "tracks": [{
 *     "slug": "data-analyst", "title": "…", "description": "…", "level": "…", "icon": "chart", "order": 2,
 *     "tools": ["DBeaver", "Excel", "Power BI"],
 *     "modules": [{ "module_slug": "mod-sql-fondamental", "position": 1, "is_optional": false }, …]
 *   }, …]
 * }
 */
final class TracksNormalizer implements ContentNormalizerInterface
{
    public function supports(array $data): bool
    {
        // Un fichier de module peut aussi déclarer « tracks » (liste de slugs) : il relève du ModuleNormalizer
        return isset($data['tracks']) && \is_array($data['tracks']) && !isset($data['module_slug']);
    }

    public function normalize(array $data, string $file, ImportReport $report): iterable
    {
        foreach (array_values((array) $data['tracks']) as $index => $track) {
            $track = (array) $track;
            $slug = (string) ($track['slug'] ?? '');
            $fields = [
                'title' => (string) ($track['title'] ?? ''),
                'description' => (string) ($track['description'] ?? ''),
                'level' => (string) ($track['level'] ?? ''),
                'icon' => $track['icon'] ?? null,
                'tools' => array_values(array_map('strval', (array) ($track['tools'] ?? []))),
            ];
            // Famille et prérequis : ajoutés seulement s'ils sont déclarés (empreinte des parcours Data inchangée)
            if (Track::CATEGORY_COMPTA === ($track['category'] ?? null)) {
                $fields['category'] = Track::CATEGORY_COMPTA;
            }
            if (isset($track['prerequisite']) && '' !== (string) $track['prerequisite']) {
                $fields['prerequisite'] = (string) $track['prerequisite'];
            }
            yield new ContentRecord(Track::class, $slug, (int) ($track['order'] ?? $index + 1), $fields, [], $file, self::date($track['updated_at'] ?? null), array_values(array_map('strval', (array) ($track['previous_slugs'] ?? []))));

            $positions = [];
            foreach (array_values((array) ($track['modules'] ?? [])) as $i => $link) {
                $link = (array) $link;
                $moduleSlug = (string) ($link['module_slug'] ?? '');
                $position = (int) ($link['position'] ?? $i + 1);
                if ('' === $moduleSlug) {
                    $report->error('TRACK_MODULE_SLUG_MISSING', \sprintf('Liaison n° %d sans module_slug.', $i + 1), $file, $slug);
                    continue;
                }
                if (isset($positions[$position])) {
                    $report->warning('TRACK_MODULE_POSITION_DUPLICATE', \sprintf('Position %d utilisée deux fois (%s, %s).', $position, $positions[$position], $moduleSlug), $file, $slug);
                }
                $positions[$position] = $moduleSlug;

                yield new ContentRecord(TrackModule::class, TrackModule::slugFor($slug, $moduleSlug), $position, [
                    'is_optional' => (bool) ($link['is_optional'] ?? false),
                ], [
                    'track' => [Track::class, $slug],
                    'module' => [LearningModule::class, $moduleSlug],
                ], $file);
            }
        }
    }

    private static function date(mixed $value): ?string
    {
        return \is_string($value) && 1 === preg_match('/^\d{4}-\d{2}-\d{2}$/', $value) ? $value : null;
    }
}
