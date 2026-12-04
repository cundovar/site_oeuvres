<?php

declare(strict_types=1);

namespace App\Controller;

use App\Api\Pagination;
use App\Api\ParametresRequete;
use App\Security\VerificationCsrf;
use App\Service\AdministrationSeries;
use App\Service\RepresentationsApi;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpKernel\Attribute\AsController;
use Symfony\Component\Routing\Attribute\Route;

#[AsController]
final class AdministrationSeriesController extends AbstractController
{
    public function __construct(
        private readonly AdministrationSeries $gestion,
        private readonly RepresentationsApi $representations,
        private readonly VerificationCsrf $csrf,
    ) {
    }

    #[Route('/api/admin/series', name: 'api_admin_series_index', methods: ['GET'])]
    public function index(Request $requete): JsonResponse
    {
        $pagination = Pagination::depuisRequete($requete);
        [$items, $total] = $this->gestion->lister($pagination);

        return new JsonResponse($pagination->corps(array_map($this->representations->serieAdmin(...), $items), $total));
    }

    #[Route('/api/admin/series', name: 'api_admin_series_creer', methods: ['POST'])]
    public function creer(Request $requete): JsonResponse
    {
        $this->csrf->verifier($requete);
        $serie = $this->gestion->creer(ParametresRequete::corps($requete));

        return new JsonResponse(
            $this->representations->serieAdmin($serie),
            201,
            ['Location' => $this->generateUrl('api_admin_series_detail', ['id' => $serie->getId()])],
        );
    }

    #[Route('/api/admin/series/{id}', name: 'api_admin_series_detail', requirements: ['id' => '\d+'], methods: ['GET'])]
    public function voir(int $id): JsonResponse
    {
        return new JsonResponse($this->representations->serieAdmin($this->gestion->trouver($id)));
    }

    #[Route('/api/admin/series/{id}', name: 'api_admin_series_modifier', requirements: ['id' => '\d+'], methods: ['PATCH'])]
    public function modifier(Request $requete, int $id): JsonResponse
    {
        $this->csrf->verifier($requete);
        $serie = $this->gestion->modifier($this->gestion->trouver($id), ParametresRequete::corps($requete));

        return new JsonResponse($this->representations->serieAdmin($serie));
    }

    #[Route('/api/admin/series/{id}/publier', name: 'api_admin_series_publier', requirements: ['id' => '\d+'], methods: ['POST'])]
    public function publier(Request $requete, int $id): JsonResponse
    {
        $this->csrf->verifier($requete);

        return new JsonResponse($this->representations->serieAdmin($this->gestion->publier($this->gestion->trouver($id))));
    }

    #[Route('/api/admin/series/{id}/depublier', name: 'api_admin_series_depublier', requirements: ['id' => '\d+'], methods: ['POST'])]
    public function depublier(Request $requete, int $id): JsonResponse
    {
        $this->csrf->verifier($requete);

        return new JsonResponse($this->representations->serieAdmin($this->gestion->depublier($this->gestion->trouver($id))));
    }

    #[Route('/api/admin/series/{id}', name: 'api_admin_series_supprimer', requirements: ['id' => '\d+'], methods: ['DELETE'])]
    public function supprimer(Request $requete, int $id): JsonResponse
    {
        $this->csrf->verifier($requete);
        $this->gestion->supprimer($this->gestion->trouver($id));

        return new JsonResponse(null, 204);
    }
}
