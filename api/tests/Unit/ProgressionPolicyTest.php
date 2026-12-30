<?php

declare(strict_types=1);

namespace App\Tests\Unit;

use App\Entity\Course;
use App\Entity\CourseProgress;
use App\Entity\LearningModule;
use App\Entity\Track;
use App\Entity\TrackModule;
use App\Entity\User;
use App\Enum\CourseAccessEnum;
use App\Enum\PriorDiplomaEnum;
use App\Service\Progress\ProgressionPolicy;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Uid\Uuid;

/** Acquis (diplôme obtenu, UE dispensées) et prérequis de parcours, sans base de données. */
final class ProgressionPolicyTest extends TestCase
{
    /** @var array<string, Track> */
    private array $tracks = [];
    /** @var list<TrackModule> */
    private array $links = [];
    /** @var list<Course> */
    private array $courses = [];
    /** @var array<string, LearningModule> */
    private array $modules = [];

    protected function setUp(): void
    {
        $this->track('btscg', null);
        $this->track('dcg', 'btscg');
        $this->track('dscg', 'dcg');
        $this->module('btscg', 'btscg-p01-partie1', 'btscg-p01-operations-commerciales');
        $this->module('dcg', 'dcg-ue01-partie1', 'dcg-ue01');
        $this->module('dcg', 'dcg-ue02-partie1', 'dcg-ue02');
        $this->module('dscg', 'dscg-ue01-partie1', 'dscg-ue01');
    }

    public function testWithoutPriorLearningEachDiplomaWaitsForTheOneBefore(): void
    {
        $snapshot = $this->snapshot(PriorDiplomaEnum::None, []);

        self::assertFalse($snapshot->trackState('btscg')['locked']);
        self::assertTrue($snapshot->trackState('dcg')['locked']);
        self::assertSame('btscg', $snapshot->trackState('dcg')['prerequisite']);
        self::assertTrue($snapshot->trackState('dscg')['locked']);
        self::assertSame(CourseAccessEnum::Available, $snapshot->accessOf($this->course('btscg-p01-partie1', 1)));
        self::assertSame(CourseAccessEnum::Locked, $snapshot->accessOf($this->course('dcg-ue02-partie1', 1)), 'DCG fermé tant que le BTS n\'est pas terminé');
    }

    public function testABtsCgoHolderRereadsTheBtsAndSkipsTheExemptedDcgUnits(): void
    {
        $diploma = PriorDiplomaEnum::BtsCgo;
        $snapshot = $this->snapshot($diploma, $diploma->exemptedUnitSlugs());

        self::assertTrue($snapshot->trackState('btscg')['acquired']);
        self::assertTrue($snapshot->trackState('btscg')['completed']);
        self::assertFalse($snapshot->trackState('dcg')['locked'], 'BTS acquis : le DCG est ouvert');
        self::assertTrue($snapshot->trackState('dscg')['locked'], 'DSCG fermé tant que le DCG n\'est pas terminé');

        // Le BTS reste lisible en entier (aucun verrou séquentiel), sans être validé
        self::assertTrue($snapshot->isModuleExempt($this->id('btscg-p01-partie1')));
        self::assertSame(CourseAccessEnum::Available, $snapshot->accessOf($this->course('btscg-p01-partie1', 2)));
        self::assertFalse($snapshot->isModuleValidated($this->id('btscg-p01-partie1')));

        // UE 1 dispensée, UE 2 à suivre (verrou séquentiel normal)
        self::assertTrue($snapshot->isModuleExempt($this->id('dcg-ue01-partie1')));
        self::assertFalse($snapshot->isModuleExempt($this->id('dcg-ue02-partie1')));
        self::assertSame(CourseAccessEnum::Available, $snapshot->accessOf($this->course('dcg-ue02-partie1', 1)));
        self::assertSame(CourseAccessEnum::Locked, $snapshot->accessOf($this->course('dcg-ue02-partie1', 2)));
    }

    public function testTheDcgOpensTheDscgOnceItsRemainingUnitsAreValidated(): void
    {
        $user = $this->user(PriorDiplomaEnum::BtsCgo, ['dcg-ue01']);
        $progress = [];
        foreach ([1, 2] as $n) {
            $course = $this->course('dcg-ue02-partie1', $n);
            $progress[$course->getId()->toRfc4122()] = (new CourseProgress($user, $course, new \DateTimeImmutable()))->markValidated(Uuid::v7(), new \DateTimeImmutable());
        }
        $snapshot = ProgressionPolicy::withTracks($this->courses, $progress, array_values($this->tracks), $this->links, $user->getAcquiredTrackSlugs(), $user->getExemptedUnitSlugs());

        self::assertTrue($snapshot->trackState('dcg')['completed'], 'UE 1 dispensée + UE 2 validée');
        self::assertFalse($snapshot->trackState('dscg')['locked']);
    }

    public function testAdminTestModeUnlocksEveryDiploma(): void
    {
        $snapshot = ProgressionPolicy::withTracks($this->courses, [], array_values($this->tracks), $this->links, [], [], unlockAll: true);

        self::assertTrue($snapshot->trackState('dscg')['locked'], 'L\'état du parcours reste exact');
        self::assertSame(CourseAccessEnum::Available, $snapshot->accessOf($this->course('dscg-ue01-partie1', 2)), 'mais tout est lisible en recette');
    }

    /** @param list<string> $exempted */
    private function snapshot(PriorDiplomaEnum $diploma, array $exempted): \App\Service\Progress\ProgressionSnapshot
    {
        $user = $this->user($diploma, $exempted);

        return ProgressionPolicy::withTracks($this->courses, [], array_values($this->tracks), $this->links, $user->getAcquiredTrackSlugs(), $user->getExemptedUnitSlugs());
    }

    /** @param list<string> $exempted */
    private function user(PriorDiplomaEnum $diploma, array $exempted): User
    {
        return (new User('apprenant@example.test'))->setPriorLearning($diploma, $exempted);
    }

    private function track(string $slug, ?string $prerequisite): void
    {
        $track = new Track($slug);
        $track->applyContent(['title' => strtoupper($slug), 'category' => 'compta', 'prerequisite' => $prerequisite]);
        $this->tracks[$slug] = $track;
    }

    private function module(string $trackSlug, string $slug, string $unitSlug): void
    {
        $module = new LearningModule($slug);
        $module->applyContent(['title' => $slug, 'unit' => ['slug' => $unitSlug, 'diploma' => $trackSlug]]);
        $this->modules[$slug] = $module;

        $link = new TrackModule($trackSlug . '--' . $slug);
        $link->applyContent(['@relations' => ['track' => $this->tracks[$trackSlug], 'module' => $module]]);
        $this->links[] = $link;

        foreach ([1, 2] as $n) {
            $course = new Course($slug . '-ch0' . $n);
            $course->applyContent(['@relations' => ['learningModule' => $module], 'title' => 'Chapitre ' . $n]);
            $this->courses[] = $course;
        }
    }

    private function course(string $moduleSlug, int $n): Course
    {
        foreach ($this->courses as $course) {
            if ($course->getSlug() === $moduleSlug . '-ch0' . $n) {
                return $course;
            }
        }
        self::fail('Cours introuvable');
    }

    private function id(string $moduleSlug): string
    {
        return $this->modules[$moduleSlug]->getId()->toRfc4122();
    }
}
