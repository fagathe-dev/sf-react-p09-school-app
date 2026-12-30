<?php

declare(strict_types=1);

namespace App\Controller;

use App\Service\Search\CatalogSearchService;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

/** Recherche FULLTEXT du catalogue : parcours, modules, chapitres, glossaire, mémentos. */
#[IsGranted('ROLE_USER')]
final class SearchController extends AbstractController
{
    public function __construct(private readonly CatalogSearchService $searchService)
    {
    }

    #[Route('/search', name: 'api_search', methods: ['GET'])]
    public function search(Request $request): JsonResponse
    {
        $res = $this->searchService->search(mb_substr($request->query->getString('q'), 0, 200));

        return $this->json($res->data, $res->status, $res->headers, $res->context);
    }
}
