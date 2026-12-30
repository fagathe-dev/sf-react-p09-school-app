<?php

declare(strict_types=1);

namespace App\Service\Content;

/**
 * Empreinte SHA-256 du JSON canonique d'un élément normalisé (clés triées, sans espaces, Unicode brut).
 * Les enfants ne font pas partie des champs : modifier une question ne change que le hash de la question.
 */
final class ContentHasher
{
    public function hash(ContentRecord $record): string
    {
        $relations = [];
        foreach ($record->relations as $property => [$class, $slug]) {
            $relations[$property] = $slug;
        }

        return hash('sha256', $this->canonicalJson([
            'fields' => $record->fields,
            'position' => $record->position,
            'relations' => $relations,
            'updated_at' => $record->contentUpdatedAt,
        ]));
    }

    public function canonicalJson(mixed $value): string
    {
        return json_encode($this->sortRecursive($value), \JSON_UNESCAPED_UNICODE | \JSON_UNESCAPED_SLASHES | \JSON_PRESERVE_ZERO_FRACTION | \JSON_THROW_ON_ERROR);
    }

    private function sortRecursive(mixed $value): mixed
    {
        if (!\is_array($value)) {
            // 1.0 et 1 donnent la même empreinte
            if (\is_float($value) && floor($value) === $value && abs($value) < 1e15) {
                return (int) $value;
            }

            return $value;
        }
        if (!array_is_list($value)) {
            ksort($value, \SORT_STRING);
        }

        return array_map($this->sortRecursive(...), $value);
    }
}
