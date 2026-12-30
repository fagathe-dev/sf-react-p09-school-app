<?php

declare(strict_types=1);

namespace App\Mailer;

use App\Entity\User;
use App\Mailer\Dto\OtpCodeEmailDto;
use App\Mailer\Dto\ResetPasswordEmailDto;
use App\Mailer\Dto\WelcomeVerificationEmailDto;
use App\Mailer\Handler\OtpCodeEmailHandler;
use App\Mailer\Handler\ResetPasswordEmailHandler;
use App\Mailer\Handler\WelcomeVerificationEmailHandler;
use Fagathe\CorePhp\Enum\LoggerLevelEnum;
use Fagathe\CorePhp\Trait\LoggerTrait;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

/**
 * Garde-fou unique des e-mails transactionnels.
 *
 * - MAILER_ENABLED=false (défaut, MAILER_DSN=null://null) : aucun handler n'est appelé, aucune connexion SMTP
 *   n'est tentée ; chaque méthode renvoie false et l'appelant applique le comportement « sans e-mail »
 *   (compte activé immédiatement, réponse neutre au mot de passe oublié).
 * - MAILER_ENABLED=true : le handler core-php correspondant envoie l'e-mail. Un échec d'envoi est journalisé
 *   sans jamais faire échouer la requête de l'utilisateur.
 */
final class TransactionalMailer
{
    use LoggerTrait;

    public function __construct(
        private readonly WelcomeVerificationEmailHandler $welcomeHandler,
        private readonly OtpCodeEmailHandler $otpHandler,
        private readonly ResetPasswordEmailHandler $resetHandler,
        #[Autowire('%env(bool:MAILER_ENABLED)%')]
        private readonly bool $enabled,
        #[Autowire('%env(FRONTEND_URL)%')]
        private readonly string $frontendUrl,
    ) {
    }

    public function isEnabled(): bool
    {
        return $this->enabled;
    }

    /** @param string $token jeton en clair (seule son empreinte est stockée sur le compte) */
    public function sendWelcomeVerification(User $user, string $token, int $expiresInHours = 48): bool
    {
        return $this->dispatch('welcome_verification', fn () => $this->welcomeHandler->send(new WelcomeVerificationEmailDto(
            $user->getEmail(),
            self::nameOf($user),
            $this->link('/verify-email', $token),
            $expiresInHours,
        )));
    }

    public function sendOtpCode(User $user, string $code, int $expiresInMinutes = 10, string $purpose = 'connexion'): bool
    {
        return $this->dispatch('otp_code', fn () => $this->otpHandler->send(new OtpCodeEmailDto(
            $user->getEmail(),
            self::nameOf($user),
            $code,
            $expiresInMinutes,
            $purpose,
        )));
    }

    /** @param string $token jeton en clair (seule son empreinte est stockée sur le compte) */
    public function sendResetPassword(User $user, string $token, int $expiresInMinutes = 60): bool
    {
        return $this->dispatch('reset_password', fn () => $this->resetHandler->send(new ResetPasswordEmailDto(
            $user->getEmail(),
            self::nameOf($user),
            $this->link('/reset-password', $token),
            $expiresInMinutes,
        )));
    }

    /** @param callable(): void $send */
    private function dispatch(string $email, callable $send): bool
    {
        if (!$this->enabled) {
            $this->generateLog(LoggerLevelEnum::Info, ['message' => 'E-mail non envoyé : MAILER_ENABLED=false', 'email' => $email], ['action' => 'mailer.disabled']);

            return false;
        }
        try {
            $send();

            return true;
        } catch (\Throwable $e) {
            // Le handler core-php a déjà journalisé le détail ; la requête de l'utilisateur ne doit pas échouer
            $this->generateLog(LoggerLevelEnum::Error, ['message' => 'E-mail non envoyé', 'email' => $email, 'error' => $e->getMessage()], ['action' => 'mailer.failed']);

            return false;
        }
    }

    private function link(string $path, string $token): string
    {
        return \sprintf('%s%s?%s', rtrim($this->frontendUrl, '/'), $path, http_build_query(['token' => $token]));
    }

    private static function nameOf(User $user): string
    {
        return '' !== $user->getDisplayName() ? $user->getDisplayName() : $user->getEmail();
    }
}
