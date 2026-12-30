<?php

declare(strict_types=1);

namespace App\Service\Content\Normalizer\Question;

use App\Enum\QuestionTypeEnum;
use App\Service\Content\ImportReport;
use Symfony\Component\String\UnicodeString;

/**
 * Tableau interactif (diplômes comptables). Le client reçoit les colonnes, les lignes, les valeurs données et la
 * liste des cellules à saisir ; les valeurs attendues restent dans la solution.
 *
 * Cellule à saisir :
 * - numérique : { input: true } — comparée à la valeur attendue, à la tolérance près (en centimes) ;
 * - texte     : { input: true, kind: "choice", options: [...] } — la réponse attendue est une étiquette
 *   (« Offensif », « FTI », « + », « REX*(1-t) / Actif économique »…) à choisir parmi les étiquettes
 *   attendues du tableau, mélangées par ordre alphabétique (jamais dans l'ordre des lignes).
 *
 * Format hérité (tous les contenus actuels) : lignes { label, editable, expected | value }, deux colonnes
 * (libellé, valeur), réponse de contrôle « answer.row_N ». Format 2.1 : rows[].cells { editable, value?, expected?,
 * formula_hint?, depends_on?, formula? }, template, params, bareme_refs, tolérance.
 */
final class TableQuestionNormalizer implements QuestionNormalizerInterface
{
    /** Valeurs de signe : toujours proposées ensemble. */
    private const array SIGNS = ['+', '-'];

    public function supports(string $type): bool
    {
        return QuestionTypeEnum::Table->value === $type;
    }

    public function normalize(array $question, string $file, ImportReport $report): array
    {
        $slug = (string) ($question['slug'] ?? '');
        $config = (array) ($question['table_config'] ?? []);
        $rows = array_values(array_filter((array) ($config['rows'] ?? []), 'is_array'));

        $columns = [];
        foreach (array_values((array) ($config['columns'] ?? [])) as $index => $column) {
            $columns[] = \is_array($column)
                ? ['key' => (string) ($column['key'] ?? 'col_' . $index), 'label' => (string) ($column['label'] ?? ''), 'type' => (string) ($column['type'] ?? 'number')]
                : ['key' => 'col_' . $index, 'label' => (string) $column, 'type' => 0 === $index ? 'text' : 'number'];
        }
        $legacy = [] !== $rows && !array_any($rows, static fn (array $r): bool => \array_key_exists('cells', $r));
        if ($legacy && \count($columns) < 2) {
            $columns = [['key' => 'col_0', 'label' => 'Libellé', 'type' => 'text'], ['key' => 'col_1', 'label' => 'Valeur', 'type' => 'number']];
        }

        // Étiquettes attendues du tableau (cellules texte) : les choix proposés pour chaque cellule texte
        $texts = [];
        foreach ($rows as $row) {
            foreach ($legacy ? [$row] : (array) ($row['cells'] ?? []) as $cell) {
                $cell = (array) $cell;
                if (self::isEditable($cell, $legacy) && self::isText($cell['expected'] ?? null)) {
                    $texts[] = trim((string) $cell['expected']);
                }
            }
        }
        $options = self::options($texts);

        $publicRows = [];
        $expected = [];
        $inputs = 0;
        foreach ($rows as $index => $row) {
            if ($legacy) {
                $key = 'row_' . $index;
                $labelColumn = $columns[0]['key'];
                $valueColumn = $columns[1]['key'];
                $cells = [$labelColumn => ['value' => (string) ($row['label'] ?? '')]];
                if (self::isEditable($row, true)) {
                    [$cells[$valueColumn], $expected[$key][$valueColumn]] = self::inputCell($row, $options);
                    ++$inputs;
                } else {
                    $cells[$valueColumn] = ['value' => $row['value'] ?? $row['expected'] ?? ''];
                }
                $publicRows[] = ['key' => $key, 'label' => (string) ($row['label'] ?? ''), 'cells' => $cells];
                continue;
            }

            $key = (string) ($row['key'] ?? 'row_' . $index);
            $cells = [];
            foreach ((array) ($row['cells'] ?? []) as $col => $cell) {
                $cell = (array) $cell;
                if (!self::isEditable($cell, false)) {
                    $cells[$col] = ['value' => $cell['value'] ?? null];
                    continue;
                }
                [$cells[$col], $expected[$key][$col]] = self::inputCell($cell, $options);
                ++$inputs;
            }
            $publicRows[] = ['key' => $key, 'label' => (string) ($row['label'] ?? ''), 'cells' => $cells];
        }

        if (0 === $inputs) {
            $report->error('TABLE_NO_INPUT', 'Aucune cellule à saisir dans le tableau.', $file, $slug);
        }

        // Réponse de contrôle du format hérité (answer.row_N) : doit concorder avec la valeur attendue de la ligne
        if ($legacy && \is_array($question['answer'] ?? null)) {
            $valueColumn = $columns[1]['key'];
            foreach ((array) $question['answer'] as $rowKey => $value) {
                $cell = $expected[(string) $rowKey][$valueColumn] ?? null;
                if (null === $cell) {
                    continue;
                }
                $mismatch = isset($cell['expected_text'])
                    ? self::normalizeText((string) $value) !== self::normalizeText($cell['expected_text'])
                    : !is_numeric($value) || abs((float) $value - (float) ($cell['expected'] ?? 0)) > 0.01;
                if ($mismatch) {
                    $report->error('TABLE_LEGACY_ANSWER_MISMATCH', \sprintf('answer.%s contredit la valeur attendue de la ligne.', (string) $rowKey), $file, $slug);
                }
            }
        }

        /** @var array<string, string> $refs */
        $refs = array_map('strval', (array) ($config['bareme_refs'] ?? []));
        $template = isset($config['template']) ? (string) $config['template'] : null;

        return [
            'payload' => [
                'title' => (string) ($config['title'] ?? ''),
                'kind' => (string) ($config['kind'] ?? $template ?? 'generique'),
                'template' => $template,
                'columns' => $columns,
                'rows' => $publicRows,
            ],
            'solution' => [
                'cells' => $expected,
                'params' => array_map('floatval', array_filter((array) ($config['params'] ?? []), 'is_numeric')),
                'bareme_refs' => $refs,
                // Format 2.1 (template) : tolérance de 0,01 par défaut ; format hérité : 1 (montants arrondis à l'euro)
                'tolerance' => (float) ($config['tolerance'] ?? (null !== $template ? 0.01 : 1)),
                'template' => $template,
                'row_labels' => array_column($publicRows, 'label', 'key'),
                'min_correct_ratio' => (float) ($config['min_correct_ratio'] ?? 1),
            ],
            'feedback' => [
                'explanation' => (string) ($question['explanation_correct'] ?? ''),
            ],
            'bareme_keys' => array_values(array_unique(array_values($refs))),
        ];
    }

    /** Comparaison des réponses texte : casse, espaces et accents ignorés. */
    public static function normalizeText(string $value): string
    {
        return (new UnicodeString($value))->ascii()->lower()->replaceMatches('/\s+/', '')->toString();
    }

    /**
     * @param array<string, mixed> $cell
     * @param list<string>         $options
     *
     * @return array{0: array<string, mixed>, 1: array<string, mixed>} [cellule publique, cellule attendue]
     */
    private static function inputCell(array $cell, array $options): array
    {
        $value = $cell['expected'] ?? null;
        if (self::isText($value)) {
            return [['input' => true, 'kind' => 'choice', 'options' => $options], ['expected_text' => trim((string) $value)]];
        }

        return [['input' => true], array_filter([
            'expected' => is_numeric($value) ? (float) $value : null,
            'expected_formula' => isset($cell['expected_formula']) ? (string) $cell['expected_formula'] : null,
            'tolerance' => isset($cell['tolerance']) ? (float) $cell['tolerance'] : null,
            'formula_hint' => isset($cell['formula_hint']) ? (string) $cell['formula_hint'] : null,
            'depends_on' => isset($cell['depends_on']) ? array_values(array_map('strval', (array) $cell['depends_on'])) : null,
            'formula' => isset($cell['formula']) ? (string) $cell['formula'] : null,
        ], static fn ($v): bool => null !== $v)];
    }

    /** @param array<string, mixed> $cell */
    private static function isEditable(array $cell, bool $legacy): bool
    {
        return $legacy ? !empty($cell['editable']) : (bool) ($cell['editable'] ?? !\array_key_exists('value', $cell));
    }

    private static function isText(mixed $value): bool
    {
        return \is_string($value) && '' !== trim($value) && !is_numeric(trim($value));
    }

    /**
     * Choix d'une cellule texte : étiquettes distinctes du tableau, triées (aucun indice sur l'ordre des lignes) ;
     * un signe appelle toujours les deux signes.
     *
     * @param list<string> $texts
     *
     * @return list<string>
     */
    private static function options(array $texts): array
    {
        $unique = [];
        foreach ($texts as $text) {
            $unique[self::normalizeText($text)] ??= $text;
        }
        if (array_intersect(array_values($unique), self::SIGNS)) {
            foreach (self::SIGNS as $sign) {
                $unique[$sign] ??= $sign;
            }
        }
        $options = array_values($unique);
        usort($options, static fn (string $a, string $b): int => strcoll(mb_strtolower($a), mb_strtolower($b)));

        return $options;
    }
}
