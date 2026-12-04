<?php

declare(strict_types=1);

namespace App\Controller;

use App\Api\Pagination;
use App\Api\ParametresRequete;
use App\Api\RessourceIntrouvable;
use App\Repository\OeuvreRepository;
use App\Service\RepresentationsApi;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpKernel\Attribute\AsController;
use Symfony\Component\Routing\Attribute\Route;

#[AsController]
final class OeuvresController extends AbstractController
{
    public function __construct(private readonly RepresentationsApi $representations)
    {
    }

    #[Route('/api/oeuvres', name: 'api_oeuvres_index', methods: ['GET'])]
    public function index(Request $requete, OeuvreRepository $oeuvres): JsonResponse
    {
        $pagination = Pagination::depuisRequete($requete);
        [$items, $total] = $oeuvres->pagePublique(
            $pagination,
            ParametresRequete::texte($requete, 'serie'),
            ParametresRequete::entier($requete, 'categorie'),
            ParametresRequete::entier($requete, 'annee'),
            ParametresRequete::texte($requete, 'q'),
        );

        return new JsonResponse($pagination->corps($this->representations->oeuvresPubliques($items), $total));
    }

    #[Route('/api/oeuvres/{slug}', name: 'api_oeuvres_detail', methods: ['GET'])]
    public function detail(string $slug, OeuvreRepository $oeuvres): JsonResponse
    {
        $oeuvre = $oeuvres->trouverParSlugPublique($slug);
        if ($oeuvre === null) {
            throw new RessourceIntrouvable();
        }

        return new JsonResponse($this->representations->oeuvrePublique($oeuvre));
    }
}
