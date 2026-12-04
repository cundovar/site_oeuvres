<?php

declare(strict_types=1);

namespace App\Service;

use App\Api\ConflitRessource;
use App\Api\ErreurValidation;
use App\Api\Pagination;
use App\Api\RessourceIntrouvable;
use App\Entity\Media;
use App\Repository\FilmRepository;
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
        private readonly FilmRepository $films,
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
        $media = $this->rangerSelonLeType($fichier);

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
     * Supprime le média et son fichier. Refusé tant qu'une œuvre ou un film le
     * référence, œuvres en corbeille comprises : la réponse nomme les contenus
     * en cause.
     */
    public function supprimer(Media $media): void
    {
        $utilisations = array_filter([
            'oeuvres' => $this->oeuvres->slugsUtilisantLeMedia($media),
            'films' => $this->films->slugsUtilisantLeMedia($media),
        ]);

        if ($utilisations !== []) {
            throw new ConflitRessource($this->messageConflit($utilisations), $utilisations);
        }

        $this->entityManager->remove($media);
        $this->entityManager->flush();
        $this->stockage->supprimerFichier($media);
    }

    /**
     * Le type est déterminé par le contenu réel du fichier, pas par son nom.
     */
    private function rangerSelonLeType(UploadedFile $fichier): Media
    {
        $mimeType = (string) $fichier->getMimeType();

        if (array_key_exists($mimeType, StockageMedias::TYPES_VIDEO)) {
            return $this->stockage->deposerVideo($fichier);
        }

        if (array_key_exists($mimeType, StockageMedias::TYPES_IMAGE)) {
            return $this->stockage->deposerImage($fichier);
        }

        throw new ErreurValidation(['fichier' => [sprintf(
            'Seules les images %s et les vidéos %s sont acceptées.',
            implode(', ', array_map(strtoupper(...), StockageMedias::TYPES_IMAGE)),
            implode(', ', array_map(strtoupper(...), StockageMedias::TYPES_VIDEO)),
        )]]);
    }

    /**
     * @param array<string, list<string>> $utilisations
     */
    private function messageConflit(array $utilisations): string
    {
        $parties = [];
        foreach ($utilisations as $type => $slugs) {
            $nombre = count($slugs);
            $parties[] = $type === 'films'
                ? sprintf('%d film%s', $nombre, $nombre > 1 ? 's' : '')
                : sprintf('%d œuvre%s', $nombre, $nombre > 1 ? 's' : '');
        }

        return sprintf('Ce média est utilisé par %s ; détachez-le avant de le supprimer.', implode(' et ', $parties));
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
