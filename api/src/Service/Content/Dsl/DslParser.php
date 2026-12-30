<?php

declare(strict_types=1);

namespace App\Service\Content\Dsl;

/**
 * Analyseur du mini-DSL des contenus : {{terme:slug|libellé}}, {{pcg:code|libellé}} (alias {{compte:…}}), {{taux:clé}} (feuilles),
 * {{hl:…}}, {{secret:…}} (conteneurs imbricables), **gras**, *italique*, ***gras italique***,
 * $…$ / $$…$$ (maths, recopiées telles quelles). Le code en ligne `…` est recopié tel quel.
 *
 * Même algorithme que frontend/src/dsl/parseDsl.ts : les deux sont testés sur les mêmes cas
 * (tests/Fixtures/dsl-fixtures.json). Un `}}` à l'intérieur d'une formule ne ferme jamais une balise.
 */
final class DslParser
{
    private const array LEAVES = ['terme', 'pcg', 'compte', 'taux'];
    private const array CONTAINERS = ['hl', 'secret'];
    private const array EMPHASIS_MARKERS = ['bold' => '**', 'italic' => '*'];

    /**
     * @return list<array<string, mixed>> arbre de nœuds
     */
    public function parse(string $input, ?DslIssues $issues = null): array
    {
        /** @var list<array{type: string, children: list<array<string, mixed>>}> $stack */
        $stack = [['type' => 'root', 'children' => []]];
        $buf = '';
        $length = \strlen($input);

        $flush = static function () use (&$buf, &$stack): void {
            if ('' !== $buf) {
                $stack[\count($stack) - 1]['children'][] = ['type' => 'text', 'value' => $buf];
                $buf = '';
            }
        };
        $push = static function (array $node) use (&$stack): void {
            $stack[\count($stack) - 1]['children'][] = $node;
        };
        $close = static function () use (&$stack): void {
            $frame = array_pop($stack);
            $stack[\count($stack) - 1]['children'][] = ['type' => $frame['type'], 'children' => $frame['children']];
        };
        $unwrap = static function (array $frame, string $marker) use (&$stack): void {
            $children = &$stack[\count($stack) - 1]['children'];
            $children[] = ['type' => 'text', 'value' => $marker];
            foreach ($frame['children'] as $child) {
                $children[] = $child;
            }
        };

        for ($i = 0; $i < $length;) {
            if ('`' === $input[$i]) {
                $end = strpos($input, '`', $i + 1);
                if (false !== $end && $end > $i + 1 && !str_contains(substr($input, $i + 1, $end - $i - 1), "\n")) {
                    $buf .= substr($input, $i, $end - $i + 1);
                    $i = $end + 1;
                    continue;
                }
            }

            $math = $this->readMath($input, $i);
            if (null !== $math) {
                $flush();
                $push(['type' => 'math', 'tex' => $math['tex'], 'display' => $math['display']]);
                $i = $math['next'];
                continue;
            }

            if (str_starts_with(substr($input, $i, 2), '{{') && 1 === preg_match('/\G\{\{(terme|pcg|compte|taux|hl|secret):/', $input, $m, 0, $i)) {
                $tag = $m[1];
                $i += \strlen($m[0]);
                $flush();
                if (\in_array($tag, self::LEAVES, true)) {
                    $stop = strpos($input, '}}', $i);
                    if (false === $stop) {
                        $issues?->add('DSL_UNCLOSED', \sprintf('Balise {{%s: jamais fermée.', $tag));
                        $buf .= '{{' . $tag . ':';
                        continue;
                    }
                    $body = substr($input, $i, $stop - $i);
                    if (str_contains($body, '{{')) {
                        $issues?->add('DSL_LEAF_NESTING', \sprintf('Balise imbriquée dans {{%s:…}}.', $tag));
                    }
                    $parts = explode('|', $body, 2);
                    $arg = trim($parts[0]);
                    $label = $parts[1] ?? null;
                    if ('' === $arg) {
                        $issues?->add('DSL_EMPTY_ARG', \sprintf('Argument vide dans {{%s:…}}.', $tag));
                    }
                    $push(match ($tag) {
                        'terme' => ['type' => 'terme', 'slug' => $arg, 'label' => $label],
                        // {{compte:…}} : alias de {{pcg:…}} (contenus comptables)
                        'pcg', 'compte' => ['type' => 'pcg', 'code' => $arg, 'label' => $label],
                        default => ['type' => 'taux', 'key' => $arg],
                    });
                    $i = $stop + 2;
                } else {
                    $stack[] = ['type' => $tag, 'children' => []];
                }
                continue;
            }

            if ('}}' === substr($input, $i, 2) && $this->hasOpenContainer($stack)) {
                $flush();
                while (isset(self::EMPHASIS_MARKERS[$stack[\count($stack) - 1]['type']])) {
                    $frame = array_pop($stack);
                    if ('bold' === $frame['type']) {
                        $issues?->add('DSL_BOLD_MISNESTED', 'Gras (**) à cheval sur la fermeture d\'une balise.', true);
                    }
                    $unwrap($frame, self::EMPHASIS_MARKERS[$frame['type']]);
                }
                $close();
                $i += 2;
                continue;
            }

            if ('***' === substr($input, $i, 3)) {
                $pair = [$stack[\count($stack) - 1]['type'], $stack[\count($stack) - 2]['type'] ?? null];
                sort($pair);
                if (['bold', 'italic'] === $pair && $this->canClose($input, $i, 3)) {
                    $flush();
                    $close();
                    $close();
                    $i += 3;
                    continue;
                }
                if ($this->canOpen($input, $i, 3)) {
                    $flush();
                    $stack[] = ['type' => 'bold', 'children' => []];
                    $stack[] = ['type' => 'italic', 'children' => []];
                    $i += 3;
                    continue;
                }
            }

            if ('**' === substr($input, $i, 2)) {
                $flush();
                if ('bold' === $stack[\count($stack) - 1]['type']) {
                    $close();
                } else {
                    $stack[] = ['type' => 'bold', 'children' => []];
                }
                $i += 2;
                continue;
            }

            if ('*' === $input[$i]) {
                if ('italic' === $stack[\count($stack) - 1]['type'] && $this->canClose($input, $i, 1)) {
                    $flush();
                    $close();
                    ++$i;
                    continue;
                }
                if ($this->canOpen($input, $i, 1)) {
                    $flush();
                    $stack[] = ['type' => 'italic', 'children' => []];
                    ++$i;
                    continue;
                }
            }

            if ("\n" === $input[$i]) {
                $flush();
                $push(['type' => 'br']);
                ++$i;
                continue;
            }

            $buf .= $input[$i];
            ++$i;
        }
        $flush();
        while (\count($stack) > 1) {
            $frame = array_pop($stack);
            $marker = self::EMPHASIS_MARKERS[$frame['type']] ?? null;
            if (null === $marker) {
                $issues?->add('DSL_UNCLOSED', \sprintf('Balise {{%s: jamais fermée.', $frame['type']));
            }
            $unwrap($frame, $marker ?? '{{' . $frame['type'] . ':');
        }

        return $stack[0]['children'];
    }

    /**
     * Règles de bord de l'italique (identiques à parseDsl.ts) : un marqueur ouvre s'il n'est pas précédé
     * d'une lettre / d'un chiffre et s'il est suivi d'un mot ; il ferme s'il est collé au texte qui précède
     * et n'est pas suivi d'une lettre / d'un chiffre. `SELECT *`, `COUNT(*)` ou `2*3` restent littéraux.
     */
    private function canOpen(string $s, int $i, int $n): bool
    {
        return 1 === preg_match('/\G(?<![\p{L}\p{N}])\*{' . $n . '}(?=[\p{L}\p{N}«"\'(\[])/u', $s, $m, 0, $i);
    }

    private function canClose(string $s, int $i, int $n): bool
    {
        return 1 === preg_match('/\G(?<=[^\s*])\*{' . $n . '}(?![\p{L}\p{N}])/u', $s, $m, 0, $i);
    }

    /**
     * Références contenues dans un texte, pour le contrôle d'intégrité de l'import.
     *
     * @return list<array{type: string, value: string}>
     */
    public function extractReferences(string $input, ?DslIssues $issues = null): array
    {
        if (!str_contains($input, '{{')) {
            return [];
        }
        $refs = [];
        $walk = static function (array $nodes) use (&$walk, &$refs): void {
            foreach ($nodes as $node) {
                match ($node['type']) {
                    'terme' => $refs[] = ['type' => 'terme', 'value' => (string) $node['slug']],
                    'pcg' => $refs[] = ['type' => 'pcg', 'value' => (string) $node['code']],
                    'taux' => $refs[] = ['type' => 'taux', 'value' => (string) $node['key']],
                    default => null,
                };
                if (isset($node['children'])) {
                    $walk($node['children']);
                }
            }
        };
        $walk($this->parse($input, $issues));

        return $refs;
    }

    /** @param list<array{type: string, children: list<array<string, mixed>>}> $stack */
    private function hasOpenContainer(array $stack): bool
    {
        foreach ($stack as $frame) {
            if (\in_array($frame['type'], self::CONTAINERS, true)) {
                return true;
            }
        }

        return false;
    }

    /**
     * Formule $$…$$ (bloc) ou $…$ (en ligne, règle pandoc : le $ ouvrant n'est pas suivi d'un espace,
     * le $ fermant n'est ni précédé d'un espace ni suivi d'un chiffre).
     *
     * @return array{tex: string, display: bool, next: int}|null
     */
    private function readMath(string $s, int $i): ?array
    {
        if ('$' !== $s[$i]) {
            return null;
        }
        $length = \strlen($s);
        if ($i + 1 < $length && '$' === $s[$i + 1]) {
            $k = strpos($s, '$$', $i + 2);

            return false !== $k && $k > $i + 2 ? ['tex' => substr($s, $i + 2, $k - $i - 2), 'display' => true, 'next' => $k + 2] : null;
        }
        if ($i + 1 >= $length || ctype_space($s[$i + 1])) {
            return null;
        }
        for ($j = $i + 1; $j < $length; ++$j) {
            if ('\\' === $s[$j]) {
                ++$j;
                continue;
            }
            if ('$' === $s[$j]) {
                $next = $s[$j + 1] ?? '';
                if (ctype_space($s[$j - 1]) || ('' !== $next && ctype_digit($next))) {
                    return null;
                }

                return ['tex' => substr($s, $i + 1, $j - $i - 1), 'display' => false, 'next' => $j + 1];
            }
        }

        return null;
    }
}
