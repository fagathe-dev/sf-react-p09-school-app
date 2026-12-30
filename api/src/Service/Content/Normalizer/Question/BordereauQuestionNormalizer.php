<?php

declare(strict_types=1);

namespace App\Service\Content\Normalizer\Question;

use App\Enum\QuestionTypeEnum;
use App\Service\Content\ImportReport;

/**
 * Bordereau de saisie comptable. Deux formats d'entrée, ramenés à une solution unique :
 * - `bordereau` (format 2.1 / BTS) : bordereau_config.expected_entries[].lines[] { code, accepted_codes, side, amount | bareme_ref + formula } ;
 * - `bordereau_comptable` (format historique) : journal_expected, date_piece, expected_lines[] { account, debit, credit }.
 *
 * Le client ne reçoit que le squelette (journaux, pièce, nombre de lignes initiales, options) :
 * les écritures attendues restent dans la solution.
 */
final class BordereauQuestionNormalizer implements QuestionNormalizerInterface
{
    public const array JOURNALS = ['AC', 'VE', 'BQ', 'OD'];

    public function supports(string $type): bool
    {
        return QuestionTypeEnum::Bordereau->value === $type;
    }

    public function normalize(array $question, string $file, ImportReport $report): array
    {
        $slug = (string) ($question['slug'] ?? '');
        $config = (array) ($question['bordereau_config'] ?? []);
        $entries = isset($config['expected_entries'])
            ? $this->fromEntries((array) $config['expected_entries'])
            : $this->fromLegacyLines((array) ($question['expected_lines'] ?? []));

        if ([] === $entries) {
            $report->error('BORDEREAU_NO_ENTRY', 'Aucune écriture attendue.', $file, $slug);
        }

        $legacy = (array) ($question['answer'] ?? []);
        if (isset($legacy['journal']) && $legacy['journal'] !== ($question['journal_expected'] ?? null)) {
            $report->error('BORDEREAU_LEGACY_ANSWER_MISMATCH', 'Le champ answer.journal contredit journal_expected.', $file, $slug);
        }

        $piece = $question['piece_justificative'] ?? null;
        $journal = isset($question['journal_expected']) ? (string) $question['journal_expected'] : null;
        $expectedLines = array_sum(array_map(static fn (array $e): int => \count($e['lines']), $entries));

        return [
            'payload' => [
                'journals' => self::JOURNALS,
                'journal_required' => null !== $journal,
                'piece' => null === $piece ? null : (\is_array($piece) ? $piece : ['kind' => 'autre', 'description' => (string) $piece]),
                'date_required' => (bool) ($question['check_date'] ?? false),
                'date_hint' => \is_array($piece) ? null : ($question['date_piece'] ?? null),
                'multi_entry' => (bool) ($config['multi_entry'] ?? \count($entries) > 1),
                'allow_autocomplete' => (bool) ($config['allow_autocomplete'] ?? true),
                'initial_rows' => max(2, (int) ($config['initial_rows'] ?? min(6, max(2, $expectedLines)))),
            ],
            'solution' => [
                'journal' => $journal,
                'date' => isset($question['date_piece']) ? (string) $question['date_piece'] : null,
                'check_date' => (bool) ($question['check_date'] ?? false),
                'entries' => $entries,
            ],
            'feedback' => [
                'explanation' => (string) ($question['explanation_correct'] ?? ''),
                'rayon_x' => (array) ($question['rayon_x'] ?? []),
            ],
            'bareme_keys' => array_values(array_unique(array_filter(array_map(
                static fn (array $l): ?string => $l['bareme_ref'] ?? null,
                array_merge(...array_map(static fn (array $e): array => $e['lines'], $entries ?: [['lines' => []]])),
            )))),
        ];
    }

    /**
     * @param array<mixed> $entries
     *
     * @return list<array{label: string, lines: list<array<string, mixed>>}>
     */
    private function fromEntries(array $entries): array
    {
        $result = [];
        foreach ($entries as $entry) {
            $entry = (array) $entry;
            $lines = [];
            foreach ((array) ($entry['lines'] ?? []) as $line) {
                $line = (array) $line;
                $code = (string) ($line['code'] ?? '');
                $accepted = array_values(array_unique(array_map('strval', (array) ($line['accepted_codes'] ?? [$code]))));
                if ('' !== $code && !\in_array($code, $accepted, true)) {
                    array_unshift($accepted, $code);
                }
                $lines[] = array_filter([
                    'code' => $code,
                    'accounts' => $accepted,
                    'side' => 'credit' === ($line['side'] ?? 'debit') ? 'credit' : 'debit',
                    'amount' => isset($line['amount']) ? (float) $line['amount'] : null,
                    'bareme_ref' => $line['bareme_ref'] ?? null,
                    'formula' => $line['formula'] ?? null,
                    'label' => $line['label'] ?? null,
                ], static fn ($v): bool => null !== $v);
            }
            $result[] = ['label' => (string) ($entry['entry_label'] ?? ''), 'lines' => $lines];
        }

        return $result;
    }

    /**
     * @param array<mixed> $legacyLines
     *
     * @return list<array{label: string, lines: list<array<string, mixed>>}>
     */
    private function fromLegacyLines(array $legacyLines): array
    {
        $lines = [];
        foreach ($legacyLines as $line) {
            $line = (array) $line;
            $accounts = \is_array($line['account'] ?? null) ? array_values(array_map('strval', $line['account'])) : [(string) ($line['account'] ?? '')];
            $debit = (float) ($line['debit'] ?? 0);
            $credit = (float) ($line['credit'] ?? 0);
            $lines[] = [
                'code' => $accounts[0] ?? '',
                'accounts' => $accounts,
                'side' => $credit > 0 && 0.0 === $debit ? 'credit' : 'debit',
                'amount' => $credit > 0 && 0.0 === $debit ? $credit : $debit,
                'label' => (string) ($line['label'] ?? ''),
            ];
        }

        return [] === $lines ? [] : [['label' => '', 'lines' => $lines]];
    }
}
