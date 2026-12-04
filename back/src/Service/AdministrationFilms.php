<?php

declare(strict_types=1);

namespace App\Service;

use App\Api\ConflitRessource;
use App\Api\ErreurValidation;
use App\Api\Pagination;
use App\Api\RessourceIntrouvable;
use App\Entity\Film;
use App\Entity\Media;
use App\Entity\SousTitre;
use App\Enum\Langue;
use App\Enum\StatutPublication;
use App\Repository\FilmRepository;
use Doctrine\DBAL\Exception\UniqueConstraintViolationException;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\HttpFoundation\File\UploadedFile;

/**
 * Cas d'usage d'administration des films : création, modification partielle,
 * publication, mise à la une unique, suppression et pistes de sous-titres.
 * Les films n'ont pas de corbeille : leur suppression est définitive.
 */
final class AdministrationFilms
{
    public function __construct(
        private readonly EntityManagerInterface $entityManager,
        private readonly FilmRepository $films,
        private readonly ValidateurPublication $validateur,
        private readonly StockageMedias $stockage,
    ) {
    }

    public function trouver(int $id): Film
    {
        $film = $this->entityManager->find(Film::class, $id);
        if ($film === null) {
            throw new RessourceIntrouvable();
        }

        return $film;
    }

    /**
     * @return array{0: list<Film>, 1: int}
     */
    public function lister(Pagination $pagination, ?StatutPublication $statut = null, ?string $q = null): array
    {
        return $this->films->pageAdmin($pagination, $statut, $q);
    }

    /**
     * @param array<string, mixed> $donnees
     */
    public function creer(array $donnees): Film
    {
        $erreurs = [];
        foreach (['slug', 'titreFr'] as $champ) {
            if (!array_key_exists($champ, $donnees)) {
                $erreurs[$champ] = ['Ce champ est requis.'];
            }
        }

        $film = new Film('', '');
        $this->ecrire($film, $donnees, $erreurs);

        if ($erreurs !== []) {
            throw new ErreurValidation($erreurs);
        }

        $this->entityManager->persist($film);

        return $this->enregistrer($film, null);
    }

    /**
     * @param array<string, mixed> $donnees
     */
    public function modifier(Film $film, array $donnees): Film
    {
        $erreurs = [];
        $this->ecrire($film, $donnees, $erreurs);

        if ($erreurs !== []) {
            throw new ErreurValidation($erreurs);
        }

        return $this->enregistrer($film, $film->getId());
    }

    public function publier(Film $film): Film
    {
        $erreurs = $this->validateur->erreursFilm($film);
        if ($erreurs !== []) {
            throw new ErreurValidation($erreurs);
        }

        $film->setStatut(StatutPublication::Publie);
        $this->entityManager->flush();

        return $film;
    }

    public function depublier(Film $film): Film
    {
        $film->setStatut(StatutPublication::Brouillon);
        $this->entityManager->flush();

        return $film;
    }

    /**
     * Supprime le film, ses pistes de sous-titres et leurs fichiers. Les médias
     * d'affiche et de vidéo sont conservés : ils appartiennent à la
     * médiathèque.
     */
    public function supprimer(Film $film): void
    {
        $chemins = array_map(
            static fn (SousTitre $sousTitre): string => $sousTitre->getCheminStockage(),
            $film->getSousTitres()->toArray(),
        );

        $this->entityManager->remove($film);
        $this->entityManager->flush();

        foreach ($chemins as $chemin) {
            $this->stockage->supprimerFichierInterne($chemin);
        }
    }

    /**
     * Dépose une piste de sous-titres pour une langue, en remplaçant celle qui
     * existait éventuellement.
     */
    public function deposerSousTitre(Film $film, Langue $langue, UploadedFile $fichier): SousTitre
    {
        $depot = $this->stockage->deposerSousTitre($fichier);

        $existant = $film->getSousTitre($langue);
        $cheminRemplace = $existant?->getCheminStockage();

        if ($existant !== null) {
            $existant->setCheminStockage($depot['chemin'])
                ->setNomOriginal($depot['nomOriginal'])
                ->setTaille($depot['taille']);
            $sousTitre = $existant;
        } else {
            $sousTitre = new SousTitre($langue, $depot['chemin'], $depot['nomOriginal'], $depot['taille']);
            $film->addSousTitre($sousTitre);
            $this->entityManager->persist($sousTitre);
        }

        try {
            $this->entityManager->flush();
        } catch (\Throwable $erreur) {
            $this->stockage->supprimerFichierInterne($depot['chemin']);

            throw $erreur;
        }

        if ($cheminRemplace !== null && $cheminRemplace !== $depot['chemin']) {
            $this->stockage->supprimerFichierInterne($cheminRemplace);
        }

        return $sousTitre;
    }

    public function supprimerSousTitre(Film $film, Langue $langue): void
    {
        $sousTitre = $film->getSousTitre($langue);
        if ($sousTitre === null) {
            throw new RessourceIntrouvable();
        }

        $chemin = $sousTitre->getCheminStockage();
        $film->removeSousTitre($sousTitre);
        $this->entityManager->flush();
        $this->stockage->supprimerFichierInterne($chemin);
    }

    /**
     * @param array<string, mixed> $donnees
     * @param array<string, list<string>> $erreurs
     */
    private function ecrire(Film $film, array $donnees, array &$erreurs): void
    {
        if (array_key_exists('slug', $donnees)) {
            $slug = $donnees['slug'];
            if (!is_string($slug) || !ValidateurPublication::slugValide($slug)) {
                $erreurs['slug'] = ['Le slug doit être composé de lettres minuscules, de chiffres et de tirets, sans espaces.'];
            } else {
                $film->setSlug($slug);
            }
        }
        if (array_key_exists('titreFr', $donnees)) {
            $titre = $donnees['titreFr'];
            if (!is_string($titre) || trim($titre) === '') {
                $erreurs['titreFr'] = ['Ce champ est requis.'];
            } elseif (mb_strlen($titre) > 200) {
                $erreurs['titreFr'] = ['Ce champ doit contenir au plus 200 caractères.'];
            } else {
                $film->setTitreFr(trim($titre));
            }
        }

        $this->ecrireTextesOptionnels($film, $donnees, $erreurs);
        $this->ecrireEntiers($film, $donnees, $erreurs);
        $this->ecrireMedias($film, $donnees, $erreurs);
        $this->ecrireVisibilite($film, $donnees, $erreurs);
    }

    /**
     * @param array<string, mixed> $donnees
     * @param array<string, list<string>> $erreurs
     */
    private function ecrireTextesOptionnels(Film $film, array $donnees, array &$erreurs): void
    {
        $champs = [
            'titreEn' => 200,
            'synopsisFr' => null,
            'synopsisEn' => null,
            'creditsFr' => null,
            'creditsEn' => null,
        ];

        foreach ($champs as $champ => $longueur) {
            if (!array_key_exists($champ, $donnees)) {
                continue;
            }

            $valeur = $donnees[$champ];
            if ($valeur === null) {
                $film->{'set' . ucfirst($champ)}(null);
            } elseif (!is_string($valeur)) {
                $erreurs[$champ] = ['Cette valeur doit être une chaîne de caractères.'];
            } elseif ($longueur !== null && mb_strlen($valeur) > $longueur) {
                $erreurs[$champ] = [sprintf('Ce champ doit contenir au plus %d caractères.', $longueur)];
            } else {
                $film->{'set' . ucfirst($champ)}($valeur);
            }
        }
    }

    /**
     * @param array<string, mixed> $donnees
     * @param array<string, list<string>> $erreurs
     */
    private function ecrireEntiers(Film $film, array $donnees, array &$erreurs): void
    {
        if (array_key_exists('annee', $donnees)) {
            $annee = $donnees['annee'];
            if ($annee === null) {
                $film->setAnnee(null);
            } elseif (is_int($annee)) {
                $film->setAnnee($annee);
            } else {
                $erreurs['annee'] = ['Cette valeur doit être un entier.'];
            }
        }

        if (array_key_exists('dureeSecondes', $donnees)) {
            $duree = $donnees['dureeSecondes'];
            if ($duree === null) {
                $film->setDureeSecondes(null);
            } elseif (is_int($duree) && $duree > 0) {
                $film->setDureeSecondes($duree);
            } else {
                $erreurs['dureeSecondes'] = ['La durée doit être un nombre de secondes strictement positif.'];
            }
        }

        if (array_key_exists('ordreIndex', $donnees)) {
            $ordre = $donnees['ordreIndex'];
            if (is_int($ordre)) {
                $film->setOrdreIndex($ordre);
            } else {
                $erreurs['ordreIndex'] = ['Cette valeur doit être un entier.'];
            }
        }
    }

    /**
     * @param array<string, mixed> $donnees
     * @param array<string, list<string>> $erreurs
     */
    private function ecrireMedias(Film $film, array $donnees, array &$erreurs): void
    {
        foreach (['afficheId' => 'setAffiche', 'videoId' => 'setVideo'] as $champ => $methode) {
            if (!array_key_exists($champ, $donnees)) {
                continue;
            }

            $id = $donnees[$champ];
            if ($id === null) {
                $film->$methode(null);

                continue;
            }

            if (!is_int($id)) {
                $erreurs[$champ] = ['Le média indiqué est inconnu.'];

                continue;
            }

            $media = $this->entityManager->find(Media::class, $id);
            if ($media === null) {
                $erreurs[$champ] = ['Le média indiqué est inconnu.'];

                continue;
            }

            try {
                $film->$methode($media);
            } catch (\InvalidArgumentException $erreur) {
                $erreurs[$champ] = [$erreur->getMessage()];
            }
        }
    }

    /**
     * @param array<string, mixed> $donnees
     * @param array<string, list<string>> $erreurs
     */
    private function ecrireVisibilite(Film $film, array $donnees, array &$erreurs): void
    {
        if (array_key_exists('visibleIndex', $donnees)) {
            $visible = $donnees['visibleIndex'];
            if (is_bool($visible)) {
                $film->setVisibleIndex($visible);
            } else {
                $erreurs['visibleIndex'] = ['Cette valeur doit être un booléen.'];
            }
        }

        if (array_key_exists('miseEnAvant', $donnees)) {
            $enAvant = $donnees['miseEnAvant'];
            if (!is_bool($enAvant)) {
                $erreurs['miseEnAvant'] = ['Cette valeur doit être un booléen.'];
            } elseif ($enAvant) {
                $this->mettreEnAvant($film);
            } else {
                $film->setMiseEnAvant(false);
            }
        }
    }

    /**
     * Un seul film à la une : le précédent est retiré dans la même transaction,
     * l'unicité étant garantie par un index en base.
     */
    private function mettreEnAvant(Film $film): void
    {
        foreach ($this->films->findBy(['miseEnAvant' => true]) as $precedent) {
            if ($precedent !== $film) {
                $precedent->setMiseEnAvant(false);
            }
        }

        $film->setMiseEnAvant(true);
    }

    private function enregistrer(Film $film, ?int $idIgnore): Film
    {
        if ($this->films->slugPris($film->getSlug(), $idIgnore)) {
            throw new ConflitRessource('Un slug identique existe déjà.');
        }

        try {
            $this->entityManager->flush();
        } catch (UniqueConstraintViolationException) {
            throw new ConflitRessource('Un slug identique existe déjà.');
        }

        return $film;
    }
}
