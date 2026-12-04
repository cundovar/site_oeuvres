<?php

declare(strict_types=1);

namespace App\Service;

use App\Api\ConflitRessource;
use App\Api\ErreurValidation;
use App\Api\Pagination;
use App\Api\RessourceIntrouvable;
use App\Entity\Media;
use App\Repository\MediaRepository;
use App\Repository\OeuvreRepository;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\HttpFoundation\File\UploadedFile;

/**
 * Cas d'usage d'administration des médias : dépôt, textes alternatifs et
 * suppression. Un média encore utilisé par une œuvre n'est pas supprimable.
 */
final class AdministrationMedias
{
    public function __construct(
        private readonly EntityManagerInterface $entityManager,
        private readonly MediaRepository $medias,
        private readonly OeuvreRepository $oeuvres,
        private readonly StockageMedias $stockage,
    ) {
    }

    public function trouver(int $id): Media
    {
        $media = $this->entityManager->find(Media::class, $id);
        if ($media === null) {
            throw new RessourceIntrouvable();
        }

        return $media;
    }

    /**
     * @return array{0: list<Media>, 1: int}
     */
    public function lister(Pagination $pagination): array
    {
        return $this->medias->pageAdmin($pagination);
    }

    /**
     * Dépose un fichier et enregistre le média. Si l'enregistrement échoue, le
     * fichier déjà rangé est retiré pour ne pas laisser d'orphelin.
     *
     * @param array<string, mixed> $donnees textes alternatifs facultatifs
     */
    public function deposer(UploadedFile $fichier, array $donnees): Media
    {
        $media = $this->stockage->deposer($fichier);

        $erreurs = [];
        $this->ecrireTextesAlternatifs($media, $donnees, $erreurs);
        if ($erreurs !== []) {
            $this->stockage->supprimerFichier($media);

            throw new ErreurValidation($erreurs);
        }

        try {
            $this->entityManager->persist($media);
            $this->entityManager->flush();
        } catch (\Throwable $erreur) {
            $this->stockage->supprimerFichier($media);

            throw $erreur;
        }

        return $media;
    }

    /**
     * @param array<string, mixed> $donnees
     */
    public function modifier(Media $media, array $donnees): Media
    {
        $erreurs = [];
        $this->ecrireTextesAlternatifs($media, $donnees, $erreurs);
        if ($erreurs !== []) {
            throw new ErreurValidation($erreurs);
        }

        $this->entityManager->flush();

        return $media;
    }

    /**
     * Supprime le média et son fichier. Refusé tant qu'une œuvre le référence,
     * y compris une œuvre en corbeille : la réponse nomme les œuvres en cause.
     */
    public function supprimer(Media $media): void
    {
        $nombre = $this->oeuvres->nombreUtilisationsDuMedia($media);
        if ($nombre > 0) {
            throw new ConflitRessource(
                sprintf('Ce média illustre %d œuvre%s ; détachez-le avant de le supprimer.', $nombre, $nombre > 1 ? 's' : ''),
                ['oeuvres' => $this->oeuvres->slugsUtilisantLeMedia($media)],
            );
        }

        $this->entityManager->remove($media);
        $this->entityManager->flush();
        $this->stockage->supprimerFichier($media);
    }

    /**
     * @param array<string, mixed> $donnees
     * @param array<string, list<string>> $erreurs
     */
    private function ecrireTextesAlternatifs(Media $media, array $donnees, array &$erreurs): void
    {
        foreach (['altFr' => 'setAltFr', 'altEn' => 'setAltEn'] as $champ => $methode) {
            if (!array_key_exists($champ, $donnees)) {
                continue;
            }

            $valeur = $donnees[$champ];
            if ($valeur === null) {
                $media->$methode(null);
            } elseif (is_string($valeur) && mb_strlen($valeur) <= 255) {
                $media->$methode(trim($valeur) === '' ? null : trim($valeur));
            } else {
                $erreurs[$champ] = ['Ce champ doit être une chaîne de caractères d’au plus 255 caractères.'];
            }
        }
    }
}
