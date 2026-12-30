<?php

declare(strict_types=1);

namespace App\Controller;

use App\Service\Referentiel\ReferentielService;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

/** Référentiels des outils compagnons : glossaire, Mémentos & Antisèches, tags, PCG et barèmes. */
#[IsGranted('ROLE_USER')]
final class ReferentielController extends AbstractController
{
    public function __construct(private readonly ReferentielService $referentielService)
    {
    }

    #[Route('/referentiels/glossary', name: 'api_ref_glossary', methods: ['GET'])]
    public function glossary(Request $request): JsonResponse
    {
        $res = $this->referentielService->glossary($request->query->getString('tag') ?: null);

        return $this->json($res->data, $res->status, $res->headers, $res->context);
    }

    /** Plan Comptable Général : classes, comptes, comptes supprimés du PCG 2025 et leurs remplaçants. */
    #[Route('/referentiels/pcg', name: 'api_ref_pcg', methods: ['GET'])]
    public function pcg(): JsonResponse
    {
        $res = $this->referentielService->pcg();

        return $this->json($res->data, $res->status, $res->headers, $res->context);
    }

    /** Barèmes fiscaux et sociaux en vigueur (taux et tableaux par tranches). */
    #[Route('/referentiels/baremes/current', name: 'api_ref_baremes', methods: ['GET'])]
    public function baremes(): JsonResponse
    {
        $res = $this->referentielService->currentBaremes();

        return $this->json($res->data, $res->status, $res->headers, $res->context);
    }

    #[Route('/referentiels/tags', name: 'api_ref_tags', methods: ['GET'])]
    public function tags(): JsonResponse
    {
        $res = $this->referentielService->tags();

        return $this->json($res->data, $res->status, $res->headers, $res->context);
    }

    /** ?tag=SQL&track=data-analyst&module=mod-sql-fondamental (tous facultatifs). */
    #[Route('/mementos', name: 'api_mementos', methods: ['GET'])]
    public function mementos(Request $request): JsonResponse
    {
        $res = $this->referentielService->mementos(
            $request->query->getString('tag') ?: null,
            $request->query->getString('track') ?: null,
            $request->query->getString('module') ?: null,
        );

        return $this->json($res->data, $res->status, $res->headers, $res->context);
    }
}
