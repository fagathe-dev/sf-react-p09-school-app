<?php

declare(strict_types=1);

namespace App\Controller\Admin;

use App\Entity\ContentImportRun;
use App\Repository\ContentImportRunRepository;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

/** Historique des imports de contenu (lecture seule). */
#[Route('/admin/content', name: 'api_admin_content_')]
#[IsGranted('ROLE_ADMIN')]
final class ContentImportController extends AbstractController
{
    #[Route('/imports', name: 'imports', methods: ['GET'])]
    public function imports(ContentImportRunRepository $repository): JsonResponse
    {
        return $this->json(array_map(static fn (ContentImportRun $run): array => [
            'id' => $run->getId()->toRfc4122(),
            'startedAt' => $run->getStartedAt()->format(\DATE_ATOM),
            'finishedAt' => $run->getFinishedAt()->format(\DATE_ATOM),
            'mode' => $run->getMode(),
            'status' => $run->getStatus(),
            'triggeredBy' => $run->getTriggeredBy(),
            'stats' => $run->getStats(),
            'errorCount' => \count($run->getErrors()),
            'warningCount' => \count($run->getWarnings()),
            'errors' => \array_slice($run->getErrors(), 0, 50),
            'warnings' => \array_slice($run->getWarnings(), 0, 50),
        ], $repository->findBy([], ['startedAt' => 'DESC'], 20)));
    }
}
