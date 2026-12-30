<?php

declare(strict_types=1);

namespace App\Service\Quiz\Validator;

use App\Entity\Question;
use App\Enum\QuestionTypeEnum;
use App\Service\Quiz\AmountParser;
use App\Service\Quiz\FormulaEvaluator;
use App\Service\Quiz\FormulaException;

/**
 * Bordereau de saisie (diplômes comptables). Tous les montants sont comparés en centimes entiers.
 *
 * - partie double contrôlée d'abord, écriture par écriture (écart exact et message pédagogique) ;
 * - lignes vides ignorées ; libellé jamais bloquant (seuls compte, sens et montant font foi) ;
 * - ordre de saisie indifférent : appariement par passes successives (exact, puis montant faux, puis mauvais sens,
 *   puis mauvais compte), le reste étant des lignes en trop ;
 * - sous-comptes acceptés via accepted_codes ; montant recalculé depuis le barème figé de la tentative quand la ligne
 *   porte bareme_ref + formula ;
 * - journal et date contrôlés quand la question les exige ;
 * - anciens comptes supprimés par l'ANC 2022-06 signalés avec leur remplacement, comptes absents du PCG signalés ;
 * - statut par ligne saisie, lignes manquantes, score partiel ; 100 % seulement si tout est juste et équilibré.
 *
 * Réponse attendue : { journal?, date?, entries: [{ lines: [{ account, side: debit|credit, amount }] }] } ou
 * { lines: [...] } ; l'ancien format { account, debit, credit } par ligne est aussi lu. Le feedback et les statuts ne
 * révèlent jamais un compte ou un montant attendu ; le corrigé n'est servi qu'avec la politique d'affichage.
 */
final class BordereauValidator extends AbstractQuestionValidator
{
    public const string CORRECT = 'correct';
    public const string WRONG_AMOUNT = 'wrong_amount';
    public const string WRONG_SIDE = 'wrong_side';
    public const string WRONG_ACCOUNT = 'wrong_account';
    public const string EXTRA_LINE = 'extra_line';

    private const array STATUS_MESSAGES = [
        self::WRONG_SIDE => '%d compte(s) correct(s) mais inscrit(s) du mauvais côté (débit / crédit).',
        self::WRONG_AMOUNT => '%d ligne(s) avec un montant erroné.',
        self::WRONG_ACCOUNT => '%d ligne(s) avec le bon montant mais un compte inadapté.',
        self::EXTRA_LINE => '%d ligne(s) en trop.',
    ];

    public function __construct(
        private readonly AmountParser $amountParser,
        private readonly FormulaEvaluator $formulaEvaluator,
    ) {
    }

    public function supports(QuestionTypeEnum $type): bool
    {
        return QuestionTypeEnum::Bordereau === $type;
    }

    public function validate(Question $question, array $userSubmission, GradingContext $context): ValidationResultDto
    {
        $solution = $question->getSolution();
        $expected = $this->expectedLines($solution, $context);
        if ([] === $expected) {
            return ValidationResultDto::wrong([['code' => 'NOT_GRADABLE', 'message' => 'Question non corrigeable (contenu incomplet).']]);
        }

        $submittedEntries = $this->submittedEntries($userSubmission);
        $submitted = array_merge(...array_values($submittedEntries ?: [[]]));
        if ([] === $submitted) {
            return new ValidationResultDto(false, 0.0, [['code' => 'EMPTY', 'message' => 'Aucune ligne saisie.']], [
                'is_balanced' => true,
                'entries' => [],
                'lines' => [],
                'missing_lines' => \count($expected),
                'deprecated_accounts' => [],
            ]);
        }

        $feedback = [];

        // 1. Partie double, écriture par écriture
        $entriesDetails = [];
        foreach (array_values($submittedEntries) as $index => $lines) {
            $gap = array_sum(array_map(static fn (array $l): int => 'debit' === $l['side'] ? $l['cents'] : -$l['cents'], $lines));
            $entriesDetails[] = ['entry' => $lines[0]['entry'], 'is_balanced' => 0 === $gap, 'gap' => abs($gap) / 100];
            if (0 !== $gap) {
                $feedback[] = ['code' => 'UNBALANCED', 'message' => \sprintf(
                    '%s déséquilibrée : écart de %s € entre le total débit et le total crédit. En partie double, chaque écriture doit être équilibrée (Σ Débit = Σ Crédit).',
                    \count($submittedEntries) > 1 ? 'Écriture ' . ($index + 1) : 'Écriture',
                    self::fmt(abs($gap)),
                )];
            }
        }
        $isBalanced = array_all($entriesDetails, static fn (array $e): bool => $e['is_balanced']);

        // 2. Journal et date, quand la question les exige
        if (null !== ($solution['journal'] ?? null) && strtoupper(trim((string) ($userSubmission['journal'] ?? ''))) !== strtoupper((string) $solution['journal'])) {
            $feedback[] = ['code' => 'WRONG_JOURNAL', 'message' => 'Le code journal ne correspond pas à la nature de la pièce.'];
        }
        if (($solution['check_date'] ?? false) && trim((string) ($userSubmission['date'] ?? '')) !== (string) ($solution['date'] ?? '')) {
            $feedback[] = ['code' => 'WRONG_DATE', 'message' => 'La date de l\'écriture ne correspond pas à la date de la pièce.'];
        }

        // 3. Comptes manquants, supprimés ou inexistants
        $deprecated = [];
        foreach (array_unique(array_column($submitted, 'account')) as $account) {
            $account = (string) $account;
            if ('' === $account) {
                $feedback[] = ['code' => 'MISSING_ACCOUNT', 'message' => 'Une ligne porte un montant sans numéro de compte.'];
            } elseif (isset($context->deprecatedCodes[$account])) {
                $deprecated[] = ['code' => $account, 'replacements' => $context->deprecatedCodes[$account]];
                $feedback[] = ['code' => 'DEPRECATED_ACCOUNT', 'message' => \sprintf('Le compte %s a été supprimé par le règlement ANC n° 2022-06 ; utilisez désormais le %s.', $account, implode(' ou le ', $context->deprecatedCodes[$account]))];
            } elseif ([] !== $context->pcgLabels && !isset($context->pcgLabels[$account])) {
                $feedback[] = ['code' => 'UNKNOWN_ACCOUNT', 'message' => \sprintf('Le compte %s n\'existe pas dans le PCG 2025.', $account)];
            }
        }

        // 4. Rapprochement indépendant de l'ordre de saisie
        ['statuses' => $statuses, 'missing' => $missing] = self::match($submitted, $expected);
        $counts = array_count_values($statuses);
        foreach (self::STATUS_MESSAGES as $status => $message) {
            if (($counts[$status] ?? 0) > 0) {
                $feedback[] = ['code' => strtoupper($status), 'message' => \sprintf($message, $counts[$status])];
            }
        }
        if ($missing > 0) {
            $feedback[] = ['code' => 'MISSING_LINE', 'message' => \sprintf('%d ligne(s) attendue(s) absente(s).', $missing)];
        }

        $isCorrect = [] === $feedback;
        $ratio = $isCorrect ? 1.0 : min(0.99, ($counts[self::CORRECT] ?? 0) / max(1, \count($expected), \count($submitted)));

        return new ValidationResultDto($isCorrect, $ratio, $feedback, [
            'is_balanced' => $isBalanced,
            'entries' => $entriesDetails,
            'lines' => array_map(static fn (array $line, string $status): array => ['entry' => $line['entry'], 'line' => $line['line'], 'status' => $status], $submitted, $statuses),
            'missing_lines' => $missing,
            'deprecated_accounts' => $deprecated,
        ]);
    }

    public function expectedSolution(Question $question, GradingContext $context): array
    {
        $solution = $question->getSolution();
        $entries = [];
        foreach ((array) ($solution['entries'] ?? []) as $entry) {
            $lines = [];
            foreach ((array) (((array) $entry)['lines'] ?? []) as $line) {
                $line = (array) $line;
                $accounts = array_values(array_map('strval', (array) ($line['accounts'] ?? [])));
                $account = (string) ($line['code'] ?? '') ?: ($accounts[0] ?? '');
                $amount = round($this->amountOf($line, $context) / 100, 2);
                $side = 'credit' === ($line['side'] ?? 'debit') ? 'credit' : 'debit';
                $lines[] = [
                    'account' => $account,
                    'alternatives' => array_values(array_diff($accounts, [$account])),
                    'label' => (string) ($line['label'] ?? '') ?: ($context->pcgLabels[$account] ?? ''),
                    'side' => $side,
                    'amount' => $amount,
                ];
            }
            $entries[] = ['label' => (string) (((array) $entry)['label'] ?? ''), 'lines' => $lines];
        }

        return [
            'journal' => (string) ($solution['journal'] ?? ''),
            'date' => (string) ($solution['date'] ?? ''),
            'entries' => $entries,
            'rayonX' => (array) ($question->getFeedback()['rayon_x'] ?? []),
        ];
    }

    /**
     * Appariement par passes : chaque ligne saisie reçoit un statut, chaque ligne attendue sert au plus une fois.
     *
     * @param list<array{account: string, side: string, cents: int}>        $submitted
     * @param list<array{accounts: list<string>, side: string, cents: int}> $expected
     *
     * @return array{statuses: list<string>, missing: int, pairs: array<int, int>}
     */
    public static function match(array $submitted, array $expected): array
    {
        $passes = [
            self::CORRECT => static fn (array $s, array $e): bool => \in_array($s['account'], $e['accounts'], true) && $s['side'] === $e['side'] && $s['cents'] === $e['cents'],
            self::WRONG_AMOUNT => static fn (array $s, array $e): bool => \in_array($s['account'], $e['accounts'], true) && $s['side'] === $e['side'],
            self::WRONG_SIDE => static fn (array $s, array $e): bool => \in_array($s['account'], $e['accounts'], true),
            self::WRONG_ACCOUNT => static fn (array $s, array $e): bool => $s['side'] === $e['side'] && $s['cents'] === $e['cents'],
        ];

        $submitted = array_values($submitted);
        $statuses = array_fill(0, \count($submitted), self::EXTRA_LINE);
        $pairs = [];
        $used = [];
        foreach ($passes as $status => $predicate) {
            foreach ($submitted as $i => $line) {
                if (isset($pairs[$i])) {
                    continue;
                }
                foreach ($expected as $j => $target) {
                    if (!isset($used[$j]) && $predicate($line, $target)) {
                        $statuses[$i] = $status;
                        $pairs[$i] = $j;
                        $used[$j] = true;
                        break;
                    }
                }
            }
        }

        return ['statuses' => $statuses, 'missing' => \count($expected) - \count($used), 'pairs' => $pairs];
    }

    /**
     * Saisie normalisée : `entries[].lines[]` ou `lines[]`, chaque ligne en { account, side, amount } ou en
     * { account, debit, credit } (ancien format). Lignes vides ignorées ; les index d'origine (écriture, ligne) sont
     * conservés pour que le front colore les bonnes lignes.
     *
     * @param array<string, mixed> $submission
     *
     * @return list<list<array{account: string, side: string, cents: int, entry: int, line: int}>>
     */
    private function submittedEntries(array $submission): array
    {
        $rawEntries = \is_array($submission['entries'] ?? null)
            ? array_map(static fn (mixed $e): array => (array) (((array) $e)['lines'] ?? []), array_values($submission['entries']))
            : [(array) ($submission['lines'] ?? [])];

        $entries = [];
        foreach ($rawEntries as $entryIndex => $rawLines) {
            $lines = [];
            foreach (array_values($rawLines) as $lineIndex => $line) {
                if (!\is_array($line)) {
                    continue;
                }
                $account = preg_replace('/\D/', '', (string) (\is_scalar($line['account'] ?? null) ? $line['account'] : '')) ?? '';
                if (\array_key_exists('amount', $line) || \array_key_exists('side', $line)) {
                    $pairs = ['credit' === ($line['side'] ?? 'debit') ? 'credit' : 'debit' => $this->amountParser->parse($line['amount'] ?? null) ?? 0.0];
                } else {
                    $pairs = ['debit' => $this->amountParser->parse($line['debit'] ?? null) ?? 0.0, 'credit' => $this->amountParser->parse($line['credit'] ?? null) ?? 0.0];
                }
                foreach ($pairs as $side => $amount) {
                    $cents = (int) round(abs($amount) * 100);
                    if (0 === $cents && ('' === $account || \count($pairs) > 1)) {
                        continue;
                    }
                    $lines[] = ['account' => $account, 'side' => $side, 'cents' => $cents, 'entry' => $entryIndex, 'line' => $lineIndex];
                }
            }
            if ([] !== $lines) {
                $entries[] = $lines;
            }
        }

        return $entries;
    }

    /**
     * @param array<string, mixed> $solution
     *
     * @return list<array{accounts: list<string>, side: string, cents: int}>
     */
    private function expectedLines(array $solution, GradingContext $context): array
    {
        $lines = [];
        foreach ((array) ($solution['entries'] ?? []) as $entry) {
            foreach ((array) (((array) $entry)['lines'] ?? []) as $line) {
                $line = (array) $line;
                $lines[] = [
                    'accounts' => array_values(array_map('strval', (array) ($line['accounts'] ?? [$line['code'] ?? '']))),
                    'side' => 'credit' === ($line['side'] ?? 'debit') ? 'credit' : 'debit',
                    'cents' => $this->amountOf($line, $context),
                ];
            }
        }

        return $lines;
    }

    /**
     * Montant attendu en centimes : recalculé depuis le barème de la tentative si la ligne porte bareme_ref + formula
     * (ou une formule sans taux), sinon le montant figé du contenu.
     *
     * @param array<string, mixed> $line
     */
    private function amountOf(array $line, GradingContext $context): int
    {
        $ref = isset($line['bareme_ref']) ? (string) $line['bareme_ref'] : null;
        if (isset($line['formula']) && (null === $ref || isset($context->rates[$ref]))) {
            try {
                return (int) round($this->formulaEvaluator->evaluate((string) $line['formula'], null !== $ref ? ['rate' => $context->rates[$ref]] : []) * 100);
            } catch (FormulaException) {
                // montant figé du contenu
            }
        }

        return (int) round((float) ($line['amount'] ?? 0) * 100);
    }

    private static function fmt(int $cents): string
    {
        return number_format($cents / 100, 2, ',', ' ');
    }
}
