<?php

declare(strict_types=1);

namespace App\Controller;

use App\Api\Pagination;
use App\Api\RessourceIntrouvable;
use App\Entity\Serie;
use App\Repository\OeuvreRepository;
use App\Repository\SerieRepository;
use App\Service\RepresentationsApi;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpKernel\Attribute\AsController;
use Symfony\Component\Routing\Attribute\Route;

#[AsController]
final class SeriesController extends AbstractController
{
    public function __construct(private readonly RepresentationsApi $representations)
    {
    }

    #[Route('/api/series', name: 'api_series_index', methods: ['GET'])]
    public function index(Request $requete, SerieRepository $series, OeuvreRepository $oeuvres): JsonResponse
    {
        $pagination = Pagination::depuisRequete($requete);
        [$items, $total] = $series->pagePublique($pagination);

        $agregats = $oeuvres->agregatsParSerie(array_map(
            static fn (Serie $serie): ?int => $serie->getId(),
            $items,
        ));

        $corps = array_map(fn (Serie $serie): array => $this->representations->seriePublique(
            $serie,
            $agregats[$serie->getId()]['debut'] ?? null,
            $agregats[$serie->getId()]['fin'] ?? null,
            $agregats[$serie->getId()]['nombre'] ?? 0,
        ), $items);

        return new JsonResponse($pagination->corps($corps, $total));
    }

    #[Route('/api/series/{slug}', name: 'api_series_detail', methods: ['GET'])]
    public function detail(string $slug, SerieRepository $series, OeuvreRepository $oeuvres): JsonResponse
    {
        $serie = $series->trouverParSlugPublique($slug);
        if ($serie === null) {
            throw new RessourceIntrouvable();
        }

        return new JsonResponse($this->representations->seriePubliqueDetail($serie, $oeuvres->oeuvresPubliques($serie)));
    }
}
