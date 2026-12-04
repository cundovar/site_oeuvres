<?php

declare(strict_types=1);

namespace App\Service;

use App\Api\ConflitRessource;
use App\Api\ErreurValidation;
use App\Api\Pagination;
use App\Api\RessourceIntrouvable;
use App\Entity\Categorie;
use App\Entity\Media;
use App\Entity\Oeuvre;
use App\Entity\Serie;
use App\Enum\StatutPublication;
use App\Enum\TypeMedia;
use App\Repository\OeuvreRepository;
use Doctrine\DBAL\Exception\UniqueConstraintViolationException;
use Doctrine\ORM\EntityManagerInterface;

/**
 * Cas d'usage d'administration des œuvres : création, modification partielle,
 * publication, dépublication, corbeille et restauration.
 */
final class AdministrationOeuvres
{
    public function __construct(
        private readonly EntityManagerInterface $entityManager,
        private readonly OeuvreRepository $oeuvres,
        private readonly GestionOeuvre $gestionOeuvre,
        private readonly ValidateurPublication $validateur,
    ) {
    }

    public function trouver(int $id): Oeuvre
    {
        $oeuvre = $this->entityManager->find(Oeuvre::class, $id);
        if ($oeuvre === null) {
            throw new RessourceIntrouvable();
        }

        return $oeuvre;
    }

    /**
     * Liste paginée avec les filtres du contrat ; hors corbeille par défaut.
     *
     * @return array{0: list<Oeuvre>, 1: int}
     */
    public function lister(
        Pagination $pagination,
        ?StatutPublication $statut = null,
        ?int $serieId = null,
        ?int $categorieId = null,
        ?int $annee = null,
        ?string $q = null,
        bool $corbeille = false,
    ): array {
        return $this->oeuvres->pageAdmin($pagination, $statut, $serieId, $categorieId, $annee, $q, $corbeille);
    }

    public function creer(array $donnees): Oeuvre
    {
        $erreurs = [];
        foreach (['slug', 'titreFr'] as $champ) {
            if (!array_key_exists($champ, $donnees)) {
                $erreurs[$champ] = ['Ce champ est requis.'];
            }
        }

        $oeuvre = new Oeuvre('', '');
        $this->ecrire($oeuvre, $donnees, $erreurs);

        if ($erreurs !== []) {
            throw new ErreurValidation($erreurs);
        }

        $this->entityManager->persist($oeuvre);

        return $this->enregistrer($oeuvre, null);
    }

    /**
     * @param array<string, mixed> $donnees
     */
    public function modifier(Oeuvre $oeuvre, array $donnees): Oeuvre
    {
        $erreurs = [];
        $this->ecrire($oeuvre, $donnees, $erreurs);

        if ($erreurs !== []) {
            throw new ErreurValidation($erreurs);
        }

        return $this->enregistrer($oeuvre, $oeuvre->getId());
    }

    public function publier(Oeuvre $oeuvre): Oeuvre
    {
        $erreurs = $this->validateur->erreursOeuvre($oeuvre);
        if ($oeuvre->getDeletedAt() !== null) {
            $erreurs['corbeille'] = ['Une œuvre dans la corbeille ne peut pas être publiée.'];
        }
        if ($erreurs !== []) {
            throw new ErreurValidation($erreurs);
        }

        $oeuvre->setStatut(StatutPublication::Publie);
        $this->entityManager->flush();

        return $oeuvre;
    }

    public function depublier(Oeuvre $oeuvre): Oeuvre
    {
        $oeuvre->setStatut(StatutPublication::Brouillon);
        $this->entityManager->flush();

        return $oeuvre;
    }

    public function mettreALaCorbeille(Oeuvre $oeuvre): void
    {
        if ($oeuvre->getDeletedAt() === null) {
            $oeuvre->mettreALaCorbeille();
            $this->entityManager->flush();
        }
    }

    public function restaurer(Oeuvre $oeuvre): void
    {
        if ($oeuvre->getDeletedAt() !== null) {
            $oeuvre->restaurer();
            $this->entityManager->flush();
        }
    }

    /**
     * Écrit les champs fournis (sémantique PATCH : absent = inchangé, null =
     * effacement, tableau = remplacement) et accumule les erreurs de validation.
     *
     * @param array<string, mixed> $donnees
     * @param array<string, list<string>> $erreurs
     */
    private function ecrire(Oeuvre $oeuvre, array $donnees, array &$erreurs): void
    {
        $this->ecrireTextes($oeuvre, $donnees, $erreurs);
        $this->ecrireRelations($oeuvre, $donnees, $erreurs);
        $this->ecrireVisibilite($oeuvre, $donnees, $erreurs);
        $this->ecrireFicheTechnique($oeuvre, $donnees, $erreurs);
        $this->ecrireCommerce($oeuvre, $donnees, $erreurs);
        $this->ecrireSeo($oeuvre, $donnees, $erreurs);
    }

    /**
     * @param array<string, mixed> $donnees
     * @param array<string, list<string>> $erreurs
     */
    private function ecrireTextes(Oeuvre $oeuvre, array $donnees, array &$erreurs): void
    {
        if (array_key_exists('slug', $donnees)) {
            $slug = $donnees['slug'];
            if (!is_string($slug) || !ValidateurPublication::slugValide($slug)) {
                $erreurs['slug'] = ['Le slug doit être composé de lettres minuscules, de chiffres et de tirets, sans espaces.'];
            } else {
                $oeuvre->setSlug($slug);
            }
        }
        if (array_key_exists('titreFr', $donnees)) {
            $titre = $this->texteRequis($donnees, 'titreFr', 200, $erreurs);
            if ($titre !== null) {
                $oeuvre->setTitreFr(trim($titre));
            }
        }
        $this->appliquerTextesOptionnels(
            $oeuvre,
            $donnees,
            $erreurs,
            ['titreEn' => 200, 'presentationFr' => null, 'presentationEn' => null],
        );
        if (array_key_exists('annee', $donnees)) {
            $annee = $donnees['annee'];
            if ($annee === null) {
                $oeuvre->setAnnee(null);
            } elseif (is_int($annee)) {
                $oeuvre->setAnnee($annee);
            } else {
                $erreurs['annee'] = ['Cette valeur doit être un entier.'];
            }
        }
    }

    /**
     * @param array<string, mixed> $donnees
     * @param array<string, list<string>> $erreurs
     */
    private function ecrireRelations(Oeuvre $oeuvre, array $donnees, array &$erreurs): void
    {
        if (array_key_exists('serieId', $donnees)) {
            $id = $donnees['serieId'];
            if ($id === null) {
                $oeuvre->setSerie(null);
            } elseif (is_int($id)) {
                $serie = $this->entityManager->find(Serie::class, $id);
                if ($serie === null) {
                    $erreurs['serieId'] = ['La série indiquée est inconnue.'];
                } else {
                    $oeuvre->setSerie($serie);
                }
            } else {
                $erreurs['serieId'] = ['La série indiquée est inconnue.'];
            }
        }

        if (array_key_exists('categorieIds', $donnees)) {
            $ids = $donnees['categorieIds'];
            if ($ids === null) {
                $this->remplacerCategories($oeuvre, []);
            } elseif (is_array($ids)) {
                $categories = [];
                foreach (array_values(array_unique($ids)) as $id) {
                    if (!is_int($id)) {
                        $erreurs['categorieIds'] = ['Les catégories doivent être désignées par des identifiants.'];
                        $categories = [];
                        break;
                    }
                    $categorie = $this->entityManager->find(Categorie::class, $id);
                    if ($categorie === null) {
                        $erreurs['categorieIds'] = ['Une des catégories indiquées est inconnue.'];
                        $categories = [];
                        break;
                    }
                    $categories[] = $categorie;
                }
                if (!isset($erreurs['categorieIds'])) {
                    $this->remplacerCategories($oeuvre, $categories);
                }
            } else {
                $erreurs['categorieIds'] = ['Fournissez une liste d’identifiants de catégories.'];
            }
        }

        if (array_key_exists('mediaId', $donnees)) {
            $id = $donnees['mediaId'];
            if ($id === null) {
                $oeuvre->setMedia(null);
            } elseif (is_int($id)) {
                $media = $this->entityManager->find(Media::class, $id);
                if ($media === null) {
                    $erreurs['mediaId'] = ['Le média indiqué est inconnu.'];
                } elseif ($media->getType() !== TypeMedia::Image) {
                    $erreurs['mediaId'] = ['Le média d’une œuvre doit être une image.'];
                } else {
                    $oeuvre->setMedia($media);
                }
            } else {
                $erreurs['mediaId'] = ['Le média indiqué est inconnu.'];
            }
        }
    }

    /**
     * @param array<string, mixed> $donnees
     * @param array<string, list<string>> $erreurs
     */
    private function ecrireVisibilite(Oeuvre $oeuvre, array $donnees, array &$erreurs): void
    {
        if (array_key_exists('visibleIndex', $donnees)) {
            $visible = $donnees['visibleIndex'];
            if (is_bool($visible)) {
                $oeuvre->setVisibleIndex($visible);
            } else {
                $erreurs['visibleIndex'] = ['Cette valeur doit être un booléen.'];
            }
        }
        if (array_key_exists('miseEnAvant', $donnees)) {
            $enAvant = $donnees['miseEnAvant'];
            if (is_bool($enAvant)) {
                if ($enAvant) {
                    $this->gestionOeuvre->mettreEnAvant($oeuvre);
                } else {
                    $oeuvre->setMiseEnAvant(false);
                }
            } else {
                $erreurs['miseEnAvant'] = ['Cette valeur doit être un booléen.'];
            }
        }
        foreach (['ordreIndex' => 'setOrdreIndex', 'ordreSerie' => 'setOrdreSerie'] as $champ => $methode) {
            if (array_key_exists($champ, $donnees)) {
                $ordre = $donnees[$champ];
                if (is_int($ordre)) {
                    $oeuvre->$methode($ordre);
                } else {
                    $erreurs[$champ] = ['Cette valeur doit être un entier.'];
                }
            }
        }
    }

    /**
     * @param array<string, mixed> $donnees
     * @param array<string, list<string>> $erreurs
     */
    private function ecrireFicheTechnique(Oeuvre $oeuvre, array $donnees, array &$erreurs): void
    {
        $this->appliquerTextesOptionnels($oeuvre, $donnees, $erreurs, [
            'procedeFr' => 255, 'procedeEn' => 255, 'iterations' => 255,
            'tirageFr' => 255, 'tirageEn' => 255, 'format' => 255, 'edition' => 255,
        ]);
    }

    /**
     * @param array<string, mixed> $donnees
     * @param array<string, list<string>> $erreurs
     */
    private function ecrireCommerce(Oeuvre $oeuvre, array $donnees, array &$erreurs): void
    {
        if (array_key_exists('prixSurDemande', $donnees)) {
            $surDemande = $donnees['prixSurDemande'];
            if (is_bool($surDemande)) {
                $oeuvre->setPrixSurDemande($surDemande);
            } else {
                $erreurs['prixSurDemande'] = ['Cette valeur doit être un booléen.'];
            }
        }
        if (array_key_exists('prix', $donnees)) {
            $prix = $donnees['prix'];
            if ($prix === null) {
                $oeuvre->setPrix(null);
            } elseif (is_string($prix) && preg_match('/^(?:0|[1-9]\d{0,7})(?:\.\d{1,2})?$/', $prix) === 1) {
                $oeuvre->setPrix($prix);
            } else {
                $erreurs['prix'] = ['Le prix doit être un montant décimal avec deux décimales au plus.'];
            }
        }
        foreach (['nombreTotal' => 'setNombreTotal', 'nombreRestant' => 'setNombreRestant'] as $champ => $methode) {
            if (array_key_exists($champ, $donnees)) {
                $nombre = $donnees[$champ];
                if ($nombre === null) {
                    $oeuvre->$methode(null);
                } elseif (is_int($nombre) && $nombre >= 0) {
                    $oeuvre->$methode($nombre);
                } else {
                    $erreurs[$champ] = ['Cette valeur doit être un entier positif ou nul.'];
                }
            }
        }
    }

    /**
     * @param array<string, mixed> $donnees
     * @param array<string, list<string>> $erreurs
     */
    private function ecrireSeo(Oeuvre $oeuvre, array $donnees, array &$erreurs): void
    {
        $this->appliquerTextesOptionnels($oeuvre, $donnees, $erreurs, [
            'seoTitreFr' => 255, 'seoTitreEn' => 255,
            'seoDescriptionFr' => 500, 'seoDescriptionEn' => 500,
        ]);
    }

    /**
     * @param list<Categorie> $categories
     */
    private function remplacerCategories(Oeuvre $oeuvre, array $categories): void
    {
        foreach ($oeuvre->getCategories()->toArray() as $categorie) {
            $oeuvre->removeCategorie($categorie);
        }
        foreach ($categories as $categorie) {
            $oeuvre->addCategorie($categorie);
        }
    }

    private function enregistrer(Oeuvre $oeuvre, ?int $idIgnore): Oeuvre
    {
        if ($this->oeuvres->slugPris($oeuvre->getSlug(), $idIgnore)) {
            throw new ConflitRessource('Un slug identique existe déjà.');
        }

        try {
            $this->entityManager->flush();
        } catch (UniqueConstraintViolationException) {
            throw new ConflitRessource('Un slug identique existe déjà.');
        }

        return $oeuvre;
    }

    /**
     * @param array<string, mixed> $donnees
     * @param array<string, list<string>> $erreurs
     */
    private function texteRequis(array $donnees, string $champ, ?int $longueurMax, array &$erreurs): ?string
    {
        $valeur = $donnees[$champ];
        if (!is_string($valeur) || trim($valeur) === '') {
            $erreurs[$champ] = ['Ce champ est requis.'];

            return null;
        }

        return $this->limiterLongueur($valeur, $champ, $longueurMax, $erreurs);
    }

    /**
     * Applique les textes facultatifs fournis : null efface le champ, une
     * valeur refusée est signalée sans être écrite sur l'entité.
     *
     * @param array<string, mixed> $donnees
     * @param array<string, list<string>> $erreurs
     * @param array<string, ?int> $champs nom du champ => longueur maximale
     */
    private function appliquerTextesOptionnels(Oeuvre $oeuvre, array $donnees, array &$erreurs, array $champs): void
    {
        foreach ($champs as $champ => $longueur) {
            if (!array_key_exists($champ, $donnees)) {
                continue;
            }

            if ($donnees[$champ] === null) {
                $oeuvre->{'set' . ucfirst($champ)}(null);

                continue;
            }

            $valeur = $this->texteOptionnel($donnees, $champ, $longueur, $erreurs);
            if ($valeur !== null) {
                $oeuvre->{'set' . ucfirst($champ)}($valeur);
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

        return $this->limiterLongueur($valeur, $champ, $longueurMax, $erreurs);
    }

    /**
     * @param array<string, list<string>> $erreurs
     */
    private function limiterLongueur(string $valeur, string $champ, ?int $longueurMax, array &$erreurs): ?string
    {
        if ($longueurMax !== null && mb_strlen($valeur) > $longueurMax) {
            $erreurs[$champ] = [sprintf('Ce champ doit contenir au plus %d caractères.', $longueurMax)];

            return null;
        }

        return $valeur;
    }
}
