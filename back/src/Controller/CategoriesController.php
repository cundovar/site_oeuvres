<?php

declare(strict_types=1);

namespace App\Controller;

use App\Api\Pagination;
use App\Entity\Categorie;
use App\Repository\CategorieRepository;
use App\Repository\OeuvreRepository;
use App\Service\RepresentationsApi;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpKernel\Attribute\AsController;
use Symfony\Component\Routing\Attribute\Route;

#[AsController]
final class CategoriesController extends AbstractController
{
    public function __construct(private readonly RepresentationsApi $representations)
    {
    }

    #[Route('/api/categories', name: 'api_categories_index', methods: ['GET'])]
    public function index(Request $requete, CategorieRepository $categories, OeuvreRepository $oeuvres): JsonResponse
    {
        $pagination = Pagination::depuisRequete($requete);
        [$items, $total] = $categories->pagePublique($pagination);

        $nombres = $oeuvres->nombresParCategorie(array_map(
            static fn (Categorie $categorie): ?int => $categorie->getId(),
            $items,
        ));

        $corps = array_map(fn (Categorie $categorie): array => $this->representations->categoriePublique(
            $categorie,
            $nombres[$categorie->getId()] ?? 0,
        ), $items);

        return new JsonResponse($pagination->corps($corps, $total));
    }
}
