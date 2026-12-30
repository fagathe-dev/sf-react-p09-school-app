<?php

declare(strict_types=1);

namespace App\Tests\Functional;

use App\Entity\User;
use App\Mailer\Handler\OtpCodeEmailHandler;
use App\Mailer\Handler\ResetPasswordEmailHandler;
use App\Mailer\Handler\WelcomeVerificationEmailHandler;
use App\Mailer\TransactionalMailer;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Bundle\FrameworkBundle\Test\MailerAssertionsTrait;
use Symfony\Component\Mime\Email;

/**
 * Architecture mailer (handlers core-php + gabarits Twig), désactivée par défaut :
 * le garde-fou TransactionalMailer ne doit rien envoyer tant que MAILER_ENABLED=false,
 * et produire des e-mails complets dès qu'il est activé (transport null://null en test).
 */
final class MailerTest extends KernelTestCase
{
    use MailerAssertionsTrait;

    public function testTheGuardSendsNothingWhileTheMailerIsDisabled(): void
    {
        self::bootKernel();
        $mailer = static::getContainer()->get(TransactionalMailer::class);
        self::assertFalse($mailer->isEnabled(), 'MAILER_ENABLED=false par défaut');

        $user = $this->user();
        self::assertFalse($mailer->sendWelcomeVerification($user, 'jeton'));
        self::assertFalse($mailer->sendOtpCode($user, '123456'));
        self::assertFalse($mailer->sendResetPassword($user, 'jeton'));
        self::assertEmailCount(0);
    }

    public function testEachTemplateRendersWithTheBrandColorsOnceEnabled(): void
    {
        self::bootKernel();
        $container = static::getContainer();
        $mailer = new TransactionalMailer(
            $container->get(WelcomeVerificationEmailHandler::class),
            $container->get(OtpCodeEmailHandler::class),
            $container->get(ResetPasswordEmailHandler::class),
            enabled: true,
            frontendUrl: 'http://localhost:5190',
        );
        $user = $this->user();

        self::assertTrue($mailer->sendWelcomeVerification($user, 'jeton-de-verification'));
        self::assertTrue($mailer->sendOtpCode($user, '482913'));
        self::assertTrue($mailer->sendResetPassword($user, 'jeton-de-reinitialisation'));
        self::assertEmailCount(3);

        [$welcome, $otp, $reset] = array_map(static fn ($m): Email => $m, self::getMailerMessages());
        foreach ([$welcome, $otp, $reset] as $email) {
            self::assertEmailAddressContains($email, 'To', 'lea.martin@example.test');
            $html = (string) $email->getHtmlBody();
            foreach (['#0F172A', '#1E3A8A', '#10B981'] as $color) {
                self::assertStringContainsStringIgnoringCase($color, $html, 'Charte : bleu nuit, indigo, émeraude');
            }
        }
        self::assertEmailHtmlBodyContains($welcome, 'http://localhost:5190/verify-email?token=jeton-de-verification');
        self::assertEmailHtmlBodyContains($otp, '482913');
        self::assertEmailHtmlBodyContains($reset, 'http://localhost:5190/reset-password?token=jeton-de-reinitialisation');
    }

    private function user(): User
    {
        return (new User('lea.martin@example.test'))->setDisplayName('Léa Martin');
    }
}
