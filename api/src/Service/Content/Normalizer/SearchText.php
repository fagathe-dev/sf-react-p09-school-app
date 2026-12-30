<?php

declare(strict_types=1);

namespace App\Service\Content\Normalizer;

use Symfony\Component\String\UnicodeString;

/** Texte de recherche normalisé : minuscules, sans accents, balises DSL retirées. */
final class SearchText
{
    public static function of(string ...$parts): string
    {
        $text = implode(' ', array_filter($parts, static fn (string $p): bool => '' !== $p));
        $text = preg_replace('/\{\{(?:terme|hl|secret|pcg|compte|taux):([^}|]*)(?:\|([^}]*))?\}\}/u', '$1 $2', $text) ?? $text;

        return (new UnicodeString($text))->ascii()->lower()->collapseWhitespace()->toString();
    }
}
