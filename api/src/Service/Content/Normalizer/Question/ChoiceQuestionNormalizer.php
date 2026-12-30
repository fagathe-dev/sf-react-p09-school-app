<?php

declare(strict_types=1);

namespace App\Service\Content\Normalizer\Question;

use App\Enum\QuestionTypeEnum;
use App\Service\Content\ImportReport;

/**
 * QCM et vrai/faux. Choix hérités « B. libellé » → { key: B, label }, « Vrai » → { key: vrai }.
 * Le payload ne contient que les choix : la clé de réponse reste dans la solution.
 */
final class ChoiceQuestionNormalizer implements QuestionNormalizerInterface
{
    public function supports(string $type): bool
    {
        return \in_array($type, [QuestionTypeEnum::Qcm->value, QuestionTypeEnum::TrueFalse->value], true);
    }

    public function normalize(array $question, string $file, ImportReport $report): array
    {
        $slug = (string) ($question['slug'] ?? '');
        $choices = [];
        $letters = range('A', 'Z');
        foreach (array_values((array) ($question['choices'] ?? [])) as $index => $choice) {
            $choices[] = $this->normalizeChoice($choice, $letters[$index] ?? (string) $index);
        }

        $answer = $this->resolveAnswerKey((string) ($question['answer'] ?? ''), $choices);
        if (null === $answer) {
            $report->error('QCM_ANSWER_NOT_IN_CHOICES', \sprintf('La réponse « %s » ne correspond à aucun choix.', (string) ($question['answer'] ?? '')), $file, $slug);
        }

        $distractors = [];
        foreach ((array) ($question['distractor_explanations'] ?? []) as $key => $text) {
            $resolved = $this->resolveAnswerKey((string) $key, $choices) ?? (string) $key;
            $distractors[$resolved] = (string) $text;
        }

        return [
            'payload' => [
                'choices' => $choices,
                'shuffle' => (bool) ($question['shuffle_choices'] ?? false),
            ],
            'solution' => ['answer' => $answer],
            'feedback' => [
                'explanation' => (string) ($question['explanation_correct'] ?? ''),
                'distractors' => $distractors,
            ],
        ];
    }

    /** @return array{key: string, label: string} */
    private function normalizeChoice(mixed $choice, string $fallbackKey): array
    {
        if (\is_array($choice)) {
            return ['key' => (string) ($choice['key'] ?? $fallbackKey), 'label' => (string) ($choice['label'] ?? '')];
        }
        $text = trim((string) $choice);
        if (1 === preg_match('/^([A-H])[.)]\s+(.+)$/su', $text, $m)) {
            return ['key' => $m[1], 'label' => $m[2]];
        }
        $lower = mb_strtolower($text);
        if (\in_array($lower, ['vrai', 'faux'], true)) {
            return ['key' => $lower, 'label' => $text];
        }

        return ['key' => $fallbackKey, 'label' => $text];
    }

    /** @param list<array{key: string, label: string}> $choices */
    private function resolveAnswerKey(string $answer, array $choices): ?string
    {
        $answer = trim($answer);
        foreach ($choices as $choice) {
            if ($choice['key'] === $answer || mb_strtolower($choice['key']) === mb_strtolower($answer) || $choice['label'] === $answer) {
                return $choice['key'];
            }
        }
        // réponse donnée sous la forme « B. libellé »
        if (1 === preg_match('/^([A-H])[.)]\s/u', $answer, $m)) {
            foreach ($choices as $choice) {
                if ($choice['key'] === $m[1]) {
                    return $choice['key'];
                }
            }
        }

        return null;
    }
}
