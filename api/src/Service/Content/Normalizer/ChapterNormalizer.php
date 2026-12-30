<?php

declare(strict_types=1);

namespace App\Service\Content\Normalizer;

use App\Entity\Course;
use App\Entity\GlossaryTerm;
use App\Entity\LearningModule;
use App\Entity\Question;
use App\Entity\Quiz;
use App\Enum\QuestionTypeEnum;
use App\Service\Content\ContentRecord;
use App\Service\Content\ImportReport;
use App\Service\Content\Normalizer\Question\QuestionNormalizerInterface;
use Symfony\Component\DependencyInjection\Attribute\AutowireIterator;

/**
 * Chapitre → cours (Course), termes du glossaire, quiz d'audit et banque de questions.
 * Commun aux fichiers de module Data & Digital et aux parties d'UE comptables.
 */
final class ChapterNormalizer
{
    /** @var list<QuestionNormalizerInterface> */
    private array $questionNormalizers;

    /** @param iterable<QuestionNormalizerInterface> $questionNormalizers */
    public function __construct(
        #[AutowireIterator('app.question_normalizer')]
        iterable $questionNormalizers,
    ) {
        $this->questionNormalizers = [...$questionNormalizers];
    }

    /**
     * @param array<string, mixed> $chapter
     * @param array<string, mixed> $rules
     * @param list<string>         $allowedTypes
     * @param array{0: int, 1: int} $questionRange nombre de questions tirées par tentative attendu (min, max)
     *
     * @return iterable<ContentRecord>
     */
    public function normalize(array $chapter, int $index, string $moduleSlug, array $rules, array $allowedTypes, string $file, ImportReport $report, array $questionRange = [5, 20]): iterable
    {
        $courseSlug = (string) ($chapter['slug'] ?? '');
        if (!str_starts_with($courseSlug, $moduleSlug . '-')) {
            $report->error('SLUG_PARENT_MISMATCH', \sprintf('Le slug du chapitre ne commence pas par celui de son module (%s).', $moduleSlug), $file, $courseSlug);
        }

        $termSlugs = [];
        foreach ((array) ($chapter['glossary'] ?? []) as $term) {
            $term = (array) $term;
            $termSlug = (string) ($term['slug'] ?? '');
            $termSlugs[] = $termSlug;
            yield new ContentRecord(GlossaryTerm::class, $termSlug, 0, CourseContent::glossaryTerm($term), ['module' => [LearningModule::class, $moduleSlug]], $file);
        }

        yield new ContentRecord(Course::class, $courseSlug, (int) ($chapter['order'] ?? $index + 1), [
            'code' => (string) ($chapter['code'] ?? ''),
            'title' => (string) ($chapter['title'] ?? ''),
            'duration_minutes' => (int) ($chapter['duration_minutes'] ?? 60),
            'source_reference' => $chapter['source_reference'] ?? null,
            'introduction' => CourseContent::introduction((array) ($chapter['introduction'] ?? [])),
            'sections' => array_map(CourseContent::section(...), array_values(array_filter((array) ($chapter['course']['sections'] ?? []), 'is_array'))),
            'synthesis' => CourseContent::synthesis((array) ($chapter['synthesis'] ?? [])),
            'memo' => CourseContent::memo((array) ($chapter['memo'] ?? [])),
            'practice' => CourseContent::practice((array) ($chapter['practice'] ?? [])),
        ], [
            'learningModule' => [LearningModule::class, $moduleSlug],
            'glossaryTerms' => [GlossaryTerm::class, array_values(array_unique($termSlugs))],
        ], $file, CourseContent::date($chapter['updated_at'] ?? null), CourseContent::previous($chapter));

        $quiz = (array) ($chapter['quiz'] ?? []);
        if ([] === $quiz) {
            $report->warning('QUIZ_MISSING', 'Chapitre sans quiz d\'audit : il ne pourra pas être validé.', $file, $courseSlug);

            return;
        }
        $quizSlug = (string) ($quiz['slug'] ?? 'quiz-' . $courseSlug);
        $questions = array_values((array) ($quiz['questions'] ?? []));
        $questionCount = (int) ($quiz['question_count'] ?? \count($questions));
        if (\count($questions) < $questionCount) {
            $report->error('QUIZ_BANK_TOO_SMALL', \sprintf('%d questions dans la banque pour %d à tirer.', \count($questions), $questionCount), $file, $quizSlug);
            $questionCount = \count($questions);
        }
        if ($questionCount < $questionRange[0] || $questionCount > $questionRange[1]) {
            $report->warning('QUIZ_COUNT_OUT_OF_RANGE', \sprintf('%d questions par tentative (attendu : %d à %d).', $questionCount, ...$questionRange), $file, $quizSlug);
        }

        yield new ContentRecord(Quiz::class, $quizSlug, 0, [
            'title' => (string) ($quiz['title'] ?? ''),
            'question_count' => $questionCount,
            'pass_threshold_percent' => max(75, (float) ($quiz['pass_threshold_percent'] ?? $rules['pass_threshold_percent'] ?? 75)),
            'max_attempts' => (int) ($rules['max_attempts'] ?? 3),
            'lockout_hours' => (int) ($rules['lockout_hours'] ?? 24),
        ], ['course' => [Course::class, $courseSlug]], $file);

        foreach ($questions as $qIndex => $question) {
            $question = (array) $question;
            $rawType = (string) ($question['type'] ?? '');
            $slug = (string) ($question['slug'] ?? '');
            $enum = QuestionTypeEnum::fromContent($rawType);
            if (null === $enum) {
                $report->error('QUESTION_TYPE_UNKNOWN', \sprintf('Type de question inconnu « %s » (attendu : %s).', $rawType, implode(', ', array_column(QuestionTypeEnum::cases(), 'value'))), $file, $slug);
                continue;
            }
            $type = $enum->value;
            if (!\in_array($type, $allowedTypes, true)) {
                $report->error('QUESTION_TYPE_NOT_ALLOWED', \sprintf('Type « %s » absent des types autorisés (quiz_types_autorises : %s).', $rawType, implode(', ', $allowedTypes)), $file, $slug);
                continue;
            }
            $parts = $this->questionNormalizerFor($type)->normalize($question, $file, $report);
            $payload = $parts['payload'];
            if (isset($question['code_snippet']) && \is_array($question['code_snippet'])) {
                $payload['code_snippet'] = CourseContent::codeSnippet($question['code_snippet']);
            }
            $fields = [
                'type' => $type,
                'difficulty' => (string) ($question['difficulty'] ?? 'entrainement'),
                'timeout_seconds' => (int) ($question['timeout_seconds'] ?? 0),
                'points' => (float) ($question['points'] ?? 1),
                'notion_tested' => (string) ($question['notion_tested'] ?? ''),
                'prompt' => (string) ($question['prompt'] ?? ''),
                'payload' => $payload,
                'solution' => $parts['solution'],
                'feedback' => $parts['feedback'],
            ];
            // Clés de barème : seulement si la correction en dépend (empreinte des questions Data inchangée)
            if ([] !== ($parts['bareme_keys'] ?? [])) {
                $fields['bareme_keys'] = $parts['bareme_keys'];
            }
            yield new ContentRecord(Question::class, $slug, (int) ($question['order'] ?? $qIndex + 1), $fields, ['quiz' => [Quiz::class, $quizSlug]], $file, previousSlugs: CourseContent::previous($question));
        }
    }

    /**
     * Types autorisés d'un fichier, ramenés aux noms canoniques.
     *
     * @param array<string, mixed> $data
     * @param list<string>         $default
     *
     * @return list<string>
     */
    public static function allowedTypes(array $data, array $default): array
    {
        return array_values(array_unique(array_map(
            static fn (mixed $t): string => QuestionTypeEnum::fromContent((string) $t)?->value ?? (string) $t,
            (array) ($data['quiz_types_autorises'] ?? $default),
        )));
    }

    private function questionNormalizerFor(string $type): QuestionNormalizerInterface
    {
        foreach ($this->questionNormalizers as $normalizer) {
            if ($normalizer->supports($type)) {
                return $normalizer;
            }
        }

        throw new \LogicException(\sprintf('Aucun normaliseur pour le type de question « %s ».', $type));
    }
}
