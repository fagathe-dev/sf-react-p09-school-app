<?php

declare(strict_types=1);

namespace App\Service\Auth;

use App\Dto\Auth\ForgotPasswordDto;
use App\Dto\Auth\LoginDto;
use App\Dto\Auth\RegisterDto;
use App\Dto\Auth\ResetPasswordDto;
use App\Dto\Auth\VerifyEmailDto;
use App\Entity\User;
use App\Enum\RoleEnum;
use App\Exception\ApiException;
use App\Mailer\TransactionalMailer;
use App\Repository\UserRepository;
use Doctrine\ORM\EntityManagerInterface;
use Fagathe\CorePhp\Enum\LoggerLevelEnum;
use Fagathe\CorePhp\Http\ResponseTrait;
use Fagathe\CorePhp\Trait\LoggerTrait;
use Lexik\Bundle\JWTAuthenticationBundle\Services\JWTTokenManagerInterface;
use Psr\Cache\CacheItemPoolInterface;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;

/**
 * Authentification directe par JWT (aucun SSO, aucun OTP, aucun refresh token) :
 * - POST /api/register : compte apprenant créé et connecté immédiatement (JWT renvoyé) ; tant que
 *   MAILER_ENABLED=false, le compte est vérifié d'office (isVerified = true) ; sinon un lien de
 *   confirmation est envoyé, sans jamais bloquer la connexion ;
 * - POST /api/login : e-mail + mot de passe → JWT ;
 * - POST /api/forgot-password / reset-password : jeton à usage unique (empreinte SHA-256 seule en base),
 *   envoyé par e-mail seulement si le mailer est actif ; réponse neutre dans tous les cas.
 *
 * Anti-énumération : même message et même coût de hachage que le compte existe ou non.
 * Limitation de débit (cache.app) : 10 essais de connexion par adresse et par IP sur 15 minutes.
 */
final class AuthService
{
    use LoggerTrait;
    use ResponseTrait;

    public const int RESET_TTL_SECONDS = 3600;
    public const int VERIFICATION_TTL_HOURS = 48;

    private const int MAX_ATTEMPTS = 10;
    private const int WINDOW_SECONDS = 900;
    private const string INVALID_MESSAGE = 'Adresse e-mail ou mot de passe incorrect.';
    private const string FORGOT_MESSAGE = 'Si un compte correspond à cette adresse, un e-mail de réinitialisation vient d\'être envoyé.';

    public function __construct(
        private readonly UserRepository $userRepository,
        private readonly UserPasswordHasherInterface $passwordHasher,
        private readonly JWTTokenManagerInterface $jwtManager,
        private readonly UserPresenter $presenter,
        private readonly TransactionalMailer $mailer,
        private readonly EntityManagerInterface $entityManager,
        #[Autowire(service: 'cache.app')]
        private readonly CacheItemPoolInterface $cache,
    ) {
    }

    public function login(LoginDto $dto, ?string $clientIp): object
    {
        $user = $this->authenticate($dto->email, $dto->password, $clientIp);

        return $this->sendJson($this->session($user));
    }

    public function register(RegisterDto $dto): object
    {
        $email = User::normalizeEmail($dto->email);
        if (null !== $this->userRepository->findOneByEmail($email)) {
            throw new ApiException('Un compte existe déjà avec cette adresse e-mail.', Response::HTTP_CONFLICT, 'email_taken');
        }
        // Aucun parcours à l'inscription : l'accueil « Vos acquis » puis le choix des parcours suivent
        $user = (new User($email))->setDisplayName(trim($dto->displayName))->setRoles([RoleEnum::Student->value]);
        $user->setPassword($this->passwordHasher->hashPassword($user, $dto->password));

        // Sans mailer actif, aucune confirmation possible : le compte est vérifié d'office
        $verificationToken = null;
        if ($this->mailer->isEnabled()) {
            $verificationToken = self::newToken();
            $user->setVerificationToken(self::hash($verificationToken));
        } else {
            $user->setIsVerified(true);
        }
        $user->setLastLoginAt(new \DateTimeImmutable());
        $this->entityManager->persist($user);
        $this->entityManager->flush();

        if (null !== $verificationToken) {
            $this->mailer->sendWelcomeVerification($user, $verificationToken, self::VERIFICATION_TTL_HOURS);
        }
        $this->generateLog(LoggerLevelEnum::Info, ['message' => 'Inscription', 'user_id' => $user->getId()->toRfc4122()], ['action' => 'auth.register.success']);

        return $this->sendJson($this->session($user), Response::HTTP_CREATED);
    }

    /** Réponse identique que l'adresse existe ou non, que le mailer soit actif ou non. */
    public function forgotPassword(ForgotPasswordDto $dto): object
    {
        $user = $this->userRepository->findOneByEmail($dto->email);
        if (null !== $user) {
            $token = self::newToken();
            $user->setResetPasswordToken(self::hash($token), new \DateTimeImmutable(\sprintf('+%d seconds', self::RESET_TTL_SECONDS)));
            $this->userRepository->save($user);
            $this->mailer->sendResetPassword($user, $token, intdiv(self::RESET_TTL_SECONDS, 60));
        }

        return $this->sendJson([
            'message' => self::FORGOT_MESSAGE,
            // Indication pour le LMS : sans mailer, aucun e-mail ne partira (aucune donnée de compte divulguée)
            'mailerEnabled' => $this->mailer->isEnabled(),
        ]);
    }

    public function resetPassword(ResetPasswordDto $dto): object
    {
        $now = new \DateTimeImmutable();
        $user = $this->userRepository->findOneBy(['resetPasswordToken' => self::hash($dto->token)]);
        if (null === $user || null === $user->getResetPasswordExpiresAt() || $user->getResetPasswordExpiresAt() <= $now) {
            throw new ApiException('Lien de réinitialisation invalide ou expiré.', Response::HTTP_BAD_REQUEST, 'invalid_reset_token');
        }

        $user->setPassword($this->passwordHasher->hashPassword($user, $dto->password))->setResetPasswordToken(null, null);
        // Recevoir le lien prouve la possession de l'adresse
        $user->setIsVerified(true);
        $this->userRepository->save($user);
        $this->generateLog(LoggerLevelEnum::Info, ['message' => 'Mot de passe réinitialisé', 'user_id' => $user->getId()->toRfc4122()], ['action' => 'auth.reset.success']);

        return $this->sendJson(['message' => 'Mot de passe modifié : vous pouvez vous connecter.']);
    }

    public function verifyEmail(VerifyEmailDto $dto): object
    {
        $user = $this->userRepository->findOneBy(['verificationToken' => self::hash($dto->token)]);
        if (null === $user) {
            throw new ApiException('Lien de confirmation invalide ou déjà utilisé.', Response::HTTP_BAD_REQUEST, 'invalid_verification_token');
        }
        $user->setIsVerified(true);
        $this->userRepository->save($user);

        return $this->sendJson(['message' => 'Adresse e-mail confirmée.', 'user' => $this->presenter->view($user)]);
    }

    /**
     * Identifiants valides → utilisateur (dernière connexion mise à jour) ; sinon ApiException 401 / 429.
     * Un compte non vérifié peut se connecter : la vérification n'est jamais bloquante.
     */
    public function authenticate(string $rawEmail, string $password, ?string $clientIp): User
    {
        $email = User::normalizeEmail($rawEmail);
        $rateKey = 'login_' . hash('sha256', $email . '|' . ($clientIp ?? ''));
        $item = $this->cache->getItem($rateKey);
        $attempts = $item->isHit() ? (int) $item->get() : 0;
        if ($attempts >= self::MAX_ATTEMPTS) {
            throw new ApiException('Trop de tentatives de connexion. Réessayez dans quelques minutes.', Response::HTTP_TOO_MANY_REQUESTS, 'too_many_attempts');
        }

        $user = $this->userRepository->findOneByEmail($email);
        $valid = null !== $user
            ? $this->passwordHasher->isPasswordValid($user, $password)
            : $this->hashDummy($password);

        if (!$valid || null === $user) {
            $item->set($attempts + 1)->expiresAfter(self::WINDOW_SECONDS);
            $this->cache->save($item);
            $this->generateLog(LoggerLevelEnum::Warning, ['message' => 'Échec de connexion', 'email_hash' => hash('sha256', $email)], ['action' => 'auth.login.failure']);

            throw new ApiException(self::INVALID_MESSAGE, Response::HTTP_UNAUTHORIZED, 'invalid_credentials');
        }

        $this->cache->deleteItem($rateKey);
        $user->setLastLoginAt(new \DateTimeImmutable());
        $this->userRepository->save($user);
        $this->generateLog(LoggerLevelEnum::Info, ['message' => 'Connexion', 'user_id' => $user->getId()->toRfc4122()], ['action' => 'auth.login.success']);

        return $user;
    }

    public static function hash(string $token): string
    {
        return hash('sha256', $token);
    }

    /** @return array{token: string, user: array<string, mixed>} */
    private function session(User $user): array
    {
        return ['token' => $this->jwtManager->create($user), 'user' => $this->presenter->view($user)];
    }

    private static function newToken(): string
    {
        return rtrim(strtr(base64_encode(random_bytes(32)), '+/', '-_'), '=');
    }

    /** Même coût qu'une vérification réelle quand l'adresse est inconnue (pas d'énumération par le temps). */
    private function hashDummy(string $password): bool
    {
        $this->passwordHasher->hashPassword(new User('dummy@example.invalid'), $password);

        return false;
    }
}
