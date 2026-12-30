<?php

declare(strict_types=1);

namespace App\Service\Planning;

use App\Entity\Course;
use App\Entity\StudySession;
use App\Entity\User;
use App\Enum\CourseAccessEnum;
use App\Enum\StudySessionKindEnum;
use App\Repository\QuizRepository;
use App\Repository\StudySessionRepository;
use App\Repository\UserAvailabilityRepository;
use App\Repository\UserRepository;
use App\Repository\TrackModuleRepository;
use App\Repository\UserTrackEnrollmentRepository;
use App\Service\Progress\ProgressionPolicy;
use App\Service\Progress\ProgressionSnapshot;
use Doctrine\ORM\EntityManagerInterface;

/**
 * Planning adaptatif (RG-PLAN-01 : aucune session hors des plages de disponibilité).
 *
 * 1. Rattrapages d'abord : pour chaque cours en échec, révision approfondie si exigée, puis quiz de
 *    rattrapage dans la première fenêtre commençant après la fin du verrou de 24 h.
 * 2. Puis, à tour de rôle entre les parcours suivis (par priorité) : le prochain chapitre du parcours, en
 *    suivant l'ordre de ses modules (TrackModule.position, modules optionnels en dernier) — sessions d'étude
 *    couvrant sa durée, en blocs ≥ 20 min, puis son quiz de validation ; le chapitre est ensuite supposé validé
 *    pour projeter le suivant, jusqu'à l'horizon. Un module partagé par deux parcours suivis n'est planifié
 *    qu'une fois (dans le parcours le plus prioritaire). Les modules acquis (diplôme obtenu, UE dispensée) et les
 *    parcours fermés par leur prérequis ne sont jamais planifiés.
 * Les sessions futures planifiées sont remplacées à chaque calcul ; les passées non faites deviennent « manquées ».
 */
final class PlanningGenerator
{
    private const int MIN_BLOCK_MINUTES = 20;
    /** Pause entre deux sessions consécutives (récupération, et sessions lisibles dans l'agenda). */
    private const int BREAK_MINUTES = 10;
    /** Durée planifiée minimale d'un quiz (questions + lecture de la correction). */
    private const int MIN_QUIZ_MINUTES = 15;
    private const int DEEP_REVIEW_MINUTES = 30;
    private const int QUIZ_MARGIN_MINUTES = 5;
    private const int MAX_COURSES_PER_TRACK = 8;

    /** @var list<array{0: \DateTimeImmutable, 1: \DateTimeImmutable}> */
    private array $free = [];

    public function __construct(
        private readonly UserAvailabilityRepository $availabilityRepository,
        private readonly UserTrackEnrollmentRepository $enrollmentRepository,
        private readonly TrackModuleRepository $trackModuleRepository,
        private readonly StudySessionRepository $sessionRepository,
        private readonly QuizRepository $quizRepository,
        private readonly UserRepository $userRepository,
        private readonly ProgressionPolicy $progressionPolicy,
        private readonly EntityManagerInterface $entityManager,
    ) {
    }

    /** @return list<StudySession> sessions planifiées créées */
    public function regenerate(User $user, ?\DateTimeImmutable $now = null): array
    {
        // Arrondi aux 5 minutes supérieures
        $now ??= new \DateTimeImmutable();
        $now = $now->setTimestamp((int) (ceil($now->getTimestamp() / 300) * 300));
        $horizon = $now->setTime(0, 0)->modify(\sprintf('+%d days', $user->getPlanningHorizonDays()));

        $this->sessionRepository->markPastPlannedAsMissed($user, $now);
        $this->sessionRepository->deleteFuturePlanned($user, $now);

        $slots = $this->availabilityRepository->findBy(['user' => $user]);
        $this->free = AvailabilityWindows::build($slots, $now, $horizon);
        $generation = $this->sessionRepository->findMaxGeneration($user) + 1;
        $snapshot = $this->progressionPolicy->snapshot($user);
        $quizMinutes = $this->quizDurations();

        $sessions = [];
        $blockedUntil = []; // cours => fin de sa dernière session (le quiz suit toujours l'étude)

        // 1. Rattrapages prioritaires
        foreach ($snapshot->courses as $course) {
            $access = $snapshot->accessOf($course);
            if (CourseAccessEnum::Cooldown !== $access && CourseAccessEnum::DeepReviewRequired !== $access) {
                continue;
            }
            if ($snapshot->isModuleExempt($course->getLearningModule()->getId()->toRfc4122())) {
                continue;
            }
            $progress = $snapshot->progressOf($course);
            $notBefore = $progress?->getCooldownUntil() ?? $now;
            if (CourseAccessEnum::DeepReviewRequired === $access && !($progress?->isDeepReviewDone() ?? false)) {
                $review = $this->allocate(self::DEEP_REVIEW_MINUTES, $now);
                if (null !== $review) {
                    $sessions[] = new StudySession($user, $course, StudySessionKindEnum::Study, $review[0], $review[1], $generation, 'deep_review');
                }
            }
            $retake = $this->allocate($quizMinutes[$course->getId()->toRfc4122()] ?? 20, $notBefore);
            if (null !== $retake) {
                $sessions[] = new StudySession($user, $course, StudySessionKindEnum::Retake, $retake[0], $retake[1], $generation);
            }
        }

        // 2. Cours suivants, à tour de rôle entre les parcours suivis
        $queues = $this->buildQueues($user, $snapshot);
        while ([] !== $queues && [] !== $this->free) {
            foreach ($queues as $trackId => &$queue) {
                $course = array_shift($queue);
                if (null === $course) {
                    unset($queues[$trackId]);
                    continue;
                }
                $progress = $snapshot->progressOf($course);
                $studyEnd = $blockedUntil[$trackId] ?? $now;
                if (null === $progress?->getCourseReadAt()) {
                    foreach ($this->allocateSplit($course->getDurationMinutes(), $studyEnd) as $block) {
                        $sessions[] = new StudySession($user, $course, StudySessionKindEnum::Study, $block[0], $block[1], $generation, $block[2] ? 'continuation' : null);
                        $studyEnd = $block[1];
                    }
                }
                $quiz = $this->allocate($quizMinutes[$course->getId()->toRfc4122()] ?? 20, $studyEnd);
                if (null === $quiz) {
                    unset($queues[$trackId]);
                    continue;
                }
                $sessions[] = new StudySession($user, $course, StudySessionKindEnum::Quiz, $quiz[0], $quiz[1], $generation);
                $blockedUntil[$trackId] = $quiz[1];
                if ([] === $queue) {
                    unset($queues[$trackId]);
                }
            }
            unset($queue);
        }

        foreach ($sessions as $session) {
            $this->entityManager->persist($session);
        }
        $user->setPlanningGeneratedAt(new \DateTimeImmutable());
        $this->userRepository->save($user);

        return $sessions;
    }

    /**
     * Prochains chapitres à travailler par parcours suivi : dans l'ordre des modules du parcours, à partir du
     * premier chapitre non validé ; un chapitre en échec bloque la suite de son module (verrouillage séquentiel),
     * il est traité en rattrapage.
     *
     * @return array<string, list<Course>>
     */
    private function buildQueues(User $user, ProgressionSnapshot $snapshot): array
    {
        $queues = [];
        $planned = []; // modules déjà pris en charge par un parcours plus prioritaire
        foreach ($this->enrollmentRepository->findByUserOrdered($user) as $enrollment) {
            $track = $enrollment->getTrack();
            // Parcours fermé par son prérequis : rien à planifier tant que le diplôme précédent n'est pas terminé
            if ($snapshot->trackState($track->getSlug())['locked']) {
                continue;
            }
            $links = $this->trackModuleRepository->findActiveOrdered($track);
            usort($links, static fn ($a, $b): int => [$a->isOptional(), $a->getPosition()] <=> [$b->isOptional(), $b->getPosition()]);
            $queue = [];
            foreach ($links as $link) {
                $moduleId = $link->getModule()->getId()->toRfc4122();
                // Module acquis (diplôme obtenu, UE dispensée) : relecture libre, jamais planifié
                if (isset($planned[$moduleId]) || $snapshot->isModuleExempt($moduleId)) {
                    continue;
                }
                $planned[$moduleId] = true;
                foreach ($snapshot->coursesOfModule($moduleId) as $course) {
                    $access = $snapshot->accessOf($course);
                    if (CourseAccessEnum::Validated === $access) {
                        continue;
                    }
                    if (CourseAccessEnum::Cooldown === $access || CourseAccessEnum::DeepReviewRequired === $access) {
                        break;
                    }
                    $queue[] = $course;
                    if (\count($queue) >= self::MAX_COURSES_PER_TRACK) {
                        break 2;
                    }
                }
            }
            if ([] !== $queue) {
                $queues[$track->getId()->toRfc4122()] = $queue;
            }
        }

        return $queues;
    }

    /** @return array<string, int> durée estimée du quiz en minutes, par identifiant de cours */
    private function quizDurations(): array
    {
        $durations = [];
        foreach ($this->quizRepository->findTimeoutTotals() as $row) {
            $minutes = (int) ceil(((int) $row['seconds']) / 60) + self::QUIZ_MARGIN_MINUTES;
            $durations[$row['courseId']] = max(self::MIN_QUIZ_MINUTES, $minutes);
        }

        return $durations;
    }

    /**
     * Réserve un bloc d'un seul tenant dans la première fenêtre libre qui commence après $notBefore.
     *
     * @return array{0: \DateTimeImmutable, 1: \DateTimeImmutable}|null
     */
    private function allocate(int $minutes, \DateTimeImmutable $notBefore): ?array
    {
        foreach ($this->free as $i => [$start, $end]) {
            $begin = max($start, $notBefore);
            $finish = $begin->modify(\sprintf('+%d minutes', $minutes));
            if ($finish <= $end) {
                $this->consume($i, $begin, $finish->modify(\sprintf('+%d minutes', self::BREAK_MINUTES)));

                return [$begin, $finish];
            }
        }

        return null;
    }

    /**
     * Répartit une durée d'étude sur plusieurs fenêtres (blocs ≥ 20 min).
     *
     * @return list<array{0: \DateTimeImmutable, 1: \DateTimeImmutable, 2: bool}> [début, fin, est une suite]
     */
    private function allocateSplit(int $minutes, \DateTimeImmutable $notBefore): array
    {
        $blocks = [];
        $remaining = $minutes;
        while ($remaining > 0) {
            $allocated = false;
            foreach ($this->free as $i => [$start, $end]) {
                $begin = max($start, $notBefore);
                $available = (int) floor(($end->getTimestamp() - $begin->getTimestamp()) / 60);
                $take = min($available, $remaining);
                if ($take < min(self::MIN_BLOCK_MINUTES, $remaining)) {
                    continue;
                }
                $finish = $begin->modify(\sprintf('+%d minutes', $take));
                $this->consume($i, $begin, $finish->modify(\sprintf('+%d minutes', self::BREAK_MINUTES)));
                $blocks[] = [$begin, $finish, [] !== $blocks];
                $remaining -= $take;
                $notBefore = $finish;
                $allocated = true;
                break;
            }
            if (!$allocated) {
                break;
            }
        }

        return $blocks;
    }

    private function consume(int $index, \DateTimeImmutable $begin, \DateTimeImmutable $finish): void
    {
        [$start, $end] = $this->free[$index];
        $replacement = [];
        if ($begin > $start && ($begin->getTimestamp() - $start->getTimestamp()) >= self::MIN_BLOCK_MINUTES * 60) {
            $replacement[] = [$start, $begin];
        }
        if ($end > $finish && ($end->getTimestamp() - $finish->getTimestamp()) >= 10 * 60) {
            $replacement[] = [$finish, $end];
        }
        array_splice($this->free, $index, 1, $replacement);
    }
}
