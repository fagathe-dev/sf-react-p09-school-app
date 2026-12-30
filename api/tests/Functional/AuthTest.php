<?php

declare(strict_types=1);

namespace App\Tests\Functional;

use App\Entity\User;
use App\Entity\UserTrackEnrollment;
use App\Mailer\TransactionalMailer;
use App\Repository\UserRepository;
use App\Service\Auth\AuthService;

/**
 * Authentification simplifiée : JWT direct (POST /api/login, /api/register), sans SSO ni OTP.
 * Le mailer est désactivé en test (MAILER_ENABLED=false) : l'inscription connecte immédiatement.
 */
final class AuthTest extends ApiTestCase
{
    public function testFixtureAccountsCanLogIn(): void
    {
        foreach ([['admin@example.test', 'DataSchool-Admin-2026', true], ['apprenant@example.test', 'DataSchool-Apprenant-2026', false]] as [$email, $password, $isAdmin]) {
            $data = $this->request('POST', '/api/login', ['email' => $email, 'password' => $password]);
            self::assertResponseIsSuccessful();
            self::assertNotEmpty($data['token']);
            self::assertSame($email, $data['user']['email']);
            self::assertSame($isAdmin, $data['user']['isAdmin']);

            $me = $this->request('GET', '/api/account/me', token: $data['token']);
            self::assertResponseIsSuccessful();
            self::assertSame($email, $me['email']);
        }
    }

    public function testLoginIsCaseInsensitiveOnEmail(): void
    {
        $this->request('POST', '/api/login', ['email' => '  Apprenant@Example.TEST ', 'password' => 'DataSchool-Apprenant-2026']);
        self::assertResponseIsSuccessful();
    }

    public function testWrongPasswordAndUnknownUserGiveTheSameAnswer(): void
    {
        $wrong = $this->request('POST', '/api/login', ['email' => 'apprenant@example.test', 'password' => 'mauvais']);
        self::assertResponseStatusCodeSame(401);
        $unknown = $this->request('POST', '/api/login', ['email' => 'inconnu-xyz@example.test', 'password' => 'mauvais']);
        self::assertResponseStatusCodeSame(401);
        self::assertSame($wrong, $unknown);
        self::assertSame('invalid_credentials', $wrong['code']);
    }

    public function testValidationErrorsUseTheProjectFormat(): void
    {
        $data = $this->request('POST', '/api/login', ['email' => '', 'password' => '']);
        self::assertResponseStatusCodeSame(400);
        self::assertSame('Validation failed !', $data['title']);
        self::assertArrayHasKey('email', $data['violations']);
        self::assertArrayHasKey('password', $data['violations']);
    }

    public function testRegisterLogsInImmediatelyWithoutAnyTrack(): void
    {
        $email = 'inscrit-' . bin2hex(random_bytes(4)) . '@example.test';
        $data = $this->request('POST', '/api/register', ['displayName' => 'Nouvel apprenant', 'email' => $email, 'password' => 'Inscription-2026']);
        self::assertResponseStatusCodeSame(201);
        self::assertNotEmpty($data['token'], 'Aucun écran d\'attente : le JWT est délivré dès l\'inscription');
        self::assertTrue($data['user']['isVerified'], 'Mailer désactivé : compte vérifié d\'office');
        self::assertNull($data['user']['activeTrack'], 'Aucun parcours prédéfini');
        self::assertNull($data['user']['onboardedAt'], 'Accueil « Vos acquis » à passer');
        self::assertSame('none', $data['user']['priorDiploma']);

        $me = $this->request('GET', '/api/account/me', token: $data['token']);
        self::assertResponseIsSuccessful();
        self::assertSame($email, $me['email']);

        $user = static::getContainer()->get(UserRepository::class)->findOneByEmail($email);
        self::assertNotNull($user);
        self::assertNull($user->getVerificationToken());
        self::assertCount(0, $this->em()->getRepository(UserTrackEnrollment::class)->findBy(['user' => $user]));

        // Même adresse : conflit explicite
        $this->request('POST', '/api/register', ['displayName' => 'Doublon', 'email' => strtoupper($email), 'password' => 'Inscription-2026']);
        self::assertResponseStatusCodeSame(409);
    }

    public function testRegisterRejectsAWeakPassword(): void
    {
        $data = $this->request('POST', '/api/register', ['displayName' => 'X', 'email' => 'y@example.test', 'password' => 'court']);
        self::assertResponseStatusCodeSame(400);
        self::assertArrayHasKey('password', $data['violations']);
    }

    public function testForgotPasswordIsNeutralAndStoresAHashedTokenWithoutSendingMail(): void
    {
        self::assertFalse(static::getContainer()->get(TransactionalMailer::class)->isEnabled());
        $user = $this->createLearner();

        $known = $this->request('POST', '/api/forgot-password', ['email' => $user->getEmail()]);
        self::assertResponseIsSuccessful();
        $unknown = $this->request('POST', '/api/forgot-password', ['email' => 'personne@example.test']);
        self::assertResponseIsSuccessful();
        self::assertSame($known, $unknown, 'Aucune information sur l\'existence du compte');
        self::assertFalse($known['mailerEnabled']);
        self::assertEmailCount(0);

        $this->em()->clear();
        $reloaded = $this->em()->getRepository(User::class)->find($user->getId());
        self::assertNotNull($reloaded?->getResetPasswordToken());
        self::assertSame(64, \strlen((string) $reloaded->getResetPasswordToken()), 'Seule l\'empreinte SHA-256 est stockée');
        self::assertGreaterThan(new \DateTimeImmutable(), $reloaded->getResetPasswordExpiresAt());
    }

    public function testResetPasswordWithAValidTokenChangesThePasswordOnce(): void
    {
        $user = $this->createLearner();
        $token = bin2hex(random_bytes(32));
        $user->setResetPasswordToken(AuthService::hash($token), new \DateTimeImmutable('+1 hour'));
        $this->em()->flush();

        $this->request('POST', '/api/reset-password', ['token' => $token, 'password' => 'Nouveau-mot-de-passe-2026']);
        self::assertResponseIsSuccessful();
        $this->loginAs($user, 'Nouveau-mot-de-passe-2026');

        // Jeton à usage unique
        $data = $this->request('POST', '/api/reset-password', ['token' => $token, 'password' => 'Encore-un-autre-2026']);
        self::assertResponseStatusCodeSame(400);
        self::assertSame('invalid_reset_token', $data['code']);
    }

    public function testAnExpiredResetTokenIsRefused(): void
    {
        $user = $this->createLearner();
        $token = bin2hex(random_bytes(32));
        $user->setResetPasswordToken(AuthService::hash($token), new \DateTimeImmutable('-1 minute'));
        $this->em()->flush();

        $this->request('POST', '/api/reset-password', ['token' => $token, 'password' => 'Nouveau-mot-de-passe-2026']);
        self::assertResponseStatusCodeSame(400);
    }

    public function testProtectedRoutesRequireAToken(): void
    {
        $this->request('GET', '/api/tracks');
        self::assertResponseStatusCodeSame(401);
    }

    public function testSsoAndLegacyAuthRoutesNoLongerExist(): void
    {
        foreach (['/api/auth/login', '/api/sso/handshake', '/api/auth/refresh'] as $uri) {
            $this->request('POST', $uri, []);
            self::assertContains($this->client->getResponse()->getStatusCode(), [401, 404], $uri);
        }
    }

    public function testAdminRoutesRequireTheAdminRole(): void
    {
        $token = $this->loginAs($this->createLearner());
        $this->request('GET', '/api/admin/content/imports', token: $token);
        self::assertResponseStatusCodeSame(403);
    }

    public function testHealthCheckIsPublic(): void
    {
        $data = $this->request('GET', '/api/health-check');
        self::assertResponseIsSuccessful();
        self::assertSame('ok', $data['database']);
    }
}
