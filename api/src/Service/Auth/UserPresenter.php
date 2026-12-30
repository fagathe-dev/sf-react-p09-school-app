<?php

declare(strict_types=1);

namespace App\Service\Auth;

use App\Entity\User;
use App\Service\Upload\UploadStorage;

/** Vue JSON d'un compte, commune à toutes les réponses (connexion, inscription, profil). */
final readonly class UserPresenter
{
    public function __construct(private UploadStorage $uploads)
    {
    }

    /** @return array<string, mixed> */
    public function view(User $user): array
    {
        return [
            'id' => $user->getId()->toRfc4122(),
            'email' => $user->getEmail(),
            'displayName' => $user->getDisplayName(),
            // URL absolue (https://api…/uploads/avatars/….webp) ou null
            'avatarUrl' => $this->uploads->url($user->getAvatarPath()),
            'roles' => $user->getRoles(),
            'isAdmin' => $user->isAdmin(),
            'isVerified' => $user->isVerified(),
            'activeTrack' => $user->getActiveTrackSlug(),
            // Accueil « Vos acquis » à proposer tant que onboardedAt est null
            'onboardedAt' => $user->getOnboardedAt()?->format(\DATE_ATOM),
            'priorDiploma' => $user->getPriorDiploma()->value,
            'createdAt' => $user->getCreatedAt()->format(\DATE_ATOM),
        ];
    }
}
