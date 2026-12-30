<?php

declare(strict_types=1);

namespace App\Controller;

use App\Dto\Course\ReadEventDto;
use App\Entity\User;
use App\Service\Course\CourseService;
use App\Service\Course\TrackService;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpKernel\Attribute\MapRequestPayload;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\CurrentUser;
use Symfony\Component\Security\Http\Attribute\IsGranted;

/** Catalogue multi-parcours (parcours → modules → chapitres) et lecture des chapitres. */
#[IsGranted('ROLE_USER')]
final class TrackController extends AbstractController
{
    public function __construct(
        private readonly TrackService $trackService,
        private readonly CourseService $courseService,
    ) {
    }

    #[Route('/tracks', name: 'api_tracks', methods: ['GET'])]
    public function tracks(#[CurrentUser] User $user): JsonResponse
    {
        $res = $this->trackService->list($user);

        return $this->json($res->data, $res->status, $res->headers, $res->context);
    }

    #[Route('/tracks/{slug}', name: 'api_track_show', methods: ['GET'])]
    public function track(#[CurrentUser] User $user, string $slug): JsonResponse
    {
        $res = $this->trackService->show($user, $slug);

        return $this->json($res->data, $res->status, $res->headers, $res->context);
    }

    #[Route('/modules/{slug}', name: 'api_module_show', methods: ['GET'])]
    public function module(#[CurrentUser] User $user, string $slug): JsonResponse
    {
        $res = $this->trackService->module($user, $slug);

        return $this->json($res->data, $res->status, $res->headers, $res->context);
    }

    #[Route('/courses/{slug}', name: 'api_course_show', methods: ['GET'])]
    public function course(#[CurrentUser] User $user, string $slug): JsonResponse
    {
        $res = $this->courseService->show($user, $slug);

        return $this->json($res->data, $res->status, $res->headers, $res->context);
    }

    #[Route('/courses/{slug}/read-events', name: 'api_course_read', methods: ['POST'])]
    public function read(#[CurrentUser] User $user, string $slug, #[MapRequestPayload] ReadEventDto $dto): JsonResponse
    {
        $res = $this->courseService->markRead($user, $slug, $dto->kind);

        return $this->json($res->data, $res->status, $res->headers, $res->context);
    }
}
