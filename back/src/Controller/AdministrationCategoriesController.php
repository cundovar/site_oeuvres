<?php

declare(strict_types=1);

namespace App\Controller;

use App\Api\Pagination;
use App\Api\ParametresRequete;
use App\Security\VerificationCsrf;
use App\Service\AdministrationCategories;
use App\Service\RepresentationsApi;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpKernel\Attribute\AsController;
use Symfony\Component\Routing\Attribute\Route;

#[AsController]
final class AdministrationCategoriesController extends AbstractController
{
    public function __construct(
        private readonly AdministrationCategories $gestion,
        private readonly RepresentationsApi $representations,
        private readonly VerificationCsrf $csrf,
    ) {
    }

    #[Route('/api/admin/categories', name: 'api_admin_categories_index', methods: ['GET'])]
    public function index(Request $requete): JsonResponse
    {
        $pagination = Pagination::depuisRequete($requete);
        [$items, $total] = $this->gestion->lister($pagination);

        return new JsonResponse($pagination->corps(array_map($this->representations->categorieAdmin(...), $items), $total));
    }

    #[Route('/api/admin/categories', name: 'api_admin_categories_creer', methods: ['POST'])]
    public function creer(Request $requete): JsonResponse
    {
        $this->csrf->verifier($requete);
        $categorie = $this->gestion->creer(ParametresRequete::corps($requete));

        return new JsonResponse(
            $this->representations->categorieAdmin($categorie),
            201,
            ['Location' => $this->generateUrl('api_admin_categories_detail', ['id' => $categorie->getId()])],
        );
    }

    #[Route('/api/admin/categories/{id}', name: 'api_admin_categories_detail', requirements: ['id' => '\d+'], methods: ['GET'])]
    public function voir(int $id): JsonResponse
    {
        return new JsonResponse($this->representations->categorieAdmin($this->gestion->trouver($id)));
    }

    #[Route('/api/admin/categories/{id}', name: 'api_admin_categories_modifier', requirements: ['id' => '\d+'], methods: ['PATCH'])]
    public function modifier(Request $requete, int $id): JsonResponse
    {
        $this->csrf->verifier($requete);
        $categorie = $this->gestion->modifier($this->gestion->trouver($id), ParametresRequete::corps($requete));

        return new JsonResponse($this->representations->categorieAdmin($categorie));
    }

    #[Route('/api/admin/categories/{id}', name: 'api_admin_categories_supprimer', requirements: ['id' => '\d+'], methods: ['DELETE'])]
    public function supprimer(Request $requete, int $id): JsonResponse
    {
        $this->csrf->verifier($requete);
        $this->gestion->supprimer($this->gestion->trouver($id));

        return new JsonResponse(null, 204);
    }
}
