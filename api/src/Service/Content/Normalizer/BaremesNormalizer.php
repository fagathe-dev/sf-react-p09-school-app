<?php

declare(strict_types=1);

namespace App\Service\Content\Normalizer;

use App\Entity\BaremeRate;
use App\Entity\BaremeSet;
use App\Entity\BaremeTable;
use App\Service\Content\ContentRecord;
use App\Service\Content\ImportReport;

/**
 * Barèmes fiscaux et sociaux (versions 1.1 et 1.2). Un jeu par année : slug « <slug>-<année> ».
 * Les clés millésimées (…_2026) sont acceptées avec un avertissement ; ir_brackets_<année> devient
 * la table « ir.bareme_progressif ».
 */
final class BaremesNormalizer implements ContentNormalizerInterface
{
    public function supports(array $data): bool
    {
        return isset($data['rates'], $data['effective_year']);
    }

    public function normalize(array $data, string $file, ImportReport $report): iterable
    {
        $year = (int) $data['effective_year'];
        $setSlug = \sprintf('%s-%d', (string) ($data['slug'] ?? 'ref-baremes-fiscaux-sociaux'), $year);

        yield new ContentRecord(BaremeSet::class, $setSlug, $year, [
            'effective_year' => $year,
            'schema_version' => (string) ($data['schema_version'] ?? ''),
            'last_updated' => $data['last_updated'] ?? null,
            'source_notes' => $data['source_notes'] ?? null,
        ], [], $file);

        $position = 0;
        foreach ((array) $data['rates'] as $key => $rate) {
            $key = (string) $key;
            $rate = (array) $rate;
            if (1 === preg_match('/_(19|20)\d{2}$/', $key)) {
                $report->warning('BAREME_KEY_HAS_YEAR', \sprintf('Clé millésimée « %s » : elle cassera les références au changement d\'année.', $key), $file, $key);
            }
            yield new ContentRecord(BaremeRate::class, \sprintf('%d:%s', $year, $key), ++$position, [
                'key' => $key,
                'value' => (float) ($rate['value'] ?? 0),
                'unit' => (string) ($rate['unit'] ?? ''),
                'label' => (string) ($rate['label'] ?? $key),
                'legal_ref' => (string) ($rate['legal_ref'] ?? ''),
                'notes' => $rate['notes'] ?? null,
                'decimals' => $rate['decimals'] ?? null,
            ], ['baremeSet' => [BaremeSet::class, $setSlug]], $file);
        }

        foreach ((array) ($data['aliases'] ?? []) as $alias => $target) {
            yield new ContentRecord(BaremeRate::class, \sprintf('%d:%s', $year, (string) $alias), ++$position, [
                'key' => (string) $alias,
                'alias_of' => (string) $target,
                'label' => \sprintf('Alias de %s', (string) $target),
            ], ['baremeSet' => [BaremeSet::class, $setSlug]], $file);
        }

        $tables = (array) ($data['tables'] ?? []);
        foreach ($data as $key => $value) {
            if (\is_string($key) && 1 === preg_match('/^ir_brackets_\d{4}$/', $key) && \is_array($value)) {
                $tables['ir.bareme_progressif'] ??= [
                    'label' => \sprintf('Barème progressif de l\'IR %d', $year),
                    'unit' => '%',
                    'legal_ref' => 'Art. 197 CGI',
                    'brackets' => $value,
                ];
            }
        }
        $position = 0;
        foreach ($tables as $key => $table) {
            $table = (array) $table;
            yield new ContentRecord(BaremeTable::class, \sprintf('%d:%s', $year, (string) $key), ++$position, [
                'key' => (string) $key,
                'label' => (string) ($table['label'] ?? $key),
                'unit' => (string) ($table['unit'] ?? ''),
                'legal_ref' => (string) ($table['legal_ref'] ?? ''),
                'brackets' => array_values((array) ($table['brackets'] ?? [])),
            ], ['baremeSet' => [BaremeSet::class, $setSlug]], $file);
        }
    }
}
