<?php

declare(strict_types=1);

namespace App\Mailer\Handler;

use App\Mailer\Dto\OtpCodeEmailDto;
use Fagathe\CorePhp\Mailer\AbstractMailerHandler;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\Mime\Address;

/**
 * Code à usage unique (6 chiffres). Prêt pour une future double authentification : la connexion actuelle
 * n'exige aucun OTP. Jamais appelé directement : passer par App\Mailer\TransactionalMailer.
 *
 * @extends AbstractMailerHandler<OtpCodeEmailDto>
 */
final class OtpCodeEmailHandler extends AbstractMailerHandler
{
    public function __construct(
        #[Autowire('%env(APP_NAME)%')]
        private readonly string $appName,
    ) {
    }

    protected function getTemplate(): string
    {
        return 'emails/auth/otp_code.html.twig';
    }

    protected function getSubject(object $dto): string
    {
        // Le code n'apparaît jamais dans l'objet (aperçus de notification, journaux de messagerie)
        return \sprintf('%s : votre code de vérification', $this->appName);
    }

    protected function getRecipients(object $dto): array
    {
        return [new Address($dto->email, $dto->displayName)];
    }
}
