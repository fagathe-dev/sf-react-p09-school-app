<?php

declare(strict_types=1);

namespace App\Service\Content\Normalizer;

use App\Entity\MementoBoard;
use App\Service\Content\ContentRecord;
use App\Service\Content\ImportReport;

/**
 * mementos.json → planches « Mémentos & Antisèches » (SQL, Pandas, DAX, VBA, Agile, BPMN, Stats…).
 *
 * { "boards": [{ "slug", "title", "description", "order", "tags": ["SQL"], "linked_tracks": ["data-analyst"],
 *                "linked_modules": ["mod-sql-fondamental"], "blocks": [...], "comparison_table": {...} }] }
 */
final class MementoNormalizer implements ContentNormalizerInterface
{
    public function supports(array $data): bool
    {
        return isset($data['boards']);
    }

    public function normalize(array $data, string $file, ImportReport $report): iterable
    {
        foreach (array_values((array) $data['boards']) as $index => $board) {
            $board = (array) $board;
            $slug = (string) ($board['slug'] ?? '');
            $tags = array_values(array_map('strval', (array) ($board['tags'] ?? [])));
            $linkedTracks = array_values(array_map('strval', (array) ($board['linked_tracks'] ?? [])));
            // Planches transversales comptables : « linked_ues » (dcg-ue09, dscg-ue04…) → parcours du diplôme
            $linkedUes = array_values(array_map('strval', (array) ($board['linked_ues'] ?? [])));
            if ([] !== $linkedUes) {
                $linkedTracks = array_values(array_unique([...$linkedTracks, ...array_map(static fn (string $ue): string => explode('-', $ue)[0], $linkedUes)]));
                $tags = [] !== $tags ? $tags : ['Comptabilité'];
            }
            if ([] === $tags) {
                $report->warning('MEMENTO_WITHOUT_TAG', 'Planche sans tag : elle n\'apparaîtra dans aucun filtre par domaine.', $file, $slug);
            }
            yield new ContentRecord(MementoBoard::class, $slug, (int) ($board['order'] ?? $index + 1), [
                'title' => (string) ($board['title'] ?? ''),
                'description' => $board['description'] ?? null,
                'tags' => $tags,
                'linked_tracks' => $linkedTracks,
                'linked_modules' => array_values(array_map('strval', (array) ($board['linked_modules'] ?? []))),
                'blocks' => array_values(array_map(self::block(...), (array) ($board['blocks'] ?? []))),
                // { headers | columns, rows } → { title, headers, rows } (forme lue par le LMS)
                'comparison_table' => \is_array($board['comparison_table'] ?? null) && [] !== $board['comparison_table']
                    ? CourseContent::table($board['comparison_table'])
                    : null,
            ], [], $file);
        }
    }

    /**
     * Bloc de planche : texte DSL, liste, extrait de code ({ type: "code", language, code, caption }), et pour les
     * planches comptables (sans « type ») : schéma d'écriture (« journal_entries » : sens, compte, libellé, montant)
     * ou fiche libellé / valeur (« items » objets).
     *
     * @return array<string, mixed>
     */
    private static function block(mixed $block): array
    {
        $block = (array) $block;
        if ('code' === ($block['type'] ?? null) || isset($block['code'])) {
            return ['type' => 'code', 'title' => $block['title'] ?? null, ...CourseContent::codeBlock($block)];
        }
        if (isset($block['type'])) {
            return $block;
        }

        $title = isset($block['title']) ? (string) $block['title'] : null;
        $note = isset($block['note']) && '' !== $block['note'] ? (string) $block['note'] : null;
        if (\is_array($block['journal_entries'] ?? null)) {
            return ['type' => 'journal', 'title' => $title, 'note' => $note, 'entries' => array_values(array_map(static fn (mixed $line): array => [
                'side' => 'C' === strtoupper((string) (((array) $line)['side'] ?? 'D')) ? 'C' : 'D',
                'account' => (string) (((array) $line)['account'] ?? ''),
                'label' => (string) (((array) $line)['label'] ?? ''),
                'amount' => (string) (((array) $line)['formula'] ?? ((array) $line)['amount'] ?? ''),
            ], $block['journal_entries']))];
        }
        if (\is_array($block['items'] ?? null)) {
            $items = array_values($block['items']);
            if (array_all($items, static fn (mixed $item): bool => \is_array($item))) {
                return ['type' => 'definitions', 'title' => $title, 'note' => $note, 'items' => array_map(static fn (array $item): array => [
                    'label' => (string) ($item['label'] ?? $item['term'] ?? ''),
                    'value' => (string) ($item['value'] ?? $item['definition'] ?? ''),
                ], $items)];
            }

            return ['type' => 'list', 'title' => $title, 'note' => $note, 'items' => array_map('strval', $items)];
        }

        return ['type' => 'text', 'title' => $title, 'content' => (string) ($block['content'] ?? $block['text'] ?? $note ?? '')];
    }
}
