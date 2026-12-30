<?php

declare(strict_types=1);

namespace App\Tests\Unit;

use App\Search\FulltextSearchHelper;
use PHPUnit\Framework\TestCase;

/** Découpage de la saisie et expression booléenne MATCH … AGAINST (opérateurs neutralisés). */
final class FulltextSearchHelperTest extends TestCase
{
    public function testTokensAreLowercasedAndStrippedOfOperators(): void
    {
        self::assertSame(['dupont', 'dcg'], FulltextSearchHelper::tokens('  +Dupont -"DCG"* '));
        self::assertSame(['élodie', 'mérand'], FulltextSearchHelper::tokens('Élodie (Mérand)'));
        self::assertSame(['dev', '2026', '0001'], FulltextSearchHelper::tokens('DEV-2026-0001'));
        self::assertSame([], FulltextSearchHelper::tokens(' +-*()~<>@" '));
    }

    public function testTokensAreDeduplicatedAndCapped(): void
    {
        self::assertSame(['a'], FulltextSearchHelper::tokens('a A a'));
        self::assertCount(FulltextSearchHelper::MAX_TOKENS, FulltextSearchHelper::tokens('a b c d e f g h i j k'));
    }

    public function testBooleanQueryKeepsOnlyIndexableWordsAsRequiredPrefixes(): void
    {
        self::assertSame('+dupont* +dcg*', FulltextSearchHelper::booleanQuery('Dupont DCG'));
        // Les mots de moins de 3 caractères sont cherchés par LIKE, pas par MATCH
        self::assertSame('+compte*', FulltextSearchHelper::booleanQuery('P1 compte 51'));
        self::assertSame('', FulltextSearchHelper::booleanQuery('P1 51'));
        self::assertSame('+evil*', FulltextSearchHelper::booleanQuery('evil") OR 1=1 --'));
    }
}
