<?php

declare(strict_types=1);

namespace App\Service\Content\Validation;

use App\Entity\Course;
use App\Entity\GlossaryTerm;
use App\Entity\LearningModule;
use App\Entity\BaremeRate;
use App\Entity\MementoBoard;
use App\Entity\PcgAccount;
use App\Entity\Question;
use App\Entity\Track;
use App\Entity\TrackModule;
use App\Enum\QuestionTypeEnum;
use App\Repository\BaremeRateRepository;
use App\Repository\BaremeSetRepository;
use App\Repository\GlossaryTermRepository;
use App\Repository\LearningModuleRepository;
use App\Repository\PcgAccountRepository;
use App\Repository\TrackRepository;
use App\Service\Content\ContentRecord;
use App\Service\Content\Dsl\DslIssues;
use App\Service\Content\Dsl\DslParser;
use App\Service\Content\ImportReport;
use App\Service\Quiz\FormulaEvaluator;
use App\Service\Quiz\FormulaException;

/**
 * Contrôles d'intégrité d'un lot de contenu, avant toute écriture :
 * - références DSL ({{terme:…}} connus ; {{pcg:…}} / {{taux:…}} des contenus comptables vérifiés dans les référentiels\n *   PCG 2025 et barèmes, avertissement si inconnus), caractères de contrôle ;\n * - parcours prérequis existant ;
 * - formules des questions de calcul réévaluées (FormulaEvaluator) et comparées à la réponse de référence ;
 * - blocs de code (code_block des sections, code_snippet des questions, syntaxe du mémo) : langage autorisé,
 *   code non vide — ces blocs ne sont jamais exécutés ni analysés par le DSL ;
 * - fiches off_app_tp : champs obligatoires, outils requis, nom de dataset sûr ;
 * - liaisons parcours → modules et planches → parcours / modules existants.
 */
final class ContentValidator
{
    /**
     * Langages des blocs de cours (code_block), de la syntaxe du mémo et des solutions de TP : requêtes et scripts
     * (SQL, Python, DAX, VBA, Bash), spécifications (Gherkin), formules Excel / Power Query (M) et fichiers de
     * configuration des parcours Data Engineer (YAML, JSON, TOML, Terraform HCL, Dockerfile). Simple affichage.
     */
    public const array CODE_BLOCK_LANGUAGES = [
        'sql', 'python', 'dax', 'vba', 'gherkin', 'bash',
        'excel', 'powerquery', 'yaml', 'json', 'toml', 'hcl', 'dockerfile',
    ];

    /** Langages des extraits de code à auditer dans les quiz (code_snippet) : mêmes langages, toujours affichés seulement. */
    public const array CODE_SNIPPET_LANGUAGES = self::CODE_BLOCK_LANGUAGES;

    /** Outils locaux reconnus pour un TP hors application (avertissement seulement si inconnu). */
    public const array KNOWN_TOOLS = [
        'DBeaver', 'VS Code', 'Jupyter', 'Excel', 'Power BI', 'Draw.io', 'Python', 'Git', 'Docker',
        // outils de rédaction et de pilotage des TP Business Analyst / Chef de projet
        'Markdown', 'Notion', 'Word', 'Google Docs', 'Confluence', 'Miro', 'PowerPoint', 'Jira', 'Trello', 'ProjectLibre', 'MS Project',
        // outillage Data Engineer installé sur le poste de l'apprenant
        'dbt', 'PostgreSQL', 'DuckDB', 'Terraform', 'Airflow', 'Kafka', 'MinIO',
    ];

    /**
     * Nom de fichier du dataset servi par le LMS sous /datasets/ (pas de chemin) : données, documents, ou fichiers
     * de départ (scripts, configurations) que l'apprenant ouvre dans ses propres outils — jamais exécutés ici.
     */
    public const string DATASET_PATTERN = '/^[a-z0-9][a-z0-9._-]{0,120}\.(csv|xlsx|xlsm|json|parquet|sql|zip|pbix|drawio|ipynb|txt|md|pdf|docx|pptx|py|sh|yaml|yml|toml|tf)$/i';

    /** Clés dont la valeur n'est pas du texte DSL affiché (code, formules, texte de recherche, solutions). */
    private const array SKIPPED_KEYS = ['formula', 'search_text', 'solution', 'code', 'code_block', 'code_snippet', 'solution_code', 'syntax'];

    public function __construct(
        private readonly DslParser $dslParser,
        private readonly FormulaEvaluator $formulaEvaluator,
        private readonly GlossaryTermRepository $glossaryTermRepository,
        private readonly LearningModuleRepository $moduleRepository,
        private readonly TrackRepository $trackRepository,
        private readonly PcgAccountRepository $pcgAccountRepository,
        private readonly BaremeSetRepository $baremeSetRepository,
        private readonly BaremeRateRepository $baremeRateRepository,
    ) {
    }

    /** @param array<class-string, list<ContentRecord>> $records */
    public function validate(array $records, ImportReport $report): void
    {
        $index = $this->buildIndex($records);

        $this->validateTrackLinks($records, $index, $report);
        $this->validatePrerequisites($records, $index, $report);
        $this->validateMementoLinks($records, $index, $report);

        foreach ($records as $list) {
            foreach ($list as $record) {
                $this->scanTexts($record->fields, $record, $index, $report);
                match ($record->class) {
                    Question::class => $this->validateQuestion($record, $index, $report),
                    Course::class => $this->validateCourse($record, $report),
                    default => null,
                };
            }
        }
    }

    /**
     * @param array<class-string, list<ContentRecord>> $records
     *
     * @return array{terms: array<string, true>, courses: array<string, true>, modules: array<string, true>, tracks: array<string, true>, pcg: array<string, true>, rates: array<string, float>}
     */
    private function buildIndex(array $records): array
    {
        $terms = [];
        foreach ($records[GlossaryTerm::class] ?? [] as $record) {
            $terms[$record->slug] = true;
        }
        foreach ($this->glossaryTermRepository->findBy(['isActive' => true]) as $term) {
            $terms[$term->getSlug()] ??= true;
        }

        $modules = [];
        foreach ($records[LearningModule::class] ?? [] as $record) {
            $modules[$record->slug] = true;
        }
        foreach ($this->moduleRepository->findBy(['isActive' => true]) as $module) {
            $modules[$module->getSlug()] ??= true;
        }

        $tracks = [];
        foreach ($records[Track::class] ?? [] as $record) {
            $tracks[$record->slug] = true;
        }
        foreach ($this->trackRepository->findBy(['isActive' => true]) as $track) {
            $tracks[$track->getSlug()] ??= true;
        }

        $courses = [];
        foreach ($records[Course::class] ?? [] as $record) {
            $courses[$record->slug] = true;
        }

        // Référentiels comptables : comptes du PCG et valeurs des barèmes (lot importé, sinon base)
        $pcg = [];
        foreach ($records[PcgAccount::class] ?? [] as $record) {
            $pcg[$record->slug] = true;
        }
        if ([] === $pcg) {
            foreach ($this->pcgAccountRepository->findBy(['isActive' => true]) as $account) {
                $pcg[$account->getCode()] = true;
            }
        }

        $rates = [];
        $aliases = [];
        foreach ($records[BaremeRate::class] ?? [] as $record) {
            $key = (string) ($record->fields['key'] ?? '');
            if (isset($record->fields['alias_of'])) {
                $aliases[$key] = (string) $record->fields['alias_of'];
            } else {
                $rates[$key] = (float) ($record->fields['value'] ?? 0);
            }
        }
        foreach ($aliases as $alias => $target) {
            if (isset($rates[$target])) {
                $rates[$alias] = $rates[$target];
            }
        }
        if ([] === $rates && null !== ($set = $this->baremeSetRepository->findCurrent())) {
            $rates = $this->baremeRateRepository->findValuesBySet($set);
        }

        return ['terms' => $terms, 'courses' => $courses, 'modules' => $modules, 'tracks' => $tracks, 'pcg' => $pcg, 'rates' => $rates];
    }

    /**
     * @param array<class-string, list<ContentRecord>> $records
     * @param array{terms: array<string, true>, courses: array<string, true>, modules: array<string, true>, tracks: array<string, true>, pcg: array<string, true>, rates: array<string, float>} $index
     */
    private function validateTrackLinks(array $records, array $index, ImportReport $report): void
    {
        $byTrack = [];
        foreach ($records[TrackModule::class] ?? [] as $record) {
            [, $moduleSlug] = $record->relations['module'];
            if (!isset($index['modules'][$moduleSlug])) {
                $report->error('TRACK_MODULE_UNKNOWN', \sprintf('Module « %s » introuvable (aucun fichier mod-*.json ne le déclare).', $moduleSlug), $record->sourceFile, $record->slug);
            }
            $trackSlug = (string) $record->relations['track'][1];
            if (!isset($index['tracks'][$trackSlug])) {
                $report->error('TRACK_UNKNOWN', \sprintf('Parcours « %s » introuvable (absent de tracks.json).', $trackSlug), $record->sourceFile, $record->slug);
            }
            $byTrack[(string) $record->relations['track'][1]][] = $record;
        }
        foreach ($records[Track::class] ?? [] as $record) {
            if ([] === ($byTrack[$record->slug] ?? [])) {
                $report->warning('TRACK_WITHOUT_MODULE', 'Parcours sans aucun module.', $record->sourceFile, $record->slug);
            }
        }
    }

    /**
     * Parcours prérequis (DCG après le BTS CG, DSCG après le DCG) : doit exister, sans boucle sur lui-même.
     *
     * @param array<class-string, list<ContentRecord>> $records
     * @param array{tracks: array<string, true>} $index
     */
    private function validatePrerequisites(array $records, array $index, ImportReport $report): void
    {
        foreach ($records[Track::class] ?? [] as $record) {
            $prerequisite = $record->fields['prerequisite'] ?? null;
            if (null === $prerequisite) {
                continue;
            }
            if ($prerequisite === $record->slug || !isset($index['tracks'][$prerequisite])) {
                $report->error('TRACK_PREREQUISITE_UNKNOWN', \sprintf('Parcours prérequis « %s » introuvable.', $prerequisite), $record->sourceFile, $record->slug);
            }
        }
    }

    /**
     * @param array<class-string, list<ContentRecord>> $records
     * @param array{terms: array<string, true>, courses: array<string, true>, modules: array<string, true>, tracks: array<string, true>, pcg: array<string, true>, rates: array<string, float>} $index
     */
    private function validateMementoLinks(array $records, array $index, ImportReport $report): void
    {
        foreach ($records[MementoBoard::class] ?? [] as $record) {
            foreach ((array) ($record->fields['linked_tracks'] ?? []) as $track) {
                if (!isset($index['tracks'][$track])) {
                    $report->error('MEMENTO_TRACK_UNKNOWN', \sprintf('Parcours lié inconnu « %s ».', $track), $record->sourceFile, $record->slug);
                }
            }
            foreach ((array) ($record->fields['linked_modules'] ?? []) as $module) {
                if (!isset($index['modules'][$module])) {
                    $report->error('MEMENTO_MODULE_UNKNOWN', \sprintf('Module lié inconnu « %s ».', $module), $record->sourceFile, $record->slug);
                }
            }
            foreach ((array) ($record->fields['blocks'] ?? []) as $i => $block) {
                if ('code' === ($block['type'] ?? null)) {
                    $this->checkCode((array) $block, self::CODE_BLOCK_LANGUAGES, \sprintf('blocks[%d]', $i), $record, $report);
                }
            }
        }
    }

    /**
     * @param array<mixed> $value
     * @param array{terms: array<string, true>, courses: array<string, true>, modules: array<string, true>, tracks: array<string, true>, pcg: array<string, true>, rates: array<string, float>} $index
     */
    private function scanTexts(array $value, ContentRecord $record, array $index, ImportReport $report): void
    {
        foreach ($value as $key => $item) {
            if (\is_string($key) && \in_array($key, self::SKIPPED_KEYS, true)) {
                continue;
            }
            if (\is_array($item)) {
                if ('linked_chapters' === $key) {
                    foreach ($item as $linked) {
                        if (\is_string($linked) && [] !== $index['courses'] && !isset($index['courses'][$linked])) {
                            $report->error('LINKED_CHAPTER_UNKNOWN', \sprintf('Chapitre lié inconnu « %s ».', $linked), $record->sourceFile, $record->slug);
                        }
                    }
                }
                $this->scanTexts($item, $record, $index, $report);
                continue;
            }
            if (!\is_string($item) || '' === $item) {
                continue;
            }
            if (1 === preg_match('/[\x00-\x09\x0B-\x1F]/', $item, $m)) {
                $report->error('CONTENT_CONTROL_CHAR', \sprintf('Caractère de contrôle U+%04X (LaTeX mal échappé ? ex. « \\frac » écrit avec un seul antislash).', \ord($m[0])), $record->sourceFile, $record->slug);
            }
            $issues = new DslIssues();
            foreach ($this->dslParser->extractReferences($item, $issues) as $ref) {
                $this->checkReference($ref['type'], $ref['value'], $record, $index, $report);
            }
            foreach ($issues->all() as $issue) {
                $issue['warning']
                    ? $report->warning($issue['code'], $issue['message'], $record->sourceFile, $record->slug)
                    : $report->error($issue['code'], $issue['message'], $record->sourceFile, $record->slug);
            }
        }
    }

    /**
     * @param array{terms: array<string, true>, courses: array<string, true>, modules: array<string, true>, tracks: array<string, true>, pcg: array<string, true>, rates: array<string, float>} $index
     */
    private function checkReference(string $type, string $value, ContentRecord $record, array $index, ImportReport $report): void
    {
        // Balises comptables : avertissement seulement (le texte reste lisible, le lien vers le référentiel manque)
        if ('pcg' === $type) {
            if ([] !== $index['pcg'] && !isset($index['pcg'][$value])) {
                $report->warning('DSL_PCG_UNKNOWN', \sprintf('{{pcg:%s}} : compte absent du PCG 2025.', $value), $record->sourceFile, $record->slug);
            }

            return;
        }
        if ('taux' === $type) {
            if ([] !== $index['rates'] && !isset($index['rates'][$value])) {
                $report->warning('DSL_TAUX_UNKNOWN', \sprintf('{{taux:%s}} : clé absente des barèmes fiscaux et sociaux.', $value), $record->sourceFile, $record->slug);
            }

            return;
        }
        if ('terme' === $type && !isset($index['terms'][$value])) {
            $report->error('DSL_UNKNOWN_REF', \sprintf('{{terme:%s}} : terme absent du glossaire.', $value), $record->sourceFile, $record->slug);
        }
    }

    private function validateCourse(ContentRecord $record, ImportReport $report): void
    {
        foreach ((array) ($record->fields['sections'] ?? []) as $i => $section) {
            if (isset($section['code_block'])) {
                $this->checkCode((array) $section['code_block'], self::CODE_BLOCK_LANGUAGES, \sprintf('sections[%d].code_block', $i), $record, $report);
            }
        }
        foreach ((array) ($record->fields['memo']['syntax'] ?? []) as $i => $block) {
            $this->checkCode((array) $block, self::CODE_BLOCK_LANGUAGES, \sprintf('memo.syntax[%d]', $i), $record, $report);
        }

        $tp = $record->fields['practice']['off_app_tp'] ?? null;
        if (\is_array($tp)) {
            $this->validateOffAppTp($tp, $record, $report);
        }
    }

    /** @param array<string, mixed> $tp */
    private function validateOffAppTp(array $tp, ContentRecord $record, ImportReport $report): void
    {
        foreach (['slug', 'title', 'business_brief'] as $field) {
            if ('' === trim((string) ($tp[$field] ?? ''))) {
                $report->error('OFF_APP_TP_FIELD_MISSING', \sprintf('off_app_tp.%s est obligatoire.', $field), $record->sourceFile, $record->slug);
            }
        }
        if ('' !== (string) ($tp['slug'] ?? '') && 1 !== preg_match('/^[a-z0-9]+(?:-[a-z0-9]+)*$/', (string) $tp['slug'])) {
            $report->error('OFF_APP_TP_SLUG_INVALID', \sprintf('off_app_tp.slug « %s » invalide (kebab-case attendu).', $tp['slug']), $record->sourceFile, $record->slug);
        }
        $tools = (array) ($tp['tools_required'] ?? []);
        if ([] === $tools) {
            $report->error('OFF_APP_TP_NO_TOOL', 'off_app_tp.tools_required : au moins un outil local (DBeaver, VS Code/Jupyter, Excel, Power BI, Draw.io…).', $record->sourceFile, $record->slug);
        }
        foreach ($tools as $tool) {
            if (!array_any(self::KNOWN_TOOLS, static fn (string $known): bool => str_contains(mb_strtolower((string) $tool), mb_strtolower($known)))) {
                $report->warning('OFF_APP_TP_TOOL_UNKNOWN', \sprintf('Outil « %s » non répertorié (connus : %s).', $tool, implode(', ', self::KNOWN_TOOLS)), $record->sourceFile, $record->slug);
            }
        }
        $dataset = $tp['dataset_filename'] ?? null;
        if (null !== $dataset && 1 !== preg_match(self::DATASET_PATTERN, (string) $dataset)) {
            $report->error('OFF_APP_TP_DATASET_INVALID', \sprintf('off_app_tp.dataset_filename « %s » : nom de fichier simple attendu (sans chemin), extension csv, xlsx, json, parquet, sql, zip, pbix ou drawio.', $dataset), $record->sourceFile, $record->slug);
        }
        foreach (['deliverables' => 'livrable', 'audit_checklist' => 'point de contrôle'] as $field => $label) {
            if ([] === (array) ($tp[$field] ?? [])) {
                $report->error('OFF_APP_TP_FIELD_MISSING', \sprintf('off_app_tp.%s : au moins un %s.', $field, $label), $record->sourceFile, $record->slug);
            }
        }
        $solution = (array) ($tp['solution_code'] ?? []);
        if ('' === trim((string) ($solution['code'] ?? ''))) {
            $report->warning('OFF_APP_TP_NO_SOLUTION', 'off_app_tp.solution_code vide : aucun corrigé technique à consulter.', $record->sourceFile, $record->slug);
        } elseif ('' !== (string) ($solution['language'] ?? '') && !\in_array($solution['language'], self::CODE_BLOCK_LANGUAGES, true)) {
            $report->error('CODE_LANGUAGE_UNSUPPORTED', \sprintf('off_app_tp.solution_code : langage « %s » non pris en charge (%s).', $solution['language'], implode(', ', self::CODE_BLOCK_LANGUAGES)), $record->sourceFile, $record->slug);
        }
        if ('' === trim((string) ($tp['storytelling_restitution'] ?? ''))) {
            $report->warning('OFF_APP_TP_NO_STORYTELLING', 'off_app_tp.storytelling_restitution vide : aucune restitution métier modèle.', $record->sourceFile, $record->slug);
        }
    }

    /** @param array{rates: array<string, float>} $index */
    private function validateQuestion(ContentRecord $record, array $index, ImportReport $report): void
    {
        $payload = (array) ($record->fields['payload'] ?? []);
        if (isset($payload['code_snippet'])) {
            $this->checkCode((array) $payload['code_snippet'], self::CODE_SNIPPET_LANGUAGES, 'code_snippet', $record, $report);
        }

        if (QuestionTypeEnum::Calcul !== QuestionTypeEnum::tryFrom((string) ($record->fields['type'] ?? ''))) {
            return;
        }
        $solution = (array) ($record->fields['solution'] ?? []);
        $variables = array_map('floatval', (array) ($solution['variables'] ?? []));
        // Variables tirées des barèmes (bareme_refs : variable => clé) : valeur du barème importé
        foreach ((array) ($solution['bareme_refs'] ?? []) as $name => $key) {
            if (!isset($index['rates'][$key])) {
                $report->error('BAREME_KEY_UNKNOWN', \sprintf('Clé de barème « %s » introuvable (référentiel des barèmes importé ?).', $key), $record->sourceFile, $record->slug);

                return;
            }
            $variables[(string) $name] = $index['rates'][$key];
        }
        try {
            $value = $this->formulaEvaluator->evaluate((string) ($solution['formula'] ?? ''), $variables);
        } catch (FormulaException $e) {
            $report->error('FORMULA_INVALID', $e->getMessage(), $record->sourceFile, $record->slug);

            return;
        }
        $reference = $solution['reference_answer'] ?? null;
        $tolerance = max((float) ($solution['tolerance'] ?? 0), 1e-9);
        if (is_numeric($reference) && abs($value - (float) $reference) > $tolerance) {
            $report->error('FORMULA_ANSWER_MISMATCH', \sprintf('Réponse attendue %s ± %s, la formule donne %s.', $reference, $solution['tolerance'] ?? 0, round($value, 4)), $record->sourceFile, $record->slug);
        }
    }

    /**
     * @param array<string, mixed> $block
     * @param list<string>         $languages
     */
    private function checkCode(array $block, array $languages, string $path, ContentRecord $record, ImportReport $report): void
    {
        $language = (string) ($block['language'] ?? '');
        if (!\in_array($language, $languages, true)) {
            $report->error('CODE_LANGUAGE_UNSUPPORTED', \sprintf('%s : langage « %s » non pris en charge (%s).', $path, $language, implode(', ', $languages)), $record->sourceFile, $record->slug);
        }
        if ('' === trim((string) ($block['code'] ?? ''))) {
            $report->error('CODE_EMPTY', \sprintf('%s : code vide.', $path), $record->sourceFile, $record->slug);
        }
    }
}
