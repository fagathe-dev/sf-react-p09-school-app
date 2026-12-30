<?php

declare(strict_types=1);

namespace App\Controller;

use App\Dto\Quiz\AnswerDto;
use App\Dto\Quiz\StartAttemptDto;
use App\Entity\User;
use App\Service\Quiz\QuizService;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpKernel\Attribute\MapRequestPayload;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\CurrentUser;
use Symfony\Component\Security\Http\Attribute\IsGranted;

/** Tentatives de quiz : une question servie à la fois, chrono serveur, correction en fin de tentative. */
#[IsGranted('ROLE_USER')]
final class QuizController extends AbstractController
{
    public function __construct(private readonly QuizService $quizService)
    {
    }

    #[Route('/quizzes/{slug}/attempts', name: 'api_quiz_start', methods: ['POST'])]
    public function start(#[CurrentUser] User $user, string $slug, #[MapRequestPayload] StartAttemptDto $dto): JsonResponse
    {
        $res = $this->quizService->start($user, $slug, $dto->mode);

        return $this->json($res->data, $res->status, $res->headers, $res->context);
    }

    #[Route('/results', name: 'api_results', methods: ['GET'])]
    public function results(#[CurrentUser] User $user): JsonResponse
    {
        $res = $this->quizService->results($user);

        return $this->json($res->data, $res->status, $res->headers, $res->context);
    }

    #[Route('/attempts/{id}', name: 'api_attempt_show', methods: ['GET'])]
    public function show(#[CurrentUser] User $user, string $id): JsonResponse
    {
        $res = $this->quizService->show($user, $id);

        return $this->json($res->data, $res->status, $res->headers, $res->context);
    }

    #[Route('/attempts/{id}/current', name: 'api_attempt_current', methods: ['GET'])]
    public function current(#[CurrentUser] User $user, string $id): JsonResponse
    {
        $res = $this->quizService->current($user, $id);

        return $this->json($res->data, $res->status, $res->headers, $res->context);
    }

    /** Question servie, nettoyée de tout corrigé, avec son temps imparti (démarre son chrono). */
    #[Route('/quiz/attempts/{id}/questions/{slug}', name: 'api_attempt_question', methods: ['GET'])]
    public function question(#[CurrentUser] User $user, string $id, string $slug): JsonResponse
    {
        $res = $this->quizService->question($user, $id, $slug);

        return $this->json($res->data, $res->status, $res->headers, $res->context);
    }

    /** Soumission : chrono vérifié, correction, ValidationResultDto selon la politique d'affichage. */
    #[Route('/quiz/attempts/{id}/answer', name: 'api_attempt_answer_validate', methods: ['POST'])]
    #[Route('/attempts/{id}/answers', name: 'api_attempt_answer', methods: ['POST'])]
    public function answer(#[CurrentUser] User $user, string $id, #[MapRequestPayload] AnswerDto $dto): JsonResponse
    {
        $res = $this->quizService->answer($user, $id, $dto->questionSlug, $dto->response);

        return $this->json($res->data, $res->status, $res->headers, $res->context);
    }

    #[Route('/attempts/{id}/finish', name: 'api_attempt_finish', methods: ['POST'])]
    public function finish(#[CurrentUser] User $user, string $id): JsonResponse
    {
        $res = $this->quizService->finish($user, $id);

        return $this->json($res->data, $res->status, $res->headers, $res->context);
    }
}
