<?php

declare(strict_types=1);

namespace App\Controller;

use App\Api\Pagination;
use App\Api\ParametresRequete;
use App\Api\RequeteInvalide;
use App\Enum\Langue;
use App\Security\VerificationCsrf;
use App\Service\AdministrationFilms;
use App\Service\RepresentationsApi;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\File\UploadedFile;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpKernel\Attribute\AsController;
use Symfony\Component\Routing\Attribute\Route;

#[AsController]
final class AdministrationFilmsController extends AbstractController
{
    public function __construct(
        private readonly AdministrationFilms $gestion,
        private readonly RepresentationsApi $representations,
        private readonly VerificationCsrf $csrf,
    ) {
    }

    #[Route('/api/admin/films', name: 'api_admin_films_index', methods: ['GET'])]
    public function index(Request $requete): JsonResponse
    {
        $pagination = Pagination::depuisRequete($requete);
        [$items, $total] = $this->gestion->lister(
            $pagination,
            ParametresRequete::statut($requete, 'statut'),
            ParametresRequete::texte($requete, 'q'),
        );

        return new JsonResponse($pagination->corps(array_map($this->representations->filmAdmin(...), $items), $total));
    }

    #[Route('/api/admin/films', name: 'api_admin_films_creer', methods: ['POST'])]
    public function creer(Request $requete): JsonResponse
    {
        $this->csrf->verifier($requete);
        $film = $this->gestion->creer(ParametresRequete::corps($requete));

        return new JsonResponse(
            $this->representations->filmAdmin($film),
            201,
            ['Location' => $this->generateUrl('api_admin_films_detail', ['id' => $film->getId()])],
        );
    }

    #[Route('/api/admin/films/{id}', name: 'api_admin_films_detail', requirements: ['id' => '\d+'], methods: ['GET'])]
    public function voir(int $id): JsonResponse
    {
        return new JsonResponse($this->representations->filmAdmin($this->gestion->trouver($id)));
    }

    #[Route('/api/admin/films/{id}', name: 'api_admin_films_modifier', requirements: ['id' => '\d+'], methods: ['PATCH'])]
    public function modifier(Request $requete, int $id): JsonResponse
    {
        $this->csrf->verifier($requete);
        $film = $this->gestion->modifier($this->gestion->trouver($id), ParametresRequete::corps($requete));

        return new JsonResponse($this->representations->filmAdmin($film));
    }

    #[Route('/api/admin/films/{id}/publier', name: 'api_admin_films_publier', requirements: ['id' => '\d+'], methods: ['POST'])]
    public function publier(Request $requete, int $id): JsonResponse
    {
        $this->csrf->verifier($requete);

        return new JsonResponse($this->representations->filmAdmin($this->gestion->publier($this->gestion->trouver($id))));
    }

    #[Route('/api/admin/films/{id}/depublier', name: 'api_admin_films_depublier', requirements: ['id' => '\d+'], methods: ['POST'])]
    public function depublier(Request $requete, int $id): JsonResponse
    {
        $this->csrf->verifier($requete);

        return new JsonResponse($this->representations->filmAdmin($this->gestion->depublier($this->gestion->trouver($id))));
    }

    #[Route('/api/admin/films/{id}', name: 'api_admin_films_supprimer', requirements: ['id' => '\d+'], methods: ['DELETE'])]
    public function supprimer(Request $requete, int $id): JsonResponse
    {
        $this->csrf->verifier($requete);
        $this->gestion->supprimer($this->gestion->trouver($id));

        return new JsonResponse(null, 204);
    }

    /**
     * Dépôt multipart d'une piste de sous-titres : le fichier WebVTT dans le
     * champ « fichier ». Déposer pour une langue déjà présente la remplace.
     */
    #[Route(
        '/api/admin/films/{id}/sous-titres/{langue}',
        name: 'api_admin_films_sous_titre_deposer',
        requirements: ['id' => '\d+', 'langue' => 'fr|en'],
        methods: ['POST'],
    )]
    public function deposerSousTitre(Request $requete, int $id, string $langue): JsonResponse
    {
        $this->csrf->verifier($requete);

        $fichier = $requete->files->get('fichier');
        if (!$fichier instanceof UploadedFile) {
            throw new RequeteInvalide('Fournissez un fichier dans le champ « fichier » d’une requête multipart.');
        }

        $film = $this->gestion->trouver($id);
        $this->gestion->deposerSousTitre($film, Langue::from($langue), $fichier);

        return new JsonResponse($this->representations->filmAdmin($film));
    }

    #[Route(
        '/api/admin/films/{id}/sous-titres/{langue}',
        name: 'api_admin_films_sous_titre_supprimer',
        requirements: ['id' => '\d+', 'langue' => 'fr|en'],
        methods: ['DELETE'],
    )]
    public function supprimerSousTitre(Request $requete, int $id, string $langue): JsonResponse
    {
        $this->csrf->verifier($requete);
        $this->gestion->supprimerSousTitre($this->gestion->trouver($id), Langue::from($langue));

        return new JsonResponse(null, 204);
    }
}
