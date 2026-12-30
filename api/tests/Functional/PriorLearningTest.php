<?php

declare(strict_types=1);

namespace App\Tests\Functional;

/** Accueil « Vos acquis » : diplôme déjà obtenu, UE dispensées, fin de l'accueil. */
final class PriorLearningTest extends ApiTestCase
{
    public function testTheLearnerDeclaresPriorLearningOnceAndCanChangeItLater(): void
    {
        $token = $this->loginAs($this->createLearner());

        $initial = $this->request('GET', '/api/profile/prior-learning', token: $token);
        self::assertResponseIsSuccessful();
        self::assertSame('none', $initial['priorDiploma']);
        self::assertNull($initial['onboardedAt']);
        self::assertSame(['none', 'bts_cg', 'bts_cgo', 'dcg'], array_column($initial['diplomas'], 'value'));
        $cgo = $initial['diplomas'][2];
        self::assertSame(['btscg'], $cgo['acquiredTracks']);
        self::assertContains('dcg-ue06', $cgo['exemptedUnits'], 'BTS CGO : UE 6 du DCG dispensée en plus');

        $this->request('PUT', '/api/profile/prior-learning', ['priorDiploma' => 'bts_cgo', 'exemptedUnits' => ['ue-inexistante']], $token);
        self::assertResponseStatusCodeSame(400);
        $refused = $this->request('PUT', '/api/profile/prior-learning', ['priorDiploma' => 'master'], $token);
        self::assertResponseStatusCodeSame(400);
        self::assertArrayHasKey('priorDiploma', $refused['violations']);

        $saved = $this->request('PUT', '/api/profile/prior-learning', ['priorDiploma' => 'bts_cgo', 'exemptedUnits' => []], $token);
        self::assertResponseIsSuccessful();
        self::assertSame('bts_cgo', $saved['priorDiploma']);
        self::assertSame(['btscg'], $saved['acquiredTracks']);
        self::assertNotNull($saved['onboardedAt']);

        $me = $this->request('GET', '/api/account/me', token: $token);
        self::assertSame($saved['onboardedAt'], $me['onboardedAt']);
        self::assertSame('bts_cgo', $me['priorDiploma']);
    }

    public function testTrackListExposesCategoryAndLockState(): void
    {
        $token = $this->loginAs($this->createLearner());
        $list = $this->request('GET', '/api/tracks', token: $token);
        self::assertResponseIsSuccessful();
        self::assertNull($list['activeTrack'], 'Aucun parcours suivi : aucun parcours actif imposé');
        $tracks = $list['tracks'];
        foreach ($tracks as $track) {
            self::assertSame('data', $track['category']);
            self::assertFalse($track['isLocked'], 'Les parcours data n\'ont aucun prérequis');
            self::assertFalse($track['isAcquired']);
            self::assertFalse($track['isEnrolled'], 'Aucun parcours prédéfini à la création du compte');
        }
    }
}
