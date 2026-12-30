<?php

declare(strict_types=1);

namespace App\Service\Content\Normalizer;

use App\Entity\PcgAccount;
use App\Entity\PcgClass;
use App\Entity\PcgDeprecatedAccount;
use App\Service\Content\ContentRecord;
use App\Service\Content\ImportReport;

/** Référentiel PCG 2025 : classes, comptes (slug = numéro) et comptes supprimés par l'ANC 2022-06. */
final class PcgNormalizer implements ContentNormalizerInterface
{
    public function supports(array $data): bool
    {
        return isset($data['accounts'], $data['classes']);
    }

    public function normalize(array $data, string $file, ImportReport $report): iterable
    {
        foreach ((array) $data['classes'] as $class) {
            $class = (array) $class;
            $number = (int) ($class['number'] ?? 0);
            yield new ContentRecord(PcgClass::class, 'classe-' . $number, $number, [
                'number' => $number,
                'title' => (string) ($class['title'] ?? ''),
                'statement' => (string) ($class['statement'] ?? ''),
                'default_side' => (string) ($class['default_side'] ?? ''),
                'increases_on' => (string) ($class['increases_on'] ?? ''),
                'summary' => (string) ($class['summary'] ?? ''),
            ], [], $file, self::date($data['updated_at'] ?? null));
        }

        $codes = [];
        foreach ((array) $data['accounts'] as $account) {
            $codes[(string) (((array) $account)['code'] ?? '')] = true;
        }

        $position = 0;
        foreach ((array) $data['accounts'] as $account) {
            $account = (array) $account;
            $code = (string) ($account['code'] ?? '');
            $parent = isset($account['parent_code']) ? (string) $account['parent_code'] : null;
            if (null !== $parent && !isset($codes[$parent])) {
                $report->warning('PCG_PARENT_MISSING', \sprintf('Compte parent %s introuvable.', $parent), $file, $code);
            }
            $keywords = array_values(array_map('strval', (array) ($account['keywords'] ?? [])));
            yield new ContentRecord(PcgAccount::class, $code, ++$position, [
                'code' => $code,
                'parent_code' => $parent,
                'level' => (int) ($account['level'] ?? \strlen($code)),
                'label' => (string) ($account['label'] ?? ''),
                'class_number' => (int) ($account['classe'] ?? (int) substr($code, 0, 1)),
                'statement' => (string) ($account['statement'] ?? ''),
                'category' => (string) ($account['category'] ?? ''),
                'normal_balance' => (string) ($account['normal_balance'] ?? ''),
                'is_mandatory' => (bool) ($account['is_mandatory'] ?? false),
                'keywords' => $keywords,
                'related_codes' => array_values(array_map('strval', (array) ($account['related_accounts'] ?? []))),
                'tip' => $account['tip'] ?? null,
                'search_text' => SearchText::of($code, (string) ($account['label'] ?? ''), implode(' ', $keywords)),
            ], [], $file);
        }

        foreach ((array) ($data['deprecated_mapping'] ?? []) as $deprecated) {
            $deprecated = (array) $deprecated;
            $old = (string) ($deprecated['old_code'] ?? '');
            yield new ContentRecord(PcgDeprecatedAccount::class, $old, 0, [
                'old_label' => (string) ($deprecated['old_label'] ?? ''),
                'new_codes' => array_values(array_map('strval', (array) ($deprecated['new_codes'] ?? []))),
                'note' => $deprecated['note'] ?? null,
            ], [], $file);
        }
    }

    private static function date(mixed $value): ?string
    {
        return \is_string($value) && 1 === preg_match('/^\d{4}-\d{2}-\d{2}$/', $value) ? $value : null;
    }
}
