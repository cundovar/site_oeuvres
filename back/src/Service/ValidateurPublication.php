<?php

declare(strict_types=1);

namespace App\Service;

use App\Entity\Oeuvre;
use App\Entity\Serie;
use App\Repository\OeuvreRepository;

/**
 * Règles de publication du contrat : ce qui est requis pour passer une œuvre
 * ou une série au statut « publié ».
 */
final class ValidateurPublication
{
    public function __construct(private readonly OeuvreRepository $oeuvres)
    {
    }

    /**
     * @return array<string, list<string>>
     */
    public function erreursOeuvre(Oeuvre $oeuvre): array
    {
        $erreurs = [];
        if (trim($oeuvre->getTitreFr()) === '') {
            $erreurs['titreFr'] = ['Un titre français est requis pour publier.'];
        }
        if (!self::slugValide($oeuvre->getSlug())) {
            $erreurs['slug'] = ['Un slug valide est requis pour publier.'];
        }

        $media = $oeuvre->getMedia();
        $altFr = $media?->getAltFr();
        if ($media === null || trim((string) $altFr) === '') {
            $erreurs['mediaId'] = ['Une image associée avec un texte alternatif français est requise pour publier.'];
        }

        return $erreurs;
    }

    /**
     * @return array<string, list<string>>
     */
    public function erreursSerie(Serie $serie): array
    {
        $erreurs = [];
        if (trim($serie->getTitreFr()) === '') {
            $erreurs['titreFr'] = ['Un titre français est requis pour publier.'];
        }
        if (!self::slugValide($serie->getSlug())) {
            $erreurs['slug'] = ['Un slug valide est requis pour publier.'];
        }
        if ($this->oeuvres->nombrePubliques($serie) === 0) {
            $erreurs['oeuvres'] = ['La série doit contenir au moins une œuvre publique pour être publiée.'];
        }

        return $erreurs;
    }

    public static function slugValide(string $slug): bool
    {
        return (bool) preg_match('#^[a-z0-9]+(?:-[a-z0-9]+)*$#', $slug)
            && mb_strlen($slug) <= 180;
    }
}
