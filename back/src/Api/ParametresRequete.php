<?php

declare(strict_types=1);

namespace App\Api;

use App\Enum\StatutPublication;
use Symfony\Component\HttpFoundation\Request;

/**
 * Lecture des paramètres d'entrée HTTP du contrat : corps JSON et filtres de
 * liste. Les valeurs invalides déclenchent une erreur 400.
 */
final class ParametresRequete
{
    /**
     * Décode le corps JSON de la requête ; corps absent ou vide signifie
     * « aucune donnée fournie ».
     *
     * @return array<string, mixed>
     */
    public static function corps(Request $requete): array
    {
        $contenu = (string) $requete->getContent();
        if (trim($contenu) === '') {
            return [];
        }

        try {
            $donnees = json_decode($contenu, true, 512, JSON_THROW_ON_ERROR);
        } catch (\JsonException) {
            throw new RequeteInvalide('Le corps de la requête n’est pas du JSON valide.');
        }

        if (!is_array($donnees)) {
            throw new RequeteInvalide('Le corps de la requête doit être un objet JSON.');
        }

        return $donnees;
    }

    public static function texte(Request $requete, string $nom): ?string
    {
        $valeur = $requete->query->get($nom);
        if ($valeur === null || $valeur === '') {
            return null;
        }

        if (!is_string($valeur)) {
            throw new RequeteInvalide(sprintf('Le paramètre « %s » doit être une chaîne de caractères.', $nom));
        }

        return $valeur;
    }

    public static function entier(Request $requete, string $nom): ?int
    {
        $valeur = $requete->query->get($nom);
        if ($valeur === null || $valeur === '') {
            return null;
        }

        if (!is_string($valeur) || !preg_match('/^-?\d+$/', $valeur)) {
            throw new RequeteInvalide(sprintf('Le paramètre « %s » doit être un entier.', $nom));
        }

        return (int) $valeur;
    }

    public static function booleen(Request $requete, string $nom): ?bool
    {
        $valeur = $requete->query->get($nom);
        if ($valeur === null || $valeur === '') {
            return null;
        }

        if ($valeur === 'true') {
            return true;
        }

        if ($valeur === 'false') {
            return false;
        }

        throw new RequeteInvalide(sprintf('Le paramètre « %s » doit être « true » ou « false ».', $nom));
    }

    public static function statut(Request $requete, string $nom): ?StatutPublication
    {
        $valeur = self::texte($requete, $nom);
        if ($valeur === null) {
            return null;
        }

        return StatutPublication::tryFrom($valeur)
            ?? throw new RequeteInvalide(sprintf('Le paramètre « %s » est invalide.', $nom));
    }
}
