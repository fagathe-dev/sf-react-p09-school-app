<?php

declare(strict_types=1);

namespace App\Service\Profile;

use App\Dto\Profile\ActiveTrackDto;
use App\Dto\Profile\AvailabilityDto;
use App\Dto\Profile\EnrollmentsDto;
use App\Dto\Profile\PriorLearningDto;
use App\Entity\Track;
use App\Entity\User;
use App\Entity\UserAvailability;
use App\Entity\UserTrackEnrollment;
use App\Enum\AvailabilityPeriodEnum;
use App\Enum\PriorDiplomaEnum;
use App\Exception\ApiException;
use App\Repository\LearningModuleRepository;
use App\Repository\TrackRepository;
use App\Repository\UserAvailabilityRepository;
use App\Repository\UserTrackEnrollmentRepository;
use App\Service\Planning\PlanningGenerator;
use App\Service\Progress\ProgressionPolicy;
use App\Service\Progress\ProgressionSnapshot;
use Doctrine\ORM\EntityManagerInterface;
use Fagathe\CorePhp\Http\ResponseTrait;
use Symfony\Component\HttpFoundation\Response;

/** Profil d'apprentissage : disponibilités récurrentes et parcours suivis en parallèle. Chaque changement replanifie. */
final readonly class ProfileService
{
    use ResponseTrait;

    private const array WEEKDAYS = [1 => 'Lundi', 2 => 'Mardi', 3 => 'Mercredi', 4 => 'Jeudi', 5 => 'Vendredi', 6 => 'Samedi', 7 => 'Dimanche'];

    public function __construct(
        private UserAvailabilityRepository $availabilityRepository,
        private UserTrackEnrollmentRepository $enrollmentRepository,
        private TrackRepository $trackRepository,
        private LearningModuleRepository $moduleRepository,
        private ProgressionPolicy $progressionPolicy,
        private PlanningGenerator $planningGenerator,
        private EntityManagerInterface $entityManager,
    ) {
    }

    public function availability(User $user): object
    {
        return $this->sendJson($this->availabilityView($user));
    }

    public function updateAvailability(User $user, AvailabilityDto $dto): object
    {
        $this->entityManager->wrapInTransaction(function () use ($user, $dto): void {
            foreach ($this->availabilityRepository->findBy(['user' => $user]) as $slot) {
                $this->entityManager->remove($slot);
            }
            $this->entityManager->flush();
            $seen = [];
            foreach ($dto->slots as $slot) {
                $period = AvailabilityPeriodEnum::from((string) $slot['period']);
                $weekday = (int) $slot['weekday'];
                $key = $weekday . '|' . $period->value;
                if (isset($seen[$key])) {
                    continue;
                }
                $seen[$key] = true;
                $this->entityManager->persist(new UserAvailability($user, $weekday, $period));
            }
            $this->entityManager->flush();
        });
        $this->planningGenerator->regenerate($user);

        return $this->sendJson($this->availabilityView($user));
    }

    /** Acquis : diplôme déclaré, UE dispensées, choix possibles (diplômes et UE des diplômes comptables). */
    public function priorLearning(User $user): object
    {
        return $this->sendJson($this->priorLearningView($user));
    }

    /**
     * Enregistre les acquis et termine l'accueil. Les UE inconnues sont refusées ; celles d'un diplôme acquis
     * sont ignorées (le diplôme entier est déjà lisible et compté comme fait).
     */
    public function updatePriorLearning(User $user, PriorLearningDto $dto): object
    {
        $diploma = PriorDiplomaEnum::from($dto->priorDiploma);
        $known = [];
        foreach ($this->moduleRepository->findActiveUnits() as $unit) {
            $known[$unit['slug']] = $unit['diploma'];
        }
        $acquired = $diploma->acquiredTrackSlugs();
        $exempted = [];
        foreach (array_values(array_unique($dto->exemptedUnits)) as $slug) {
            $unitDiploma = $known[$slug] ?? throw new ApiException(\sprintf('UE inconnue : %s.', $slug), Response::HTTP_BAD_REQUEST, 'unit_not_found');
            if (!\in_array($unitDiploma, $acquired, true)) {
                $exempted[] = $slug;
            }
        }

        $user->setPriorLearning($diploma, $exempted)->markOnboarded(new \DateTimeImmutable());
        $this->entityManager->flush();
        $this->planningGenerator->regenerate($user);

        return $this->sendJson($this->priorLearningView($user));
    }

    public function enrollments(User $user): object
    {
        return $this->sendJson($this->enrollmentsView($user));
    }

    public function updateEnrollments(User $user, EnrollmentsDto $dto): object
    {
        $snapshot = $this->progressionPolicy->snapshot($user);
        /** @var list<Track> $tracks */
        $tracks = [];
        foreach (array_values(array_unique($dto->tracks)) as $slug) {
            $tracks[] = $this->assertUnlocked($this->findTrack($slug), $snapshot);
        }
        $this->entityManager->wrapInTransaction(function () use ($user, $tracks): void {
            foreach ($this->enrollmentRepository->findBy(['user' => $user]) as $enrollment) {
                $this->entityManager->remove($enrollment);
            }
            $this->entityManager->flush();
            foreach ($tracks as $priority => $track) {
                $this->entityManager->persist(new UserTrackEnrollment($user, $track, $priority + 1));
            }
            // Le parcours actif du sélecteur reste cohérent avec les inscriptions
            $slugs = array_map(static fn (Track $t): string => $t->getSlug(), $tracks);
            if ([] !== $tracks && !\in_array($user->getActiveTrackSlug(), $slugs, true)) {
                $user->setActiveTrackSlug($tracks[0]->getSlug());
            }
            $this->entityManager->flush();
        });
        $this->planningGenerator->regenerate($user);

        return $this->sendJson($this->enrollmentsView($user));
    }

    /**
     * Parcours affiché par le sélecteur du LMS. Basculer sur un parcours non suivi y inscrit l'apprenant
     * (en dernière priorité) tant que la limite de parcours simultanés n'est pas atteinte.
     */
    public function updateActiveTrack(User $user, ActiveTrackDto $dto): object
    {
        $track = $this->findTrack($dto->track);
        $enrollments = $this->enrollmentRepository->findByUserOrdered($user);
        $enrolled = array_any($enrollments, static fn (UserTrackEnrollment $e): bool => $e->getTrack() === $track);
        if (!$enrolled) {
            $this->assertUnlocked($track, $this->progressionPolicy->snapshot($user));
            if (\count($enrollments) >= EnrollmentsDto::MAX_TRACKS) {
                throw new ApiException(\sprintf('Vous suivez déjà %d parcours : retirez-en un dans votre profil avant d\'en ajouter un autre.', EnrollmentsDto::MAX_TRACKS), Response::HTTP_CONFLICT, 'too_many_tracks');
            }
            $this->entityManager->persist(new UserTrackEnrollment($user, $track, \count($enrollments) + 1));
        }
        $user->setActiveTrackSlug($track->getSlug());
        $this->entityManager->flush();
        if (!$enrolled) {
            $this->planningGenerator->regenerate($user);
        }

        return $this->sendJson($this->enrollmentsView($user));
    }

    private function findTrack(string $slug): Track
    {
        return $this->trackRepository->findActiveBySlug($slug)
            ?? throw new ApiException(\sprintf('Parcours introuvable : %s.', $slug), Response::HTTP_BAD_REQUEST, 'track_not_found');
    }

    /** Un diplôme dont le prérequis n'est ni terminé ni acquis ne peut pas être suivi (DCG après le BTS CG…). */
    private function assertUnlocked(Track $track, ProgressionSnapshot $snapshot): Track
    {
        $state = $snapshot->trackState($track->getSlug());
        if ($state['locked']) {
            $prerequisite = null !== $state['prerequisite'] ? $this->trackRepository->findActiveBySlug($state['prerequisite']) : null;

            throw new ApiException(
                \sprintf('Le parcours « %s » s\'ouvre une fois « %s » terminé ou déclaré acquis.', $track->getTitle(), $prerequisite?->getTitle() ?? $state['prerequisite']),
                Response::HTTP_CONFLICT,
                'track_locked',
            );
        }

        return $track;
    }

    /** @return array<string, mixed> */
    private function priorLearningView(User $user): array
    {
        $titles = [];
        foreach ($this->trackRepository->findActiveOrdered() as $track) {
            $titles[$track->getSlug()] = $track->getTitle();
        }

        return [
            'priorDiploma' => $user->getPriorDiploma()->value,
            'acquiredTracks' => $user->getAcquiredTrackSlugs(),
            'exemptedUnits' => $user->getExemptedUnitSlugs(),
            'onboardedAt' => $user->getOnboardedAt()?->format(\DATE_ATOM),
            'diplomas' => array_map(static fn (PriorDiplomaEnum $d): array => [
                'value' => $d->value,
                'label' => $d->getLabel(),
                'shortLabel' => $d->getShortLabel(),
                'description' => $d->getDescription(),
                'acquiredTracks' => $d->acquiredTrackSlugs(),
                'exemptedUnits' => $d->exemptedUnitSlugs(),
            ], PriorDiplomaEnum::cases()),
            'units' => array_values(array_map(static fn (array $unit): array => [
                'slug' => $unit['slug'],
                'code' => $unit['code'],
                'title' => $unit['title'],
                'number' => $unit['number'],
                'track' => $unit['diploma'],
                'trackTitle' => $titles[$unit['diploma']] ?? $unit['diploma'],
            ], array_filter($this->moduleRepository->findActiveUnits(), static fn (array $u): bool => isset($titles[$u['diploma']])))),
        ];
    }

    /** @return array<string, mixed> */
    private function availabilityView(User $user): array
    {
        return [
            'weekdays' => array_map(static fn (int $n, string $label): array => ['value' => $n, 'label' => $label], array_keys(self::WEEKDAYS), self::WEEKDAYS),
            'periods' => array_map(static fn (AvailabilityPeriodEnum $p): array => [
                'value' => $p->value,
                'label' => $p->getLabel(),
                'intervals' => $p->intervals(),
            ], AvailabilityPeriodEnum::cases()),
            'slots' => array_map(static fn (UserAvailability $a): array => [
                'weekday' => $a->getWeekday(),
                'period' => $a->getPeriod()->value,
            ], $this->availabilityRepository->findBy(['user' => $user], ['weekday' => 'ASC'])),
        ];
    }

    /** @return array<string, mixed> */
    private function enrollmentsView(User $user): array
    {
        $priorities = [];
        foreach ($this->enrollmentRepository->findByUserOrdered($user) as $enrollment) {
            $priorities[$enrollment->getTrack()->getSlug()] = $enrollment->getPriority();
        }
        $snapshot = $this->progressionPolicy->snapshot($user);

        return [
            'activeTrack' => $user->getActiveTrackSlug(),
            'maxTracks' => EnrollmentsDto::MAX_TRACKS,
            'tracks' => array_map(static fn (Track $track): array => [
                'slug' => $track->getSlug(),
                'title' => $track->getTitle(),
                'level' => $track->getLevel(),
                'icon' => $track->getIcon(),
                'category' => $track->getCategory(),
                'enrolled' => isset($priorities[$track->getSlug()]),
                'priority' => $priorities[$track->getSlug()] ?? null,
                ...$snapshot->trackState($track->getSlug()),
            ], $this->trackRepository->findActiveOrdered()),
        ];
    }
}
