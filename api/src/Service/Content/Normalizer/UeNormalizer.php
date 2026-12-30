<?php

declare(strict_types=1);

namespace App\Service\Content\Normalizer;

use App\Entity\LearningModule;
use App\Entity\Track;
use App\Entity\TrackModule;
use App\Service\Content\ContentRecord;
use App\Service\Content\ImportReport;

/**
 * Fichier d'UE des diplômes comptables (data/bts, data/dcg, data/dscg) → modules, chapitres, glossaire, quiz.
 *
 * - le diplôme (« diplome » : btscg, dcg, dscg) est le parcours de rattachement (déclaré dans tracks-compta.json) ;
 * - chaque partie de l'UE devient un module (slug de la partie), rangé dans le parcours à la position
 *   numéro d'UE × 100 + ordre de la partie, et porte son UE (« unit ») pour le regroupement à l'affichage ;
 * - le cas de synthèse de fin de partie (« cas_de_synthese », deux variantes de champs) est porté par le module ;
 * - un fichier contient une partie (« partie », BTS) ou plusieurs (« parties », DCG / DSCG).
 */
final class UeNormalizer implements ContentNormalizerInterface
{
    /** Niveau affiché par diplôme. */
    private const array LEVELS = ['btscg' => 'Bac+2', 'dcg' => 'Bac+3', 'dscg' => 'Bac+5'];

    public function __construct(
        private readonly ChapterNormalizer $chapterNormalizer,
    ) {
    }

    public function supports(array $data): bool
    {
        return isset($data['ue_slug']) && \is_string($data['ue_slug']) && !isset($data['module_slug']);
    }

    public function normalize(array $data, string $file, ImportReport $report): iterable
    {
        $ueSlug = (string) $data['ue_slug'];
        $diploma = mb_strtolower(trim((string) ($data['diplome'] ?? '')));
        if ('' === $diploma) {
            $report->error('UE_DIPLOMA_MISSING', 'Champ « diplome » absent : impossible de rattacher l\'UE à un parcours.', $file, $ueSlug);

            return;
        }
        $ueCode = trim((string) ($data['ue_code'] ?? ''));
        $number = 1 === preg_match('/(\d+)\s*$/', $ueCode, $m) ? (int) $m[1] : 0;
        $rules = (array) ($data['validation_rules'] ?? []);
        $allowedTypes = ChapterNormalizer::allowedTypes($data, ['qcm', 'vrai_faux']);
        $mandatory = !\in_array(mb_strtolower((string) ($data['statut'] ?? 'obligatoire')), ['facultative', 'facultatif', 'optionnel', 'optional'], true);
        $unit = [
            'slug' => $ueSlug,
            'code' => $ueCode,
            'title' => (string) ($data['ue_title'] ?? ''),
            'number' => $number,
            'pole' => (string) ($data['pole'] ?? ''),
            'is_mandatory' => $mandatory,
            'diploma' => $diploma,
        ];

        $parts = isset($data['parties']) && \is_array($data['parties'])
            ? array_values($data['parties'])
            : (isset($data['partie']) && \is_array($data['partie']) ? [$data['partie']] : []);
        if ([] === $parts) {
            $report->error('UE_NO_PART', 'Aucune partie (« parties » ou « partie ») dans le fichier d\'UE.', $file, $ueSlug);
        }

        foreach ($parts as $part) {
            $part = (array) $part;
            $moduleSlug = (string) ($part['slug'] ?? '');
            $order = (int) ($part['order'] ?? 0);
            $chapters = array_values(array_filter((array) ($part['chapters'] ?? []), 'is_array'));
            $hours = $part['official_hours'] ?? null;
            if (!is_numeric($hours)) {
                $minutes = array_sum(array_map(static fn (array $c): int => (int) ($c['duration_minutes'] ?? 0), $chapters));
                $hours = $minutes > 0 ? round($minutes / 60, 1) : null;
            }

            yield new ContentRecord(LearningModule::class, $moduleSlug, $number * 100 + $order, [
                'code' => '' !== $ueCode ? \sprintf('%s.%d', $ueCode, $order) : (string) $order,
                'title' => (string) ($part['title'] ?? ''),
                'description' => (string) ($part['description'] ?? ''),
                'domain' => (string) ($data['pole'] ?? ''),
                'level' => self::LEVELS[$diploma] ?? '',
                'estimated_hours' => null !== $hours ? (float) $hours : null,
                'tags' => array_values(array_filter([mb_strtoupper($diploma), $ueCode])),
                'tools' => [],
                'allowed_question_types' => $allowedTypes,
                'pass_threshold_percent' => max(75, (float) ($rules['pass_threshold_percent'] ?? 75)),
                'max_attempts' => (int) ($rules['max_attempts'] ?? 3),
                'lockout_hours' => (int) ($rules['lockout_hours'] ?? 24),
                'sequential_lock' => (bool) ($rules['sequential_lock'] ?? true),
                'business_case' => (array) ($data['fil_rouge_entreprise'] ?? []),
                'source_meta' => array_filter([
                    'schema_version' => $data['schema_version'] ?? null,
                    'referentiel' => $data['referentiel'] ?? null,
                    'source_officielle' => $data['source_officielle'] ?? null,
                    'status' => $data['statut'] ?? null,
                ]),
                'unit' => $unit,
                'synthesis_case' => \is_array($part['cas_de_synthese'] ?? null) ? self::synthesisCase($part['cas_de_synthese']) : null,
            ], [], $file, CourseContent::date($data['updated_at'] ?? null), CourseContent::previous($part));

            yield new ContentRecord(TrackModule::class, TrackModule::slugFor($diploma, $moduleSlug), $number * 100 + $order, [
                'is_optional' => !$mandatory,
            ], [
                'track' => [Track::class, $diploma],
                'module' => [LearningModule::class, $moduleSlug],
            ], $file);

            foreach ($chapters as $index => $chapter) {
                yield from $this->chapterNormalizer->normalize($chapter, $index, $moduleSlug, $rules, $allowedTypes, $file, $report);
            }
        }
    }

    /**
     * Cas de synthèse : { slug, title, duree_indicative, contexte, annexes, questions, detailed_correction }
     * ou { slug, title, context, questions, correction }.
     *
     * @param array<string, mixed> $case
     *
     * @return array<string, mixed>
     */
    private static function synthesisCase(array $case): array
    {
        $text = static fn (mixed $value): string => \is_array($value) ? implode("\n\n", array_map('strval', array_filter($value, 'is_scalar'))) : (string) $value;

        return [
            'slug' => (string) ($case['slug'] ?? ''),
            'title' => (string) ($case['title'] ?? ''),
            'duration_label' => (string) ($case['duree_indicative'] ?? ''),
            'context' => $text($case['contexte'] ?? $case['context'] ?? ''),
            'annexes' => array_values(array_map('strval', array_filter((array) ($case['annexes'] ?? []), 'is_scalar'))),
            'questions' => array_values(array_map('strval', array_filter((array) ($case['questions'] ?? []), 'is_scalar'))),
            'correction' => $text($case['detailed_correction'] ?? $case['correction'] ?? ''),
        ];
    }
}
