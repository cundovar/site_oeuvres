<?php

declare(strict_types=1);

namespace App\Api;

use Symfony\Component\HttpFoundation\Request;

/**
 * Pagination commune aux listes de l'API : page et limit, avec valeurs par
 * défaut et bornes du contrat.
 */
final class Pagination
{
    public const PAGE_DEFAUT = 1;
    public const LIMITE_DEFAUT = 20;
    public const LIMITE_MAXIMALE = 100;

    public function __construct(
        public readonly int $page,
        public readonly int $limite,
    ) {
    }

    public static function depuisRequete(Request $requete): self
    {
        return new self(
            self::entier($requete, 'page', self::PAGE_DEFAUT, 1, null),
            self::entier($requete, 'limit', self::LIMITE_DEFAUT, 1, self::LIMITE_MAXIMALE),
        );
    }

    public function premierResultat(): int
    {
        return ($this->page - 1) * $this->limite;
    }

    /**
     * @param list<mixed> $items
     *
     * @return array{items: list<mixed>, pagination: array{page: int, limit: int, total: int, pages: int}}
     */
    public function corps(array $items, int $total): array
    {
        return [
            'items' => $items,
            'pagination' => [
                'page' => $this->page,
                'limit' => $this->limite,
                'total' => $total,
                'pages' => (int) ceil($total / $this->limite),
            ],
        ];
    }

    private static function entier(Request $requete, string $nom, int $defaut, int $minimum, ?int $maximum): int
    {
        $valeur = $requete->query->get($nom);
        if ($valeur === null || $valeur === '') {
            return $defaut;
        }

        if (!is_string($valeur) || !preg_match('/^-?\d+$/', $valeur)) {
            throw new RequeteInvalide(sprintf('Le paramètre « %s » doit être un entier.', $nom));
        }

        $entier = (int) $valeur;
        if ($entier < $minimum || ($maximum !== null && $entier > $maximum)) {
            throw new RequeteInvalide(sprintf('Le paramètre « %s » est hors bornes.', $nom));
        }

        return $entier;
    }
}
