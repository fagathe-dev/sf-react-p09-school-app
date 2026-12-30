<?php

declare(strict_types=1);

namespace App\Service\Quiz\Validator;

use App\Entity\Question;
use App\Enum\QuestionTypeEnum;
use App\Service\Content\Normalizer\Question\TableQuestionNormalizer;
use App\Service\Quiz\AmountParser;
use App\Service\Quiz\FormulaEvaluator;
use App\Service\Quiz\FormulaException;

/**
 * Tableau interactif (diplômes comptables) : chaque cellule à saisir est corrigée côté serveur.
 *
 * - cellule numérique : montant saisi (« 1 234,50 », « -12 % »…) comparé à la valeur attendue, à la tolérance
 *   de la cellule ou du tableau près ; à défaut de valeur, la formule attendue est recalculée avec les paramètres
 *   du tableau et les taux du barème figé sur la tentative ;
 * - cellule à choix : étiquette comparée sans casse, espaces ni accents.
 *
 * Réponse attendue : { "cells": { "row_0": { "col_1": "36000" }, … } }. Le détail renvoyé ne donne que le statut
 * de chaque cellule (juste, faux, vide), jamais la valeur attendue ; le corrigé n'est servi qu'avec la politique
 * d'affichage. Score : part des cellules justes ; la question est juste au-delà du ratio minimal (100 % par défaut).
 */
final class TableValidator extends AbstractQuestionValidator
{
    public function __construct(
        private readonly FormulaEvaluator $formulaEvaluator,
        private readonly AmountParser $amountParser,
    ) {
    }

    public function supports(QuestionTypeEnum $type): bool
    {
        return QuestionTypeEnum::Table === $type;
    }

    public function validate(Question $question, array $userSubmission, GradingContext $context): ValidationResultDto
    {
        $solution = $question->getSolution();
        $submitted = \is_array($userSubmission['cells'] ?? null) ? $userSubmission['cells'] : [];
        $tolerance = (float) ($solution['tolerance'] ?? 1);

        $statuses = [];
        $total = 0;
        $correct = 0;
        $empty = 0;
        foreach ($this->expectedCells($question, $context) as $rowKey => $columns) {
            foreach ($columns as $colKey => $cell) {
                ++$total;
                $raw = ((array) ($submitted[$rowKey] ?? []))[$colKey] ?? null;
                $status = $this->grade($cell, $raw, $tolerance);
                $statuses[$rowKey][$colKey] = $status;
                $correct += 'correct' === $status ? 1 : 0;
                $empty += 'empty' === $status ? 1 : 0;
            }
        }
        if (0 === $total) {
            return ValidationResultDto::wrong([['code' => 'NOT_GRADABLE', 'message' => 'Question non corrigeable (contenu incomplet).']]);
        }

        $ratio = $correct / $total;
        $isCorrect = $ratio + 1e-9 >= min(1.0, max(0.0, (float) ($solution['min_correct_ratio'] ?? 1)));
        $feedback = [];
        if (!$isCorrect) {
            $feedback[] = ['code' => 'TABLE_CELLS_WRONG', 'message' => \sprintf('%d cellule(s) juste(s) sur %d.', $correct, $total)];
        }
        if ($empty > 0) {
            $feedback[] = ['code' => 'TABLE_CELLS_EMPTY', 'message' => \sprintf('%d cellule(s) non remplie(s).', $empty)];
        }

        return new ValidationResultDto($isCorrect, $ratio, $feedback, ['cells' => $statuses, 'correct' => $correct, 'total' => $total]);
    }

    public function expectedSolution(Question $question, GradingContext $context): array
    {
        $cells = [];
        foreach ($this->expectedCells($question, $context) as $rowKey => $columns) {
            foreach ($columns as $colKey => $cell) {
                $cells[$rowKey][$colKey] = $cell['text'] ?? $cell['number'];
            }
        }

        return ['cells' => $cells, 'tolerance' => (float) ($question->getSolution()['tolerance'] ?? 1)];
    }

    /**
     * Valeurs attendues résolues : texte, ou nombre (valeur donnée, sinon formule recalculée).
     *
     * @return array<string, array<string, array{text?: string, number: ?float, tolerance: ?float}>>
     */
    public function expectedCells(Question $question, GradingContext $context): array
    {
        $solution = $question->getSolution();
        $variables = $context->variables(
            array_map('floatval', (array) ($solution['params'] ?? [])),
            array_map('strval', (array) ($solution['bareme_refs'] ?? [])),
        );

        $resolved = [];
        foreach ((array) ($solution['cells'] ?? []) as $rowKey => $columns) {
            foreach ((array) $columns as $colKey => $cell) {
                $cell = (array) $cell;
                $tolerance = isset($cell['tolerance']) ? (float) $cell['tolerance'] : null;
                if (isset($cell['expected_text'])) {
                    $resolved[(string) $rowKey][(string) $colKey] = ['text' => (string) $cell['expected_text'], 'number' => null, 'tolerance' => null];
                    continue;
                }
                $number = isset($cell['expected']) && is_numeric($cell['expected']) ? (float) $cell['expected'] : null;
                $formula = (string) ($cell['expected_formula'] ?? $cell['formula'] ?? '');
                if (null === $number && '' !== $formula) {
                    try {
                        $number = $this->formulaEvaluator->evaluate($formula, $variables);
                    } catch (FormulaException) {
                        $number = null;
                    }
                }
                $resolved[(string) $rowKey][(string) $colKey] = ['number' => $number, 'tolerance' => $tolerance];
            }
        }

        return $resolved;
    }

    /** @param array{text?: string, number: ?float, tolerance: ?float} $cell */
    private function grade(array $cell, mixed $raw, float $tableTolerance): string
    {
        if (null === $raw || (\is_string($raw) && '' === trim($raw))) {
            return 'empty';
        }
        if (isset($cell['text'])) {
            return \is_scalar($raw) && TableQuestionNormalizer::normalizeText((string) $raw) === TableQuestionNormalizer::normalizeText($cell['text']) ? 'correct' : 'wrong';
        }
        $value = $this->amountParser->parse($raw);
        if (null === $value || null === $cell['number']) {
            return 'wrong';
        }
        $tolerance = max($cell['tolerance'] ?? $tableTolerance, 1e-9);

        return abs($value - $cell['number']) <= $tolerance ? 'correct' : 'wrong';
    }
}
