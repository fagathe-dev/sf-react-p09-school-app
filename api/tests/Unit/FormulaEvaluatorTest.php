<?php

declare(strict_types=1);

namespace App\Tests\Unit;

use App\Service\Quiz\AmountParser;
use App\Service\Quiz\FormulaEvaluator;
use App\Service\Quiz\FormulaException;
use PHPUnit\Framework\TestCase;

final class FormulaEvaluatorTest extends TestCase
{
    public function testEvaluatesContentFormulasWithBaremeVariables(): void
    {
        $evaluator = new FormulaEvaluator();
        self::assertSame(19000.0, $evaluator->evaluate('15000 + 8400 + 12600 - (9000 + 4500 + 3500)', []));
        self::assertSame(1000.0, $evaluator->evaluate('round((base_ttc / (1 + rate / 100)) * (rate / 100), 2)', ['base_ttc' => 6000, 'rate' => 20]));
        self::assertSame(10750.0, $evaluator->evaluate(
            'round(min(benefice, plafond) * taux_reduit / 100 + max(0, benefice - plafond) * taux_normal / 100, 2)',
            ['benefice' => 60000, 'plafond' => 42500, 'taux_reduit' => 15, 'taux_normal' => 25],
        ));
        // Valeur actuelle de 4 annuités : 10 000 × (1 − 1,05⁻⁴) / 0,05
        self::assertSame(35460.0, $evaluator->evaluate('round(10000 * (1 - (1.05 ** -4)) / 0.05, 0)', []));
        self::assertSame(0.6, $evaluator->evaluate('ceil(0.80 * 0.74 * 1 * 100) / 100', []));
    }

    public function testRefusesAnythingOutsideTheWhitelist(): void
    {
        $this->expectException(FormulaException::class);
        (new FormulaEvaluator())->evaluate('system("ls")', []);
    }

    public function testUnknownVariableFails(): void
    {
        $this->expectException(FormulaException::class);
        (new FormulaEvaluator())->evaluate('base * rate', ['base' => 1]);
    }

    public function testParsesFrenchAmounts(): void
    {
        $parser = new AmountParser();
        self::assertSame(1234.56, $parser->parse('1 234,56'));
        self::assertSame(-2600.0, $parser->parse('−2 600 €'));
        self::assertSame(1234.5, $parser->parse('1.234,5'));
        self::assertSame(15.0, $parser->parse('15 %'));
        self::assertNull($parser->parse('abc'));
        self::assertNull($parser->parse(''));
    }
}
