<?php

declare(strict_types=1);

namespace App\Service\Content\Normalizer;

use App\Entity\LearningModule;
use App\Entity\Track;
use App\Entity\TrackModule;
use App\Service\Content\ContentRecord;
use App\Service\Content\ImportReport;

/**
 * Fichier de module (modules/mod-<slug>.json) → module, chapitres (Course), glossaire, quiz, questions.
 *
 * Le texte riche garde ses balises DSL ({{terme:…}}, {{secret:…}}, {{hl:…}}, **gras**, $maths$).
 * Champs propres au LMS Data & Digital (tous facultatifs) :
 * - course.sections[].code_block  : { language, code, caption } (langages : ContentValidator::CODE_BLOCK_LANGUAGES) ;
 * - quiz.questions[].code_snippet : { language, code } (questions d'audit de code, mêmes langages) ;
 * - practice.off_app_tp           : fiche de TP réalisée hors application, sur les outils de l'apprenant.
 * Aucun code n'est jamais exécuté : ces blocs sont seulement affichés.
 */
final class ModuleNormalizer implements ContentNormalizerInterface
{
    /** Préfixes de numérotation par parcours dans module_code (« Module DA2 / BA4 / DE2 »). */
    private const array TRACK_CODE_PREFIXES = [
        'DA' => 'data-analyst',
        'BA' => 'business-analyst',
        'DE' => 'data-engineer',
        'PM' => 'chef-de-projet',
        'CP' => 'chef-de-projet',
    ];

    public function __construct(
        private readonly ChapterNormalizer $chapterNormalizer,
    ) {
    }

    public function supports(array $data): bool
    {
        return isset($data['module_slug']) && \is_string($data['module_slug']);
    }

    public function normalize(array $data, string $file, ImportReport $report): iterable
    {
        $moduleSlug = (string) $data['module_slug'];
        if (!str_starts_with($moduleSlug, 'mod-')) {
            $report->warning('MODULE_SLUG_PREFIX', 'Le slug d\'un module commence normalement par « mod- ».', $file, $moduleSlug);
        }
        $rules = (array) ($data['validation_rules'] ?? []);
        $allowedTypes = ChapterNormalizer::allowedTypes($data, ['qcm', 'vrai_faux', 'calcul']);

        $order = self::moduleOrder($data);
        yield new ContentRecord(LearningModule::class, $moduleSlug, $order, [
            'code' => (string) ($data['code'] ?? $data['module_code'] ?? ''),
            'title' => (string) ($data['title'] ?? $data['module_title'] ?? ''),
            'description' => (string) ($data['description'] ?? ''),
            'domain' => (string) ($data['domain'] ?? $data['pole'] ?? ''),
            'level' => (string) ($data['level'] ?? ''),
            'estimated_hours' => $data['estimated_hours'] ?? null,
            'tags' => array_values(array_map('strval', (array) ($data['tags'] ?? []))),
            'tools' => array_values(array_map('strval', (array) ($data['tools'] ?? []))),
            'allowed_question_types' => $allowedTypes,
            'pass_threshold_percent' => max(75, (float) ($rules['pass_threshold_percent'] ?? 75)),
            'max_attempts' => (int) ($rules['max_attempts'] ?? 3),
            'lockout_hours' => (int) ($rules['lockout_hours'] ?? 24),
            'sequential_lock' => (bool) ($rules['sequential_lock'] ?? true),
            'business_case' => (array) ($data['business_case'] ?? $data['fil_rouge_entreprise'] ?? []),
            'source_meta' => array_filter([
                'schema_version' => $data['schema_version'] ?? null,
                'author' => $data['author'] ?? null,
                'status' => $data['statut'] ?? null,
            ]),
        ], [], $file, CourseContent::date($data['updated_at'] ?? null), CourseContent::previous($data));

        // Rattachement déclaré dans le module (« tracks »: [slugs]) ; tracks.json reste prioritaire s'il déclare la même liaison
        $optional = \in_array(mb_strtolower((string) ($data['statut'] ?? '')), ['optionnel', 'facultatif', 'optional'], true);
        foreach (array_values(array_unique(array_map('strval', array_filter((array) ($data['tracks'] ?? []), 'is_string')))) as $trackSlug) {
            yield new ContentRecord(TrackModule::class, TrackModule::slugFor($trackSlug, $moduleSlug), self::trackOrder($data, $trackSlug, $order), [
                'is_optional' => $optional,
            ], [
                'track' => [Track::class, $trackSlug],
                'module' => [LearningModule::class, $moduleSlug],
            ], $file);
        }

        foreach (array_values((array) ($data['chapters'] ?? [])) as $index => $chapter) {
            yield from $this->chapterNormalizer->normalize((array) $chapter, $index, $moduleSlug, $rules, $allowedTypes, $file, $report);
        }
    }

    /**
     * Ordre du module : « order » explicite, sinon le numéro de « module_code » (« Module 3 » → 3).
     *
     * @param array<string, mixed> $data
     */
    private static function moduleOrder(array $data): int
    {
        if (isset($data['order']) && is_numeric($data['order'])) {
            return (int) $data['order'];
        }

        return 1 === preg_match('/(\d+)/', (string) ($data['module_code'] ?? $data['code'] ?? ''), $m) ? (int) $m[1] : 0;
    }

    /**
     * Rang du module dans un parcours : numéro propre au parcours s'il figure dans module_code
     * (« DA2 / BA4 / DE2 » → 4 pour business-analyst), sinon rang général du module.
     *
     * @param array<string, mixed> $data
     */
    private static function trackOrder(array $data, string $trackSlug, int $default): int
    {
        preg_match_all('/\b(DA|BA|DE|PM|CP)\s*(\d+)/i', (string) ($data['module_code'] ?? $data['code'] ?? ''), $matches, \PREG_SET_ORDER);
        foreach ($matches as [, $prefix, $number]) {
            if ((self::TRACK_CODE_PREFIXES[mb_strtoupper($prefix)] ?? null) === $trackSlug) {
                return (int) $number;
            }
        }

        return $default;
    }
}
