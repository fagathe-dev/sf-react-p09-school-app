<?php

declare(strict_types=1);

namespace App\Tests\Unit;

use App\Entity\Question;
use App\Enum\QuestionTypeEnum;
use App\Service\Content\ImportReport;
use App\Service\Content\Normalizer\Question\BordereauQuestionNormalizer;
use App\Service\Quiz\AmountParser;
use App\Service\Quiz\FormulaEvaluator;
use App\Service\Quiz\Validator\AbstractQuestionValidator;
use App\Service\Quiz\Validator\BordereauValidator;
use App\Service\Quiz\Validator\GradingContext;
use PHPUnit\Framework\TestCase;

final class BordereauValidatorTest extends TestCase
{
    private BordereauValidator $validator;

    protected function setUp(): void
    {
        $this->validator = new BordereauValidator(new AmountParser(), new FormulaEvaluator());
    }

    /** Question au format `bordereau` (BTS CG) : facture d'achat dont la TVA et le TTC suivent le barème. */
    private function question(): Question
    {
        return $this->build([
            'slug' => 'q-test',
            'bordereau_config' => [
                'multi_entry' => false,
                'initial_rows' => 3,
                'expected_entries' => [[
                    'entry_label' => 'Facture d\'achat du 15/03/2026',
                    'lines' => [
                        ['code' => '607', 'accepted_codes' => ['607', '6071'], 'side' => 'debit', 'amount' => 1900.00],
                        ['code' => '44566', 'side' => 'debit', 'amount' => 380.00, 'bareme_ref' => 'tva.taux_normal', 'formula' => 'round(1900 * rate / 100, 2)'],
                        ['code' => '401', 'accepted_codes' => ['401', '4011'], 'side' => 'credit', 'amount' => 2280.00, 'bareme_ref' => 'tva.taux_normal', 'formula' => 'round(1900 * (1 + rate / 100), 2)'],
                    ],
                ]],
            ],
        ]);
    }

    /** @param array<string, mixed> $content */
    private function build(array $content): Question
    {
        $parts = (new BordereauQuestionNormalizer())->normalize($content, 'test.json', new ImportReport());
        $question = new Question((string) $content['slug']);
        (new \ReflectionProperty(Question::class, 'type'))->setValue($question, QuestionTypeEnum::Bordereau);
        (new \ReflectionProperty(Question::class, 'payload'))->setValue($question, $parts['payload']);
        (new \ReflectionProperty(Question::class, 'solution'))->setValue($question, $parts['solution']);
        (new \ReflectionProperty(Question::class, 'feedback'))->setValue($question, $parts['feedback']);

        return $question;
    }

    private function context(float $vat = 20.0): GradingContext
    {
        return new GradingContext(
            rates: ['tva.taux_normal' => $vat],
            pcgLabels: ['607' => 'Achats de marchandises', '6071' => 'Achats', '44566' => 'TVA déductible', '401' => 'Fournisseurs', '4011' => 'Fournisseurs', '512' => 'Banques', '657' => 'Charges', '6671' => 'Charges financières'],
            deprecatedCodes: ['675' => ['657', '6671'], '6712' => ['6582']],
        );
    }

    /**
     * @param list<array{0: string, 1: string, 2: string|float|int}> $lines [compte, sens, montant]
     *
     * @return list<string>
     */
    private function grade(array $lines, ?GradingContext $context = null): array
    {
        $response = ['lines' => array_map(static fn (array $l): array => ['account' => $l[0], 'side' => $l[1], 'amount' => $l[2], 'label' => 'libre'], $lines)];
        $result = $this->validator->validate($this->question(), $response, $context ?? $this->context());

        return $result->isCorrect ? ['OK'] : array_column($result->feedback, 'code');
    }

    public function testACorrectEntryIsAcceptedWhateverTheLineOrder(): void
    {
        self::assertSame(['OK'], $this->grade([['401', 'credit', '2 280,00'], ['44566', 'debit', '380'], ['607', 'debit', '1900.00']]));
        self::assertSame(['OK'], $this->grade([['44566', 'debit', 380], ['401', 'credit', 2280], ['607', 'debit', 1900]]));
    }

    public function testEmptyLinesAreIgnoredAndAcceptedSubAccountsPass(): void
    {
        self::assertSame(['OK'], $this->grade([['6071', 'debit', '1900'], ['', 'debit', ''], ['44566', 'debit', '380'], ['4011', 'credit', '2280']]));
    }

    public function testAnUnbalancedEntryReportsTheExactGap(): void
    {
        $result = $this->validator->validate($this->question(), ['lines' => [
            ['account' => '607', 'side' => 'debit', 'amount' => '1900'],
            ['account' => '44566', 'side' => 'debit', 'amount' => '380'],
            ['account' => '401', 'side' => 'credit', 'amount' => '2180'],
        ]], $this->context());
        self::assertFalse($result->isCorrect);
        self::assertSame('UNBALANCED', $result->feedback[0]['code']);
        self::assertStringContainsString('100,00 €', $result->feedback[0]['message']);
        self::assertContains('WRONG_AMOUNT', array_column($result->feedback, 'code'));
    }

    public function testEachLineGetsAPreciseStatus(): void
    {
        $match = BordereauValidator::match(
            [
                ['account' => '401', 'side' => 'debit', 'cents' => 228000],   // mauvais sens
                ['account' => '607', 'side' => 'debit', 'cents' => 200000],   // mauvais montant
                ['account' => '445', 'side' => 'debit', 'cents' => 38000],    // mauvais compte
                ['account' => '512', 'side' => 'credit', 'cents' => 1000],    // en trop
            ],
            [
                ['accounts' => ['607', '6071'], 'side' => 'debit', 'cents' => 190000],
                ['accounts' => ['44566'], 'side' => 'debit', 'cents' => 38000],
                ['accounts' => ['401'], 'side' => 'credit', 'cents' => 228000],
            ],
        );
        self::assertSame([BordereauValidator::WRONG_SIDE, BordereauValidator::WRONG_AMOUNT, BordereauValidator::WRONG_ACCOUNT, BordereauValidator::EXTRA_LINE], $match['statuses']);
        self::assertSame(0, $match['missing']);
    }

    public function testDeprecatedAndUnknownAccountsGetAPedagogicalMessage(): void
    {
        $question = $this->build(['slug' => 'q-675', 'bordereau_config' => ['expected_entries' => [['lines' => [
            ['code' => '657', 'side' => 'debit', 'amount' => 100],
            ['code' => '512', 'side' => 'credit', 'amount' => 100],
        ]]]]]);
        $result = $this->validator->validate($question, ['lines' => [
            ['account' => '675', 'side' => 'debit', 'amount' => '100'],
            ['account' => '999', 'side' => 'credit', 'amount' => '100'],
        ]], $this->context());

        $codes = array_column($result->feedback, 'code');
        self::assertContains('Le compte 675 a été supprimé par le règlement ANC n° 2022-06 ; utilisez désormais le 657 ou le 6671.', array_column($result->feedback, 'message'));
        self::assertContains('UNKNOWN_ACCOUNT', $codes);
        self::assertSame([['code' => '675', 'replacements' => ['657', '6671']]], $result->details['deprecated_accounts']);
        self::assertFalse($result->isCorrect);
    }

    public function testAmountsLinkedToABaremeFollowTheAttemptRates(): void
    {
        // Taux fictif de 10 % : TVA attendue 190 €, TTC 2 090 €
        self::assertSame(['OK'], $this->grade([['607', 'debit', 1900], ['44566', 'debit', 190], ['401', 'credit', 2090]], $this->context(10.0)));
        self::assertContains('WRONG_AMOUNT', $this->grade([['607', 'debit', 1900], ['44566', 'debit', 380], ['401', 'credit', 2280]], $this->context(10.0)));
    }

    public function testDetailsGiveTheStatusOfEachSubmittedLineWithoutRevealingTheAnswer(): void
    {
        $result = $this->validator->validate($this->question(), ['entries' => [['lines' => [
            ['account' => '', 'side' => 'debit', 'amount' => ''],          // ligne vide ignorée (index 0)
            ['account' => '6071', 'side' => 'debit', 'amount' => '1900'],  // juste (sous-compte accepté)
            ['account' => '44566', 'side' => 'credit', 'amount' => '380'], // mauvais sens
            ['account' => '401', 'side' => 'credit', 'amount' => '2280'],  // juste
        ]]]], $this->context());

        self::assertFalse($result->isCorrect);
        self::assertFalse($result->details['is_balanced']);
        self::assertSame(
            [[0, 1, 'correct'], [0, 2, 'wrong_side'], [0, 3, 'correct']],
            array_map(static fn (array $l): array => [$l['entry'], $l['line'], $l['status']], $result->details['lines']),
        );
        self::assertSame(0, $result->details['missing_lines']);
        self::assertEqualsWithDelta(2 / 3, $result->scoreRatio, 1e-9);
        self::assertNull($result->expectedSolution, 'jamais de corrigé dans le résultat brut');
        $json = json_encode($result->toArray(), \JSON_THROW_ON_ERROR);
        self::assertStringNotContainsString('607', $json, 'aucun compte attendu dans le résultat');
        self::assertStringNotContainsString('2280', str_replace('"2280"', '', $json));
    }

    public function testTheLegacyFormatChecksJournalAndDate(): void
    {
        $question = $this->build([
            'slug' => 'q-legacy',
            'journal_expected' => 'AC',
            'date_piece' => '2026-03-10',
            'check_date' => true,
            'piece_justificative' => ['kind' => 'facture_achat', 'reference' => 'FA-1', 'date' => '2026-03-10', 'totals' => ['ttc' => 2400]],
            'expected_lines' => [
                ['account' => ['607', '6071'], 'label' => 'Achats de marchandises', 'debit' => 2000, 'credit' => 0],
                ['account' => '44566', 'debit' => 400, 'credit' => 0],
                ['account' => '401', 'debit' => 0, 'credit' => 2400],
            ],
        ]);
        $ok = $this->validator->validate($question, ['journal' => 'ac', 'date' => '2026-03-10', 'lines' => [
            ['account' => '401', 'debit' => '', 'credit' => '2 400,00'],
            ['account' => '44566', 'debit' => '400', 'credit' => ''],
            ['account' => '6071', 'debit' => '2000', 'credit' => ''],
        ]], $this->context());
        self::assertTrue($ok->isCorrect, json_encode($ok->feedback, \JSON_THROW_ON_ERROR));

        $ko = $this->validator->validate($question, ['journal' => 'VE', 'date' => '2026-03-11', 'lines' => [
            ['account' => '6712', 'debit' => '100', 'credit' => ''],
            ['account' => '', 'debit' => '', 'credit' => '100'],
        ]], $this->context());
        $codes = array_column($ko->feedback, 'code');
        foreach (['WRONG_JOURNAL', 'WRONG_DATE', 'DEPRECATED_ACCOUNT', 'MISSING_ACCOUNT', 'MISSING_LINE'] as $code) {
            self::assertContains($code, $codes);
        }
    }

    public function testTheServedPartAndTheCorrection(): void
    {
        $question = $this->question();
        $public = json_encode($this->validator->sanitizeForClient($question->getPayload()), \JSON_THROW_ON_ERROR);
        foreach (['607', '44566', '1900', 'formula'] as $secret) {
            self::assertStringNotContainsString($secret, $public);
        }
        self::assertSame([], array_intersect(array_keys($question->getPayload()), AbstractQuestionValidator::FORBIDDEN_KEYS));

        $expected = $this->validator->expectedSolution($question, $this->context());
        self::assertSame('Facture d\'achat du 15/03/2026', $expected['entries'][0]['label']);
        self::assertSame(['account' => '401', 'alternatives' => ['4011'], 'label' => 'Fournisseurs', 'side' => 'credit', 'amount' => 2280.0], $expected['entries'][0]['lines'][2]);
    }

    public function testAnEmptySubmissionIsWrongWithMissingLines(): void
    {
        $result = $this->validator->validate($this->question(), ['entries' => [['lines' => [['account' => '', 'side' => 'debit', 'amount' => '']]]]], $this->context());
        self::assertFalse($result->isCorrect);
        self::assertSame('EMPTY', $result->feedback[0]['code']);
        self::assertSame(3, $result->details['missing_lines']);
    }
}
