<?php

declare(strict_types=1);

namespace App\Tests\Functional;

use App\Entity\CourseProgress;
use App\Entity\QuizAttempt;
use App\Entity\User;
use App\Enum\RoleEnum;

/**
 * Mode test administrateur : tous les chapitres sont ouverts pour la recette, sans jamais modifier la progression
 * réelle. En quittant le mode test, l'application retrouve exactement l'état d'avant.
 */
final class AdminTestModeTest extends ApiTestCase
{
    private const array TEST_MODE = ['X-Test-Mode' => '1'];
    private const string FIRST_COURSE = 'mod-sql-fondamental-ch01-select-filtrer-trier';
    /** Deuxième chapitre du module : verrouillé tant que le premier n'est pas validé */
    private const string LOCKED_COURSE = 'mod-sql-fondamental-ch02-jointures';

    public function testAnAdminInTestModeReadsAndQuizzesAnyCourseWithoutChangingTheProgression(): void
    {
        $admin = $this->createAdmin();
        $token = $this->loginAs($admin);

        // Mode normal : le chapitre 2 est verrouillé
        $this->request('GET', '/api/courses/' . self::LOCKED_COURSE, token: $token);
        self::assertResponseStatusCodeSame(403);

        // Mode test : parcours entièrement ouvert, chapitre 2 lisible
        $track = $this->request('GET', '/api/tracks/data-analyst', token: $token, headers: self::TEST_MODE);
        foreach ($track['modules'] as $module) {
            foreach ($module['courses'] as $course) {
                self::assertNotSame('locked', $course['access'], $course['slug'] . ' ouvert en mode test');
            }
        }
        $course = $this->request('GET', '/api/courses/' . self::LOCKED_COURSE, token: $token, headers: self::TEST_MODE);
        self::assertResponseIsSuccessful();
        $this->request('POST', '/api/courses/' . self::LOCKED_COURSE . '/read-events', ['kind' => 'course'], $token, self::TEST_MODE);
        self::assertResponseIsSuccessful();

        // Quiz de recette en validation, raté exprès : aucun verrou, aucun essai décompté
        $attempt = $this->request('POST', '/api/quizzes/' . $course['quiz']['slug'] . '/attempts', ['mode' => 'validation'], $token, self::TEST_MODE);
        self::assertResponseStatusCodeSame(201);
        self::assertTrue($attempt['isTest']);
        $this->answerAllWrong($attempt['id'], $token);
        $result = $this->request('POST', \sprintf('/api/attempts/%s/finish', $attempt['id']), token: $token, headers: self::TEST_MODE);
        self::assertResponseIsSuccessful();
        self::assertTrue($result['isTest']);
        self::assertFalse($result['passed']);
        self::assertTrue($result['revealed'], 'Recette : corrigé complet même après un échec');
        self::assertArrayHasKey('correction', $result['questions'][0]);

        // Une deuxième recette est permise immédiatement (pas de délai de carence)
        $again = $this->request('POST', '/api/quizzes/' . $course['quiz']['slug'] . '/attempts', ['mode' => 'validation'], $token, self::TEST_MODE);
        self::assertResponseStatusCodeSame(201);

        // Rien n'a été enregistré : ni progression, ni tentative terminée, ni résultat
        $this->request('POST', '/api/quizzes/' . $course['quiz']['slug'] . '/attempts', ['mode' => 'validation'], $token, self::TEST_MODE);
        $this->em()->clear();
        self::assertSame(0, $this->em()->getRepository(CourseProgress::class)->count(['user' => $admin->getId()]));
        self::assertSame(1, $this->em()->getRepository(QuizAttempt::class)->count(['user' => $admin->getId()]), 'Seule la dernière recette en cours subsiste');
        self::assertSame([], $this->request('GET', '/api/results', token: $token));

        // Mode test quitté : l'application fonctionne comme avant
        $this->request('GET', '/api/courses/' . self::LOCKED_COURSE, token: $token);
        self::assertResponseStatusCodeSame(403);
        $normal = $this->request('GET', '/api/tracks/data-analyst', token: $token);
        self::assertSame('locked', $normal['modules'][0]['courses'][1]['access']);

        // La recette restée en cours n'interfère pas avec un vrai quiz : premier essai réel, numéroté 1
        $first = $this->request('GET', '/api/courses/' . self::FIRST_COURSE, token: $token);
        self::assertNull($first['inProgressAttemptId']);
        $real = $this->request('POST', '/api/quizzes/' . $first['quiz']['slug'] . '/attempts', ['mode' => 'validation'], $token);
        self::assertResponseStatusCodeSame(201);
        self::assertFalse($real['isTest']);
        self::assertSame(1, $real['attemptNumber']);
        self::assertNotSame($again['id'], $real['id']);
    }

    public function testALearnerCannotUseTheTestMode(): void
    {
        $token = $this->loginAs($this->createLearner());
        $this->request('GET', '/api/courses/' . self::LOCKED_COURSE, token: $token, headers: self::TEST_MODE);
        self::assertResponseStatusCodeSame(403);
    }

    private function createAdmin(): User
    {
        $admin = $this->createLearner();
        $admin->setRoles([RoleEnum::Admin->value]);
        $this->em()->flush();

        return $admin;
    }

    private function answerAllWrong(string $attemptId, string $token): void
    {
        for ($guard = 0; $guard < 30; ++$guard) {
            $current = $this->request('GET', \sprintf('/api/attempts/%s/current', $attemptId), token: $token);
            if ($current['done']) {
                return;
            }
            $this->request('POST', \sprintf('/api/attempts/%s/answers', $attemptId), [
                'questionSlug' => $current['question']['slug'],
                'response' => ['key' => 'Z', 'value' => '-999999'],
            ], $token);
            self::assertResponseIsSuccessful();
        }
        self::fail('La tentative ne se termine pas.');
    }
}
