<?php

declare(strict_types=1);

namespace App\Mailer\Handler;

use App\Mailer\Dto\WelcomeVerificationEmailDto;
use Fagathe\CorePhp\Mailer\AbstractMailerHandler;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\Mime\Address;

/**
 * Bienvenue + lien de confirmation du compte.
 * Jamais appelé directement : passer par App\Mailer\TransactionalMailer (garde-fou MAILER_ENABLED).
 *
 * @extends AbstractMailerHandler<WelcomeVerificationEmailDto>
 */
final class WelcomeVerificationEmailHandler extends AbstractMailerHandler
{
    public function __construct(
        #[Autowire('%env(APP_NAME)%')]
        private readonly string $appName,
    ) {
    }

    protected function getTemplate(): string
    {
        return 'emails/auth/welcome_verification.html.twig';
    }

    protected function getSubject(object $dto): string
    {
        return \sprintf('Bienvenue sur %s : confirmez votre adresse e-mail', $this->appName);
    }

    protected function getRecipients(object $dto): array
    {
        return [new Address($dto->email, $dto->displayName)];
    }
}
