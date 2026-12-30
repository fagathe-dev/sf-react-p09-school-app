<?php

declare(strict_types=1);

namespace App\Tests\Unit;

use App\Service\Content\Dsl\DslIssues;
use App\Service\Content\Dsl\DslParser;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/** Cas partagés avec le parseur du LMS (frontend/src/dsl) : les deux parseurs doivent rester identiques. */
final class DslParserTest extends TestCase
{
    /** @return iterable<string, array{string, list<array<string, mixed>>}> */
    public static function fixtures(): iterable
    {
        $cases = json_decode((string) file_get_contents(__DIR__ . '/../Fixtures/dsl-fixtures.json'), true, 512, \JSON_THROW_ON_ERROR);
        foreach ($cases as $case) {
            yield $case['name'] => [$case['input'], $case['expected']];
        }
    }

    /** @param list<array<string, mixed>> $expected */
    #[DataProvider('fixtures')]
    public function testParsesLikeTheFrontend(string $input, array $expected): void
    {
        self::assertEquals($expected, (new DslParser())->parse($input));
    }

    public function testExtractsReferencesIncludingNestedOnes(): void
    {
        $refs = (new DslParser())->extractReferences('{{secret:{{taux:social.smic_horaire_brut}} €}} et {{pcg:6582}} et {{terme:pfu}}');
        self::assertSame([
            ['type' => 'taux', 'value' => 'social.smic_horaire_brut'],
            ['type' => 'pcg', 'value' => '6582'],
            ['type' => 'terme', 'value' => 'pfu'],
        ], $refs);
    }

    public function testReportsUnclosedAndEmptyTags(): void
    {
        $issues = new DslIssues();
        (new DslParser())->parse('{{hl:ouvert et {{pcg:}}', $issues);
        $codes = array_column($issues->all(), 'code');
        self::assertContains('DSL_UNCLOSED', $codes);
        self::assertContains('DSL_EMPTY_ARG', $codes);
    }
}
