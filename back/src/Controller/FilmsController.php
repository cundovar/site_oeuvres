<?php

declare(strict_types=1);

namespace App\Controller;

use App\Api\Pagination;
use App\Api\RessourceIntrouvable;
use App\Entity\SousTitre;
use App\Enum\StatutPublication;
use App\Repository\FilmRepository;
use App\Service\RepresentationsApi;
use App\Service\ServiceFichiersMedias;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Attribute\AsController;
use Symfony\Component\Routing\Attribute\Route;

#[AsController]
final class FilmsController extends AbstractController
{
    public function __construct(private readonly RepresentationsApi $representations)
    {
    }

    #[Route('/api/films', name: 'api_films_index', methods: ['GET'])]
    public function index(Request $requete, FilmRepository $films): JsonResponse
    {
        $pagination = Pagination::depuisRequete($requete);
        [$items, $total] = $films->pagePublique($pagination);

        return new JsonResponse($pagination->corps(
            array_map($this->representations->filmPublicResume(...), $items),
            $total,
        ));
    }

    #[Route('/api/films/{slug}', name: 'api_films_detail', methods: ['GET'])]
    public function detail(string $slug, FilmRepository $films): JsonResponse
    {
        $film = $films->trouverParSlugPublique($slug);
        if ($film === null) {
            throw new RessourceIntrouvable();
        }

        return new JsonResponse($this->representations->filmPublic($film, $films->suivantDansLIndex($film)));
    }

    /**
     * Sert une piste de sous-titres d'un film publié. Comme pour les médias,
     * seul l'identifiant résout la piste ; le nom de l'URL est indicatif.
     */
    #[Route(
        '/sous-titres/{id}/{nomFichier}',
        name: 'sous_titres_fichier',
        requirements: ['id' => '\d+', 'nomFichier' => '[^/]+'],
        methods: ['GET'],
    )]
    public function fichier(
        int $id,
        EntityManagerInterface $entityManager,
        ServiceFichiersMedias $fichiers,
    ): Response {
        $sousTitre = $entityManager->find(SousTitre::class, $id);
        if ($sousTitre === null || $sousTitre->getFilm()?->getStatut() !== StatutPublication::Publie) {
            throw new RessourceIntrouvable();
        }

        return $fichiers->reponseSousTitre($sousTitre, true);
    }
}
