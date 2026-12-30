<?php

declare(strict_types=1);

namespace App\Controller\Auth;

use App\Dto\Auth\ForgotPasswordDto;
use App\Dto\Auth\LoginDto;
use App\Dto\Auth\RegisterDto;
use App\Dto\Auth\ResetPasswordDto;
use App\Dto\Auth\VerifyEmailDto;
use App\Service\Auth\AuthService;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpKernel\Attribute\MapRequestPayload;
use Symfony\Component\Routing\Attribute\Route;

/** Authentification directe du LMS (JWT) : aucune app d'authentification dédiée, aucun SSO, aucun OTP. */
#[Route(name: 'api_auth_')]
final class AuthController extends AbstractController
{
    public function __construct(private readonly AuthService $authService)
    {
    }

    /** E-mail + mot de passe → { token, user }. */
    #[Route('/login', name: 'login', methods: ['POST'])]
    public function login(#[MapRequestPayload] LoginDto $dto, Request $request): JsonResponse
    {
        $res = $this->authService->login($dto, $request->getClientIp());

        return $this->json($res->data, $res->status, $res->headers, $res->context);
    }

    /** Inscription apprenant → { token, user } (connexion immédiate, sans attente de validation). */
    #[Route('/register', name: 'register', methods: ['POST'])]
    public function register(#[MapRequestPayload] RegisterDto $dto): JsonResponse
    {
        $res = $this->authService->register($dto);

        return $this->json($res->data, $res->status, $res->headers, $res->context);
    }

    #[Route('/forgot-password', name: 'forgot_password', methods: ['POST'])]
    public function forgotPassword(#[MapRequestPayload] ForgotPasswordDto $dto): JsonResponse
    {
        $res = $this->authService->forgotPassword($dto);

        return $this->json($res->data, $res->status, $res->headers, $res->context);
    }

    #[Route('/reset-password', name: 'reset_password', methods: ['POST'])]
    public function resetPassword(#[MapRequestPayload] ResetPasswordDto $dto): JsonResponse
    {
        $res = $this->authService->resetPassword($dto);

        return $this->json($res->data, $res->status, $res->headers, $res->context);
    }

    /** Confirmation du compte (lien de l'e-mail de bienvenue, MAILER_ENABLED=true uniquement). */
    #[Route('/verify-email', name: 'verify_email', methods: ['POST'])]
    public function verifyEmail(#[MapRequestPayload] VerifyEmailDto $dto): JsonResponse
    {
        $res = $this->authService->verifyEmail($dto);

        return $this->json($res->data, $res->status, $res->headers, $res->context);
    }
}
