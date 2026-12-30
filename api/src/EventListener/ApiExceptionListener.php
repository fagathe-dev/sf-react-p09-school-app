<?php

declare(strict_types=1);

namespace App\EventListener;

use App\Exception\ApiException;
use Fagathe\CorePhp\Enum\LoggerLevelEnum;
use Fagathe\CorePhp\Trait\LoggerTrait;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\EventDispatcher\Attribute\AsEventListener;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Event\ExceptionEvent;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;
use Symfony\Component\HttpKernel\KernelEvents;
use Symfony\Component\Security\Core\Exception\AccessDeniedException;
use Symfony\Component\Validator\Exception\ValidationFailedException;

/**
 * Erreurs de /api au format du projet (messages en français, affichés tels quels par le front) :
 * - refus métier : { code, message, ...extra } ;
 * - validation (#[MapRequestPayload]) : 400 { title, violations: { champ: message }, status } ;
 * - autres erreurs HTTP : { message } ; erreur inattendue : 500 { message } + log critique.
 */
final class ApiExceptionListener
{
    use LoggerTrait;

    public function __construct(
        #[Autowire('%kernel.debug%')]
        private readonly bool $debug,
    ) {
    }

    /**
     * Refus métier et erreurs de validation : réponse posée avant la journalisation de Symfony
     * (ce sont des cas attendus, pas des erreurs du serveur).
     */
    #[AsEventListener(event: KernelEvents::EXCEPTION, priority: 10)]
    public function onExpectedException(ExceptionEvent $event): void
    {
        if (!str_starts_with($event->getRequest()->getPathInfo(), '/api')) {
            return;
        }
        $exception = $event->getThrowable();

        if ($exception instanceof ApiException) {
            $event->setResponse(new JsonResponse(
                ['code' => $exception->getErrorCode(), 'message' => $exception->getMessage(), ...$exception->getExtra()],
                $exception->getStatus(),
            ));

            return;
        }

        $validation = $exception->getPrevious();
        if ($validation instanceof ValidationFailedException) {
            $violations = [];
            foreach ($validation->getViolations() as $violation) {
                $violations[$violation->getPropertyPath()] = (string) $violation->getMessage();
            }
            $event->setResponse(new JsonResponse(
                ['title' => 'Validation failed !', 'violations' => $violations, 'status' => Response::HTTP_BAD_REQUEST],
                Response::HTTP_BAD_REQUEST,
            ));
        }
    }

    /** Autres erreurs : après le pare-feu, qui transforme d'abord les refus d'accès (401 jeton absent / 403). */
    #[AsEventListener(event: KernelEvents::EXCEPTION, priority: -10)]
    public function onOtherException(ExceptionEvent $event): void
    {
        if (!str_starts_with($event->getRequest()->getPathInfo(), '/api') || $event->hasResponse()) {
            return;
        }
        $exception = $event->getThrowable();

        if ($exception instanceof AccessDeniedException) {
            $event->setResponse(new JsonResponse(['message' => 'Accès non autorisé.'], Response::HTTP_FORBIDDEN));

            return;
        }

        if ($exception instanceof HttpExceptionInterface) {
            $status = $exception->getStatusCode();
            $message = match (true) {
                Response::HTTP_NOT_FOUND === $status => 'Ressource introuvable.',
                Response::HTTP_METHOD_NOT_ALLOWED === $status => 'Méthode non autorisée.',
                Response::HTTP_BAD_REQUEST === $status, Response::HTTP_UNSUPPORTED_MEDIA_TYPE === $status, Response::HTTP_UNPROCESSABLE_ENTITY === $status => 'Format de données JSON invalide.',
                default => $exception->getMessage() ?: 'Erreur.',
            };
            $event->setResponse(new JsonResponse(['message' => $message], $status, $exception->getHeaders()));

            return;
        }

        $this->generateLog(LoggerLevelEnum::Critical, [
            'message' => 'Erreur inattendue',
            'exception' => $exception->getMessage(),
            'path' => $event->getRequest()->getPathInfo(),
        ], ['action' => 'api.error.unexpected']);
        if (!$this->debug) {
            $event->setResponse(new JsonResponse(['message' => 'Une erreur inattendue est survenue.'], Response::HTTP_INTERNAL_SERVER_ERROR));
        }
    }
}
