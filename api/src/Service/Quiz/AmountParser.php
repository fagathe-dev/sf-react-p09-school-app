<?php

declare(strict_types=1);

namespace App\Service\Quiz;

/** Convertit une saisie numérique française (« 1 234,56 », « -2 600 », « 15 % ») en nombre. */
final class AmountParser
{
    public function parse(mixed $value): ?float
    {
        if (\is_int($value) || \is_float($value)) {
            return (float) $value;
        }
        if (!\is_string($value)) {
            return null;
        }
        // espaces (y compris insécables et fines), symboles monétaires et pourcentages
        $clean = preg_replace('/[\s\x{00A0}\x{202F}€%]/u', '', $value) ?? '';
        $clean = str_replace(['−', '–'], '-', $clean);
        if ('' === $clean) {
            return null;
        }
        // « 1.234,56 » → séparateur de milliers « . », décimal « , »
        if (str_contains($clean, ',') && str_contains($clean, '.')) {
            $clean = str_replace('.', '', $clean);
        }
        $clean = str_replace(',', '.', $clean);

        return is_numeric($clean) ? (float) $clean : null;
    }
}
