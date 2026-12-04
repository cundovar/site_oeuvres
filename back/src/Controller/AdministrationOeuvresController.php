<?php

declare(strict_types=1);

namespace App\Controller;

use App\Api\Pagination;
use App\Api\ParametresRequete;
use App\Security\VerificationCsrf;
use App\Service\AdministrationOeuvres;
use App\Service\RepresentationsApi;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpKernel\Attribute\AsController;
use Symfony\Component\Routing\Attribute\Route;

#[AsController]
final class AdministrationOeuvresController extends AbstractController
{
    public function __construct(
        private readonly AdministrationOeuvres $gestion,
        private readonly RepresentationsApi $representations,
        private readonly VerificationCsrf $csrf,
    ) {
    }

    #[Route('/api/admin/oeuvres', name: 'api_admin_oeuvres_index', methods: ['GET'])]
    public function index(Request $requete): JsonResponse
    {
        $pagination = Pagination::depuisRequete($requete);
        [$items, $total] = $this->gestion->lister(
            $pagination,
            ParametresRequete::statut($requete, 'statut'),
            ParametresRequete::entier($requete, 'serieId'),
            ParametresRequete::entier($requete, 'categorieId'),
            ParametresRequete::entier($requete, 'annee'),
            ParametresRequete::texte($requete, 'q'),
            ParametresRequete::booleen($requete, 'corbeille') ?? false,
        );

        return new JsonResponse($pagination->corps(array_map($this->representations->oeuvreAdmin(...), $items), $total));
    }

    #[Route('/api/admin/oeuvres', name: 'api_admin_oeuvres_creer', methods: ['POST'])]
    public function creer(Request $requete): JsonResponse
    {
        $this->csrf->verifier($requete);
        $oeuvre = $this->gestion->creer(ParametresRequete::corps($requete));

        return new JsonResponse(
            $this->representations->oeuvreAdmin($oeuvre),
            201,
            ['Location' => $this->generateUrl('api_admin_oeuvres_detail', ['id' => $oeuvre->getId()])],
        );
    }

    #[Route('/api/admin/oeuvres/{id}', name: 'api_admin_oeuvres_detail', requirements: ['id' => '\d+'], methods: ['GET'])]
    public function voir(int $id): JsonResponse
    {
        return new JsonResponse($this->representations->oeuvreAdmin($this->gestion->trouver($id)));
    }

    #[Route('/api/admin/oeuvres/{id}', name: 'api_admin_oeuvres_modifier', requirements: ['id' => '\d+'], methods: ['PATCH'])]
    public function modifier(Request $requete, int $id): JsonResponse
    {
        $this->csrf->verifier($requete);
        $oeuvre = $this->gestion->modifier($this->gestion->trouver($id), ParametresRequete::corps($requete));

        return new JsonResponse($this->representations->oeuvreAdmin($oeuvre));
    }

    #[Route('/api/admin/oeuvres/{id}/publier', name: 'api_admin_oeuvres_publier', requirements: ['id' => '\d+'], methods: ['POST'])]
    public function publier(Request $requete, int $id): JsonResponse
    {
        $this->csrf->verifier($requete);

        return new JsonResponse($this->representations->oeuvreAdmin($this->gestion->publier($this->gestion->trouver($id))));
    }

    #[Route('/api/admin/oeuvres/{id}/depublier', name: 'api_admin_oeuvres_depublier', requirements: ['id' => '\d+'], methods: ['POST'])]
    public function depublier(Request $requete, int $id): JsonResponse
    {
        $this->csrf->verifier($requete);

        return new JsonResponse($this->representations->oeuvreAdmin($this->gestion->depublier($this->gestion->trouver($id))));
    }

    #[Route('/api/admin/oeuvres/{id}', name: 'api_admin_oeuvres_supprimer', requirements: ['id' => '\d+'], methods: ['DELETE'])]
    public function supprimer(Request $requete, int $id): JsonResponse
    {
        $this->csrf->verifier($requete);
        $this->gestion->mettreALaCorbeille($this->gestion->trouver($id));

        return new JsonResponse(null, 204);
    }

    #[Route('/api/admin/oeuvres/{id}/restaurer', name: 'api_admin_oeuvres_restaurer', requirements: ['id' => '\d+'], methods: ['POST'])]
    public function restaurer(Request $requete, int $id): JsonResponse
    {
        $this->csrf->verifier($requete);
        $this->gestion->restaurer($this->gestion->trouver($id));

        return new JsonResponse(null, 204);
    }
}
