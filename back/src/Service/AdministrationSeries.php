<?php

declare(strict_types=1);

namespace App\Service;

use App\Api\ConflitRessource;
use App\Api\ErreurValidation;
use App\Api\Pagination;
use App\Api\RessourceIntrouvable;
use App\Entity\Oeuvre;
use App\Entity\Serie;
use App\Enum\StatutPublication;
use App\Repository\SerieRepository;
use Doctrine\DBAL\Exception\UniqueConstraintViolationException;
use Doctrine\ORM\EntityManagerInterface;

/**
 * Cas d'usage d'administration des séries : création, modification partielle,
 * publication, dépublication et suppression.
 */
final class AdministrationSeries
{
    public function __construct(
        private readonly EntityManagerInterface $entityManager,
        private readonly SerieRepository $series,
        private readonly ValidateurPublication $validateur,
    ) {
    }

    public function trouver(int $id): Serie
    {
        $serie = $this->entityManager->find(Serie::class, $id);
        if ($serie === null) {
            throw new RessourceIntrouvable();
        }

        return $serie;
    }

    /**
     * Liste paginée. Ordre métier : ordreIndex croissant puis identifiant.
     *
     * @return array{0: list<Serie>, 1: int}
     */
    public function lister(Pagination $pagination): array
    {
        return $this->series->pageAdmin($pagination);
    }

    public function creer(array $donnees): Serie
    {
        $erreurs = [];
        foreach (['slug', 'titreFr'] as $champ) {
            if (!array_key_exists($champ, $donnees)) {
                $erreurs[$champ] = ['Ce champ est requis.'];
            }
        }

        $serie = new Serie('', '');
        $this->ecrire($serie, $donnees, $erreurs);

        if ($erreurs !== []) {
            throw new ErreurValidation($erreurs);
        }

        $this->entityManager->persist($serie);

        return $this->enregistrer($serie, null);
    }

    /**
     * @param array<string, mixed> $donnees
     */
    public function modifier(Serie $serie, array $donnees): Serie
    {
        $erreurs = [];
        $this->ecrire($serie, $donnees, $erreurs);

        if ($erreurs !== []) {
            throw new ErreurValidation($erreurs);
        }

        return $this->enregistrer($serie, $serie->getId());
    }

    public function publier(Serie $serie): Serie
    {
        $erreurs = $this->validateur->erreursSerie($serie);
        if ($erreurs !== []) {
            throw new ErreurValidation($erreurs);
        }

        $serie->setStatut(StatutPublication::Publie);
        $this->entityManager->flush();

        return $serie;
    }

    public function depublier(Serie $serie): Serie
    {
        $serie->setStatut(StatutPublication::Brouillon);
        $this->entityManager->flush();

        return $serie;
    }

    public function supprimer(Serie $serie): void
    {
        $this->entityManager->remove($serie);
        $this->entityManager->flush();
    }

    /**
     * Écrit les champs fournis et accumule les erreurs de validation.
     *
     * @param array<string, mixed> $donnees
     * @param array<string, list<string>> $erreurs
     */
    private function ecrire(Serie $serie, array $donnees, array &$erreurs): void
    {
        if (array_key_exists('slug', $donnees)) {
            $slug = $donnees['slug'];
            if (!is_string($slug) || !ValidateurPublication::slugValide($slug)) {
                $erreurs['slug'] = ['Le slug doit être composé de lettres minuscules, de chiffres et de tirets, sans espaces.'];
            } else {
                $serie->setSlug($slug);
            }
        }
        if (array_key_exists('titreFr', $donnees)) {
            $titre = $donnees['titreFr'];
            if (!is_string($titre) || trim($titre) === '') {
                $erreurs['titreFr'] = ['Ce champ est requis.'];
            } elseif (mb_strlen($titre) > 200) {
                $erreurs['titreFr'] = ['Ce champ doit contenir au plus 200 caractères.'];
            } else {
                $serie->setTitreFr(trim($titre));
            }
        }

        $this->appliquerTextesOptionnels($serie, $donnees, $erreurs, [
            'titreEn' => 200, 'introductionFr' => null, 'introductionEn' => null,
            'procedeFr' => 255, 'procedeEn' => 255, 'tirageFr' => 255,
            'tirageEn' => 255, 'expositionFr' => 255, 'expositionEn' => 255,
        ]);

        if (array_key_exists('visibleIndex', $donnees)) {
            $visible = $donnees['visibleIndex'];
            if (is_bool($visible)) {
                $serie->setVisibleIndex($visible);
            } else {
                $erreurs['visibleIndex'] = ['Cette valeur doit être un booléen.'];
            }
        }
        if (array_key_exists('ordreIndex', $donnees)) {
            $ordre = $donnees['ordreIndex'];
            if (is_int($ordre)) {
                $serie->setOrdreIndex($ordre);
            } else {
                $erreurs['ordreIndex'] = ['Cette valeur doit être un entier.'];
            }
        }
        if (array_key_exists('pieceMaitresseId', $donnees)) {
            $this->ecrirePieceMaitresse($serie, $donnees['pieceMaitresseId'], $erreurs);
        }
    }

    /**
     * @param array<string, list<string>> $erreurs
     */
    private function ecrirePieceMaitresse(Serie $serie, mixed $id, array &$erreurs): void
    {
        if ($id === null) {
            $serie->setPieceMaitresse(null);

            return;
        }

        if (!is_int($id)) {
            $erreurs['pieceMaitresseId'] = ['L’œuvre indiquée est inconnue.'];

            return;
        }

        $oeuvre = $this->entityManager->find(Oeuvre::class, $id);
        if ($oeuvre === null) {
            $erreurs['pieceMaitresseId'] = ['L’œuvre indiquée est inconnue.'];

            return;
        }

        try {
            $serie->setPieceMaitresse($oeuvre);
        } catch (\InvalidArgumentException) {
            $erreurs['pieceMaitresseId'] = ['La pièce maîtresse doit appartenir à la série.'];
        }
    }

    private function enregistrer(Serie $serie, ?int $idIgnore): Serie
    {
        if ($this->series->slugPris($serie->getSlug(), $idIgnore)) {
            throw new ConflitRessource('Un slug identique existe déjà.');
        }

        try {
            $this->entityManager->flush();
        } catch (UniqueConstraintViolationException) {
            throw new ConflitRessource('Un slug identique existe déjà.');
        }

        return $serie;
    }

    /**
     * Applique les textes facultatifs fournis : null efface le champ, une
     * valeur refusée est signalée sans être écrite sur l'entité.
     *
     * @param array<string, mixed> $donnees
     * @param array<string, list<string>> $erreurs
     * @param array<string, ?int> $champs nom du champ => longueur maximale
     */
    private function appliquerTextesOptionnels(Serie $serie, array $donnees, array &$erreurs, array $champs): void
    {
        foreach ($champs as $champ => $longueur) {
            if (!array_key_exists($champ, $donnees)) {
                continue;
            }

            if ($donnees[$champ] === null) {
                $serie->{'set' . ucfirst($champ)}(null);

                continue;
            }

            $valeur = $this->texteOptionnel($donnees, $champ, $longueur, $erreurs);
            if ($valeur !== null) {
                $serie->{'set' . ucfirst($champ)}($valeur);
            }
        }
    }

    /**
     * @param array<string, mixed> $donnees
     * @param array<string, list<string>> $erreurs
     */
    private function texteOptionnel(array $donnees, string $champ, ?int $longueurMax, array &$erreurs): ?string
    {
        $valeur = $donnees[$champ];
        if (!is_string($valeur)) {
            $erreurs[$champ] = ['Cette valeur doit être une chaîne de caractères.'];

            return null;
        }

        if ($longueurMax !== null && mb_strlen($valeur) > $longueurMax) {
            $erreurs[$champ] = [sprintf('Ce champ doit contenir au plus %d caractères.', $longueurMax)];

            return null;
        }

        return $valeur;
    }
}
