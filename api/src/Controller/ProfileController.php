<?php

declare(strict_types=1);

namespace App\Controller;

use App\Dto\Profile\AccountDto;
use App\Dto\Profile\ActiveTrackDto;
use App\Dto\Profile\AvailabilityDto;
use App\Dto\Profile\ChangePasswordDto;
use App\Service\Profile\AccountService;
use App\Dto\Profile\EnrollmentsDto;
use App\Dto\Profile\PriorLearningDto;
use App\Entity\User;
use App\Service\Planning\PlanningService;
use App\Service\Profile\ProfileService;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\File\UploadedFile;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpKernel\Attribute\MapRequestPayload;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\CurrentUser;
use Symfony\Component\Security\Http\Attribute\IsGranted;

/** Profil d'apprentissage (disponibilités, parcours suivis, parcours actif) et planning adaptatif. */
#[IsGranted('ROLE_USER')]
final class ProfileController extends AbstractController
{
    public function __construct(
        private readonly ProfileService $profileService,
        private readonly PlanningService $planningService,
        private readonly AccountService $accountService,
    ) {
    }

    #[Route('/profile', name: 'api_profile', methods: ['GET'])]
    public function profile(#[CurrentUser] User $user): JsonResponse
    {
        $res = $this->accountService->view($user);

        return $this->json($res->data, $res->status, $res->headers, $res->context);
    }

    #[Route('/profile', name: 'api_profile_update', methods: ['PATCH'])]
    public function updateProfile(#[CurrentUser] User $user, #[MapRequestPayload] AccountDto $dto): JsonResponse
    {
        $res = $this->accountService->update($user, $dto);

        return $this->json($res->data, $res->status, $res->headers, $res->context);
    }

    /** Téléversement multipart, champ `avatar`. Réponse : profil avec `avatarUrl` absolue. */
    #[Route('/profile/avatar', name: 'api_profile_avatar', methods: ['POST'])]
    public function updateAvatar(#[CurrentUser] User $user, Request $request): JsonResponse
    {
        $file = $request->files->get('avatar');
        if (!$file instanceof UploadedFile) {
            return $this->json(['code' => 'missing_file', 'message' => 'Aucun fichier reçu (champ « avatar »).'], Response::HTTP_BAD_REQUEST);
        }
        $res = $this->accountService->updateAvatar($user, $file);

        return $this->json($res->data, $res->status, $res->headers, $res->context);
    }

    #[Route('/profile/avatar', name: 'api_profile_avatar_delete', methods: ['DELETE'])]
    public function deleteAvatar(#[CurrentUser] User $user): JsonResponse
    {
        $res = $this->accountService->deleteAvatar($user);

        return $this->json($res->data, $res->status, $res->headers, $res->context);
    }

    #[Route('/profile/password', name: 'api_profile_password', methods: ['POST'])]
    public function changePassword(#[CurrentUser] User $user, #[MapRequestPayload] ChangePasswordDto $dto): JsonResponse
    {
        $res = $this->accountService->changePassword($user, $dto);

        return $this->json($res->data, $res->status, $res->headers, $res->context);
    }

    #[Route('/profile/availability', name: 'api_profile_availability', methods: ['GET'])]
    public function availability(#[CurrentUser] User $user): JsonResponse
    {
        $res = $this->profileService->availability($user);

        return $this->json($res->data, $res->status, $res->headers, $res->context);
    }

    #[Route('/profile/availability', name: 'api_profile_availability_update', methods: ['PUT'])]
    public function updateAvailability(#[CurrentUser] User $user, #[MapRequestPayload] AvailabilityDto $dto): JsonResponse
    {
        $res = $this->profileService->updateAvailability($user, $dto);

        return $this->json($res->data, $res->status, $res->headers, $res->context);
    }

    /** Acquis (accueil « Vos acquis » et profil) : diplôme déjà obtenu, UE dispensées. */
    #[Route('/profile/prior-learning', name: 'api_profile_prior_learning', methods: ['GET'])]
    public function priorLearning(#[CurrentUser] User $user): JsonResponse
    {
        $res = $this->profileService->priorLearning($user);

        return $this->json($res->data, $res->status, $res->headers, $res->context);
    }

    #[Route('/profile/prior-learning', name: 'api_profile_prior_learning_update', methods: ['PUT'])]
    public function updatePriorLearning(#[CurrentUser] User $user, #[MapRequestPayload] PriorLearningDto $dto): JsonResponse
    {
        $res = $this->profileService->updatePriorLearning($user, $dto);

        return $this->json($res->data, $res->status, $res->headers, $res->context);
    }

    #[Route('/profile/enrollments', name: 'api_profile_enrollments', methods: ['GET'])]
    public function enrollments(#[CurrentUser] User $user): JsonResponse
    {
        $res = $this->profileService->enrollments($user);

        return $this->json($res->data, $res->status, $res->headers, $res->context);
    }

    #[Route('/profile/enrollments', name: 'api_profile_enrollments_update', methods: ['PUT'])]
    public function updateEnrollments(#[CurrentUser] User $user, #[MapRequestPayload] EnrollmentsDto $dto): JsonResponse
    {
        $res = $this->profileService->updateEnrollments($user, $dto);

        return $this->json($res->data, $res->status, $res->headers, $res->context);
    }

    /** Sélecteur de parcours : parcours affiché par défaut (inscrit l'apprenant s'il ne le suivait pas). */
    #[Route('/profile/active-track', name: 'api_profile_active_track', methods: ['PUT'])]
    public function updateActiveTrack(#[CurrentUser] User $user, #[MapRequestPayload] ActiveTrackDto $dto): JsonResponse
    {
        $res = $this->profileService->updateActiveTrack($user, $dto);

        return $this->json($res->data, $res->status, $res->headers, $res->context);
    }

    #[Route('/planning', name: 'api_planning', methods: ['GET'])]
    public function planning(#[CurrentUser] User $user, Request $request): JsonResponse
    {
        $res = $this->planningService->planning($user, $request->query->getString('from') ?: null, $request->query->getString('to') ?: null);

        return $this->json($res->data, $res->status, $res->headers, $res->context);
    }

    #[Route('/planning/regenerate', name: 'api_planning_regenerate', methods: ['POST'])]
    public function regenerate(#[CurrentUser] User $user): JsonResponse
    {
        $res = $this->planningService->regenerate($user);

        return $this->json($res->data, $res->status, $res->headers, $res->context);
    }
}
