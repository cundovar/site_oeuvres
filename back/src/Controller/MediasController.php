<?php

declare(strict_types=1);

namespace App\Controller;

use App\Api\RessourceIntrouvable;
use App\Entity\Media;
use App\Repository\FilmRepository;
use App\Repository\OeuvreRepository;
use App\Service\ServiceFichiersMedias;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Attribute\AsController;
use Symfony\Component\Routing\Attribute\Route;

#[AsController]
final class MediasController extends AbstractController
{
    /**
     * Sert publiquement le fichier d'un média qui illustre au moins une œuvre
     * publique. Le nom de fichier de l'URL est lisible mais indifférent : seul
     * l'identifiant résout le média, et le chemin de stockage n'est jamais
     * déductible de l'URL. Un média rattaché uniquement à un brouillon ou à une
     * œuvre en corbeille répond 404, comme l'œuvre elle-même. Une affiche ou une
     * vidéo de film publié est servie de la même façon.
     */
    #[Route(
        '/medias/{id}/{nomFichier}',
        name: 'medias_fichier',
        requirements: ['id' => '\d+', 'nomFichier' => '[^/]+'],
        methods: ['GET'],
    )]
    public function fichier(
        int $id,
        EntityManagerInterface $entityManager,
        OeuvreRepository $oeuvres,
        FilmRepository $films,
        ServiceFichiersMedias $fichiers,
    ): Response {
        $media = $entityManager->find(Media::class, $id);
        $public = $media !== null
            && ($oeuvres->mediaIllustreUneOeuvrePublique($media) || $films->mediaAppartientAUnFilmPublie($media));
        if (!$public) {
            throw new RessourceIntrouvable();
        }

        return $fichiers->reponse($media, true);
    }
}
