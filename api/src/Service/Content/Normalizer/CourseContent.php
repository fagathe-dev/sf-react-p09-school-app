<?php

declare(strict_types=1);

namespace App\Service\Content\Normalizer;

/**
 * Forme canonique du contenu d'un chapitre (introduction, sections, synthèse, mémo, pratique, glossaire),
 * commune aux modules Data & Digital (mod-*.json) et aux parties d'UE des diplômes comptables (BTS CG, DCG, DSCG).
 *
 * Chaque champ accepte les variantes des deux familles de contenu : « position_dans_module » ou « position_dans_ue »,
 * « utilite_metier » ou « utilite_pratique_et_examen », synthèse « common_pitfalls », mémo comptable
 * (accounts_pcg, standard_entries, decision_tables, essential_rules, exam_tips), exercice « exam_exercise »…
 */
final class CourseContent
{
    /**
     * @param array<string, mixed> $intro
     *
     * @return array<string, mixed>
     */
    public static function introduction(array $intro): array
    {
        return [
            'position' => (string) ($intro['position_dans_module'] ?? $intro['position_dans_ue'] ?? $intro['position'] ?? ''),
            'objectives' => array_values((array) ($intro['objectives'] ?? [])),
            'prerequisites' => array_values((array) ($intro['prerequisites'] ?? [])),
            'utility' => (string) ($intro['utilite_metier'] ?? $intro['utilite_pratique_et_metier'] ?? $intro['utilite_pratique_et_examen'] ?? $intro['utility'] ?? ''),
            'plan' => array_values((array) ($intro['plan'] ?? [])),
            'duration_label' => (string) ($intro['duree_indicative'] ?? $intro['duration_label'] ?? ''),
        ];
    }

    /**
     * @param array<string, mixed> $section
     *
     * @return array<string, mixed>
     */
    public static function section(array $section): array
    {
        $table = $section['visual_table'] ?? $section['table'] ?? null;
        $case = $section['case_study'] ?? null;
        $code = $section['code_block'] ?? null;

        return array_filter([
            'id' => (string) ($section['id'] ?? ''),
            'title' => (string) ($section['title'] ?? ''),
            'level' => $section['level'] ?? null,
            'explanation' => (string) ($section['explanation'] ?? ''),
            'method_steps' => array_values((array) ($section['method_steps'] ?? [])),
            'examples' => array_filter((array) ($section['examples'] ?? [])),
            'code_block' => \is_array($code) ? self::codeBlock($code) : null,
            'visual_table' => \is_array($table) ? self::table($table) : null,
            'case_study' => \is_array($case) ? [
                'title' => $case['title'] ?? null,
                'enonce' => (string) ($case['enonce'] ?? ''),
                'correction' => (string) ($case['correction_detaillee'] ?? $case['correction'] ?? ''),
            ] : null,
            'pitfalls' => array_values((array) ($section['pitfalls'] ?? [])),
            'vigilance_exceptions' => array_values((array) ($section['vigilance_exceptions'] ?? [])),
            'linked_chapters' => array_values((array) ($section['linked_chapters'] ?? [])),
        ], static fn ($v): bool => null !== $v && [] !== $v && '' !== $v);
    }

    /**
     * @param array<string, mixed> $synthesis
     *
     * @return array<string, mixed>
     */
    public static function synthesis(array $synthesis): array
    {
        $table = $synthesis['summary_table'] ?? null;
        $expectations = $synthesis['exam_expectations'] ?? $synthesis['professional_expectations'] ?? $synthesis['interview_expectations'] ?? '';

        return [
            'key_points' => array_values((array) ($synthesis['key_points'] ?? [])),
            'rules_to_remember' => array_values((array) ($synthesis['rules_to_remember'] ?? [])),
            'method_steps' => array_values((array) ($synthesis['method_steps'] ?? [])),
            'summary_table' => \is_array($table) ? self::table($table) : null,
            // Pièges fréquents (UE comptables) rangés avec les confusions courantes
            'common_confusions' => array_values([...(array) ($synthesis['common_confusions'] ?? []), ...(array) ($synthesis['common_pitfalls'] ?? [])]),
            'exam_expectations' => \is_array($expectations) ? implode("\n", $expectations) : (string) $expectations,
        ];
    }

    /**
     * Mémo du chapitre. Champs comptables : comptes du PCG à connaître, écritures types (« Achat à crédit : Débit 607 |
     * Crédit 401 »), arbres de décision { question, branches[] }, règles essentielles et conseils d'examen.
     *
     * @param array<string, mixed> $memo
     *
     * @return array<string, mixed>
     */
    public static function memo(array $memo): array
    {
        $decisionTable = $memo['decision_table'] ?? null;

        $base = [
            'title' => $memo['title'] ?? null,
            'usage_note' => $memo['usage_note'] ?? null,
            'formulas_or_rules' => array_values([...(array) ($memo['formulas_or_rules'] ?? []), ...(array) ($memo['essential_rules'] ?? [])]),
            'syntax' => array_values(array_map(
                static fn (mixed $s): array => \is_array($s) ? self::codeBlock($s) : self::codeBlock(['code' => (string) $s]),
                (array) ($memo['syntax'] ?? []),
            )),
            'procedures_checklists' => array_values((array) ($memo['procedures_checklists'] ?? [])),
            'thresholds_deadlines' => array_values((array) ($memo['thresholds_deadlines'] ?? [])),
            'decision_table' => \is_array($decisionTable) ? self::table($decisionTable) : null,
        ];

        // Champs comptables : ajoutés seulement s'ils sont renseignés (empreinte des mémos Data inchangée)
        return [...$base, ...array_filter([
            'accounts_pcg' => array_values(array_map('strval', (array) ($memo['accounts_pcg'] ?? []))),
            'standard_entries' => array_values(array_map(
                static fn (mixed $entry): array => \is_array($entry)
                    ? ['title' => isset($entry['title']) ? (string) $entry['title'] : null, 'lines' => array_values(array_map('strval', (array) ($entry['lines'] ?? [])))]
                    : ['title' => null, 'lines' => [(string) $entry]],
                (array) ($memo['standard_entries'] ?? []),
            )),
            'decision_tables' => array_values(array_map(
                static fn (mixed $tree): array => [
                    'question' => (string) (((array) $tree)['question'] ?? ''),
                    'branches' => array_values(array_map('strval', (array) (((array) $tree)['branches'] ?? []))),
                ],
                (array) ($memo['decision_tables'] ?? []),
            )),
            'exam_tips' => array_values(array_map('strval', (array) ($memo['exam_tips'] ?? []))),
        ], static fn (array $list): bool => [] !== $list)];
    }

    /**
     * @param array<string, mixed> $practice
     *
     * @return array{off_app_tp?: array<string, mixed>, exercises: list<array<string, mixed>>}
     */
    public static function practice(array $practice): array
    {
        $kinds = ['guided_exercise' => 'guided', 'autonomous_exercise' => 'autonomous', 'transversal_case' => 'transversal', 'exam_exercise' => 'exam'];
        $exercises = [];
        foreach ($practice as $key => $exercise) {
            if ('off_app_tp' === $key || !\is_array($exercise)) {
                continue;
            }
            $exercises[] = [
                'kind' => $kinds[$key] ?? (string) $key,
                'slug' => $exercise['slug'] ?? null,
                'title' => (string) ($exercise['title'] ?? ''),
                'enonce' => (string) ($exercise['enonce'] ?? ''),
                'hints' => array_values((array) ($exercise['hints'] ?? [])),
                'questions' => array_values((array) ($exercise['questions'] ?? [])),
                'expected_method' => $exercise['expected_method'] ?? null,
                'correction' => (string) ($exercise['detailed_correction'] ?? $exercise['correction'] ?? ''),
            ];
        }

        $result = ['exercises' => $exercises];
        if (isset($practice['off_app_tp']) && \is_array($practice['off_app_tp'])) {
            $result['off_app_tp'] = self::offAppTp($practice['off_app_tp']);
        }

        return $result;
    }

    /**
     * Terme du glossaire. Deux formes : { term, simple_definition, technical_definition | dcg_definition, en, example,
     * confusion_a_eviter, tags } ou { term, simple_definition, definition, category, aliases }.
     *
     * @param array<string, mixed> $term
     *
     * @return array<string, mixed>
     */
    public static function glossaryTerm(array $term): array
    {
        $technical = (string) ($term['technical_definition'] ?? $term['dcg_definition'] ?? $term['definition'] ?? '');
        $aliases = array_values(array_map('strval', (array) ($term['aliases'] ?? [])));
        $tags = array_values(array_map('strval', (array) ($term['tags'] ?? [])));
        if (isset($term['category']) && '' !== (string) $term['category']) {
            $tags[] = (string) $term['category'];
        }

        return [
            'term' => (string) ($term['term'] ?? ''),
            'english_term' => $term['en'] ?? null,
            'simple_definition' => (string) ($term['simple_definition'] ?? ''),
            'technical_definition' => $technical,
            'example' => $term['example'] ?? null,
            'confusion_note' => $term['confusion_a_eviter'] ?? $term['confusion_with'] ?? null,
            'tags' => array_values(array_unique($tags)),
            'search_text' => SearchText::of((string) ($term['term'] ?? ''), (string) ($term['en'] ?? ''), implode(' ', $aliases), (string) ($term['simple_definition'] ?? ''), $technical),
        ];
    }

    /**
     * @param array<string, mixed> $block
     *
     * @return array{language: string, code: string, caption: ?string}
     */
    public static function codeBlock(array $block): array
    {
        return [
            'language' => mb_strtolower(trim((string) ($block['language'] ?? ''))),
            'code' => rtrim((string) ($block['code'] ?? '')),
            'caption' => isset($block['caption']) && '' !== (string) $block['caption'] ? (string) $block['caption'] : null,
        ];
    }

    /**
     * @param array<string, mixed> $snippet
     *
     * @return array{language: string, code: string}
     */
    public static function codeSnippet(array $snippet): array
    {
        return [
            'language' => mb_strtolower(trim((string) ($snippet['language'] ?? ''))),
            'code' => rtrim((string) ($snippet['code'] ?? '')),
        ];
    }

    /**
     * Fiche de TP hors application : l'apprenant réalise le travail en local (DBeaver, VS Code/Jupyter, Excel,
     * Power BI, Draw.io), puis s'auto-contrôle avec la checklist avant de consulter le corrigé.
     *
     * @param array<string, mixed> $tp
     *
     * @return array<string, mixed>
     */
    public static function offAppTp(array $tp): array
    {
        $solution = $tp['solution_code'] ?? '';

        return [
            'slug' => (string) ($tp['slug'] ?? ''),
            'title' => (string) ($tp['title'] ?? ''),
            'tools_required' => array_values(array_map('strval', (array) ($tp['tools_required'] ?? []))),
            'dataset_filename' => isset($tp['dataset_filename']) && '' !== (string) $tp['dataset_filename'] ? (string) $tp['dataset_filename'] : null,
            'business_brief' => (string) ($tp['business_brief'] ?? ''),
            'deliverables' => array_values(array_map('strval', (array) ($tp['deliverables'] ?? []))),
            'audit_checklist' => array_values(array_map('strval', (array) ($tp['audit_checklist'] ?? []))),
            // Corrigé : chaîne brute ou bloc { language, code, caption } (affiché replié, jamais exécuté)
            'solution_code' => \is_array($solution) ? self::codeBlock($solution) : self::codeBlock(['language' => (string) ($tp['solution_language'] ?? ''), 'code' => (string) $solution]),
            'storytelling_restitution' => (string) ($tp['storytelling_restitution'] ?? ''),
            'estimated_minutes' => isset($tp['estimated_minutes']) ? (int) $tp['estimated_minutes'] : null,
        ];
    }

    /**
     * @param array<string, mixed> $table
     *
     * @return array{title: ?string, headers: list<string>, rows: list<list<string|int|float|null>>}
     */
    public static function table(array $table): array
    {
        return [
            'title' => isset($table['title']) ? (string) $table['title'] : null,
            'headers' => array_values(array_map('strval', (array) ($table['headers'] ?? $table['columns'] ?? []))),
            'rows' => array_values(array_map(static fn (mixed $row): array => array_values((array) $row), (array) ($table['rows'] ?? []))),
        ];
    }

    /**
     * @param array<string, mixed> $item
     *
     * @return list<string>
     */
    public static function previous(array $item): array
    {
        return array_values(array_map('strval', (array) ($item['previous_slugs'] ?? [])));
    }

    public static function date(mixed $value): ?string
    {
        return \is_string($value) && 1 === preg_match('/^\d{4}-\d{2}-\d{2}$/', $value) ? $value : null;
    }
}
