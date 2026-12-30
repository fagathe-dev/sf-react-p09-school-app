<?php

declare(strict_types=1);

namespace App\Mailer\Handler;

use App\Mailer\Dto\ResetPasswordEmailDto;
use Fagathe\CorePhp\Mailer\AbstractMailerHandler;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\Mime\Address;

/**
 * Lien de réinitialisation du mot de passe.
 * Jamais appelé directement : passer par App\Mailer\TransactionalMailer (garde-fou MAILER_ENABLED).
 *
 * @extends AbstractMailerHandler<ResetPasswordEmailDto>
 */
final class ResetPasswordEmailHandler extends AbstractMailerHandler
{
    public function __construct(
        #[Autowire('%env(APP_NAME)%')]
        private readonly string $appName,
    ) {
    }

    protected function getTemplate(): string
    {
        return 'emails/auth/reset_password.html.twig';
    }

    protected function getSubject(object $dto): string
    {
        return \sprintf('%s : réinitialisation de votre mot de passe', $this->appName);
    }

    protected function getRecipients(object $dto): array
    {
        return [new Address($dto->email, $dto->displayName)];
    }
}
