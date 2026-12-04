<?php

declare(strict_types=1);

namespace App\Service;

use App\Api\ErreurValidation;
use App\Api\Pagination;
use App\Api\RessourceIntrouvable;
use App\Entity\Categorie;
use App\Repository\CategorieRepository;
use Doctrine\ORM\EntityManagerInterface;

/**
 * Cas d'usage d'administration des catégories : création, modification
 * partielle et suppression (les œuvres sont conservées).
 */
final class AdministrationCategories
{
    public function __construct(
        private readonly EntityManagerInterface $entityManager,
        private readonly CategorieRepository $categories,
    ) {
    }

    public function trouver(int $id): Categorie
    {
        $categorie = $this->entityManager->find(Categorie::class, $id);
        if ($categorie === null) {
            throw new RessourceIntrouvable();
        }

        return $categorie;
    }

    /**
     * Liste paginée. Ordre métier : nom français croissant puis identifiant.
     *
     * @return array{0: list<Categorie>, 1: int}
     */
    public function lister(Pagination $pagination): array
    {
        return $this->categories->pageAdmin($pagination);
    }

    public function creer(array $donnees): Categorie
    {
        $erreurs = [];
        if (!array_key_exists('nomFr', $donnees)) {
            $erreurs['nomFr'] = ['Ce champ est requis.'];
        }

        $categorie = new Categorie('');
        $this->ecrire($categorie, $donnees, $erreurs);

        if ($erreurs !== []) {
            throw new ErreurValidation($erreurs);
        }

        $this->entityManager->persist($categorie);
        $this->entityManager->flush();

        return $categorie;
    }

    /**
     * @param array<string, mixed> $donnees
     */
    public function modifier(Categorie $categorie, array $donnees): Categorie
    {
        $erreurs = [];
        $this->ecrire($categorie, $donnees, $erreurs);

        if ($erreurs !== []) {
            throw new ErreurValidation($erreurs);
        }

        $this->entityManager->flush();

        return $categorie;
    }

    public function supprimer(Categorie $categorie): void
    {
        $this->entityManager->remove($categorie);
        $this->entityManager->flush();
    }

    /**
     * Écrit les champs fournis et accumule les erreurs de validation.
     *
     * @param array<string, mixed> $donnees
     * @param array<string, list<string>> $erreurs
     */
    private function ecrire(Categorie $categorie, array $donnees, array &$erreurs): void
    {
        if (array_key_exists('nomFr', $donnees)) {
            $nom = $donnees['nomFr'];
            if (!is_string($nom) || trim($nom) === '') {
                $erreurs['nomFr'] = ['Ce champ est requis.'];
            } elseif (mb_strlen($nom) > 150) {
                $erreurs['nomFr'] = ['Ce champ doit contenir au plus 150 caractères.'];
            } else {
                $categorie->setNomFr(trim($nom));
            }
        }
        if (array_key_exists('nomEn', $donnees)) {
            $nom = $donnees['nomEn'];
            if ($nom === null) {
                $categorie->setNomEn(null);
            } elseif (is_string($nom) && mb_strlen($nom) <= 150) {
                $categorie->setNomEn($nom);
            } else {
                $erreurs['nomEn'] = ['Ce champ doit être une chaîne de caractères d’au plus 150 caractères.'];
            }
        }
        if (array_key_exists('dansFiltres', $donnees)) {
            $dansFiltres = $donnees['dansFiltres'];
            if (is_bool($dansFiltres)) {
                $categorie->setDansFiltres($dansFiltres);
            } else {
                $erreurs['dansFiltres'] = ['Cette valeur doit être un booléen.'];
            }
        }
    }
}
