<?php

declare(strict_types=1);

namespace App\Controller;

use App\Api\Pagination;
use App\Api\ParametresRequete;
use App\Api\RequeteInvalide;
use App\Security\VerificationCsrf;
use App\Service\AdministrationMedias;
use App\Service\RepresentationsApi;
use App\Service\ServiceFichiersMedias;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\File\UploadedFile;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Attribute\AsController;
use Symfony\Component\Routing\Attribute\Route;

#[AsController]
final class AdministrationMediasController extends AbstractController
{
    public function __construct(
        private readonly AdministrationMedias $gestion,
        private readonly RepresentationsApi $representations,
        private readonly VerificationCsrf $csrf,
    ) {
    }

    #[Route('/api/admin/medias', name: 'api_admin_medias_index', methods: ['GET'])]
    public function index(Request $requete): JsonResponse
    {
        $pagination = Pagination::depuisRequete($requete);
        [$items, $total] = $this->gestion->lister($pagination);

        return new JsonResponse($pagination->corps(array_map($this->representations->mediaAdmin(...), $items), $total));
    }

    /**
     * Dépôt multipart : le fichier est attendu dans le champ « fichier », les
     * textes alternatifs facultatifs dans « altFr » et « altEn ».
     */
    #[Route('/api/admin/medias', name: 'api_admin_medias_deposer', methods: ['POST'])]
    public function deposer(Request $requete): JsonResponse
    {
        $this->csrf->verifier($requete);

        $fichier = $requete->files->get('fichier');
        if (!$fichier instanceof UploadedFile) {
            throw new RequeteInvalide('Fournissez un fichier dans le champ « fichier » d’une requête multipart.');
        }

        $media = $this->gestion->deposer($fichier, [
            ...($requete->request->has('altFr') ? ['altFr' => $requete->request->get('altFr')] : []),
            ...($requete->request->has('altEn') ? ['altEn' => $requete->request->get('altEn')] : []),
        ]);

        return new JsonResponse(
            $this->representations->mediaAdmin($media),
            201,
            ['Location' => $this->generateUrl('api_admin_medias_detail', ['id' => $media->getId()])],
        );
    }

    #[Route('/api/admin/medias/{id}', name: 'api_admin_medias_detail', requirements: ['id' => '\d+'], methods: ['GET'])]
    public function voir(int $id): JsonResponse
    {
        return new JsonResponse($this->representations->mediaAdmin($this->gestion->trouver($id)));
    }

    #[Route('/api/admin/medias/{id}', name: 'api_admin_medias_modifier', requirements: ['id' => '\d+'], methods: ['PATCH'])]
    public function modifier(Request $requete, int $id): JsonResponse
    {
        $this->csrf->verifier($requete);
        $media = $this->gestion->modifier($this->gestion->trouver($id), ParametresRequete::corps($requete));

        return new JsonResponse($this->representations->mediaAdmin($media));
    }

    #[Route('/api/admin/medias/{id}', name: 'api_admin_medias_supprimer', requirements: ['id' => '\d+'], methods: ['DELETE'])]
    public function supprimer(Request $requete, int $id): JsonResponse
    {
        $this->csrf->verifier($requete);
        $this->gestion->supprimer($this->gestion->trouver($id));

        return new JsonResponse(null, 204);
    }

    /**
     * Aperçu administrateur : sert le fichier quel que soit l'état de l'œuvre
     * qu'il illustre, contrairement à la route publique.
     */
    #[Route('/api/admin/medias/{id}/fichier', name: 'api_admin_medias_fichier', requirements: ['id' => '\d+'], methods: ['GET'])]
    public function fichier(int $id, ServiceFichiersMedias $fichiers): Response
    {
        return $fichiers->reponse($this->gestion->trouver($id), false);
    }
}
