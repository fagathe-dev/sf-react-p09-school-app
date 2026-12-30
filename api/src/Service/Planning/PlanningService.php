<?php

declare(strict_types=1);

namespace App\Service\Planning;

use App\Service\Planning\AvailabilityWindows;
use App\Service\Planning\PlanningGenerator;

use App\Entity\StudySession;
use App\Entity\User;
use App\Repository\StudySessionRepository;
use App\Repository\UserAvailabilityRepository;
use Fagathe\CorePhp\Http\ResponseTrait;

/** Agenda hebdomadaire : plages de disponibilité et sessions planifiées sur une période. */
final readonly class PlanningService
{
    use ResponseTrait;

    public function __construct(
        private PlanningGenerator $generator,
        private StudySessionRepository $sessionRepository,
        private UserAvailabilityRepository $availabilityRepository,
    ) {
    }

    public function planning(User $user, ?string $from, ?string $to): object
    {
        $today = new \DateTimeImmutable('today');
        $start = self::parseDate($from) ?? $today->modify('monday this week');
        $end = self::parseDate($to) ?? $start->modify('+7 days');
        if ($end <= $start || $end > $start->modify('+62 days')) {
            $end = $start->modify('+7 days');
        }

        // Recalcul paresseux : jamais calculé, ou calculé un autre jour
        $generatedAt = $user->getPlanningGeneratedAt();
        if (null === $generatedAt || $generatedAt < $today) {
            $this->generator->regenerate($user);
        }

        $windows = AvailabilityWindows::build($this->availabilityRepository->findBy(['user' => $user]), $start, $end);

        return $this->sendJson([
            'from' => $start->format('Y-m-d'),
            'to' => $end->format('Y-m-d'),
            'generatedAt' => $user->getPlanningGeneratedAt()?->format(\DATE_ATOM),
            'availability' => array_map(static fn (array $w): array => ['start' => $w[0]->format(\DATE_ATOM), 'end' => $w[1]->format(\DATE_ATOM)], $windows),
            'sessions' => array_map(self::sessionView(...), $this->sessionRepository->findBetween($user, $start, $end)),
        ]);
    }

    public function regenerate(User $user): object
    {
        $this->generator->regenerate($user);

        return $this->planning($user, null, null);
    }

    /** @return array<string, mixed> */
    private static function sessionView(StudySession $session): array
    {
        $course = $session->getCourse();
        $module = $course->getLearningModule();

        return [
            'id' => $session->getId()->toRfc4122(),
            'kind' => $session->getKind()->value,
            'kindLabel' => 'deep_review' === $session->getReason() ? 'Révision approfondie' : $session->getKind()->getLabel(),
            'reason' => $session->getReason(),
            'status' => $session->getStatus()->value,
            'startsAt' => $session->getStartsAt()->format(\DATE_ATOM),
            'endsAt' => $session->getEndsAt()->format(\DATE_ATOM),
            'course' => [
                'slug' => $course->getSlug(),
                'code' => $course->getCode(),
                'title' => $course->getTitle(),
                'moduleSlug' => $module->getSlug(),
                'moduleCode' => $module->getCode(),
                'moduleTitle' => $module->getTitle(),
                'domain' => $module->getDomain(),
            ],
        ];
    }

    private static function parseDate(?string $value): ?\DateTimeImmutable
    {
        if (null === $value || 1 !== preg_match('/^\d{4}-\d{2}-\d{2}$/', $value)) {
            return null;
        }

        return \DateTimeImmutable::createFromFormat('!Y-m-d', $value) ?: null;
    }
}
