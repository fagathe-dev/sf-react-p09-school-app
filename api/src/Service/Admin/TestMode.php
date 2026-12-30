<?php

declare(strict_types=1);

namespace App\Service\Admin;

use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\HttpFoundation\RequestStack;

/**
 * Mode test (recette du contenu) réservé aux administrateurs.
 *
 * Activé par l'en-tête `X-Test-Mode: 1`, envoyé par le front quand l'administrateur bascule l'application
 * en mode test ; ignoré pour tout autre utilisateur. En mode test :
 * - tous les cours sont ouverts (aucun verrou de progression) ;
 * - consulter ou relire un cours n'enregistre aucune progression ;
 * - les quiz sont des tentatives de recette, jamais comptées et supprimées à la fin (voir QuizEngine).
 */
final readonly class TestMode
{
    public const string HEADER = 'X-Test-Mode';

    public function __construct(
        private RequestStack $requestStack,
        private Security $security,
    ) {
    }

    public function isActive(): bool
    {
        $request = $this->requestStack->getCurrentRequest();
        if (null === $request || '1' !== $request->headers->get(self::HEADER)) {
            return false;
        }

        return $this->security->isGranted('ROLE_ADMIN');
    }
}
