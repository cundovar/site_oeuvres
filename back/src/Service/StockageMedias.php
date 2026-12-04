<?php

declare(strict_types=1);

namespace App\Service;

use App\Api\ErreurValidation;
use App\Entity\Media;
use App\Enum\TypeMedia;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\HttpFoundation\File\UploadedFile;

/**
 * Stockage des médias sur le disque, hors de public/ : aucun fichier déposé
 * n'est servi directement par le serveur web. Le chemin interne est engendré
 * côté serveur et ne dérive jamais du nom fourni par le client.
 */
final class StockageMedias
{
    /**
     * Types acceptés et extension interne associée. Le type est déterminé par
     * le contenu réel du fichier, pas par l'en-tête du client ni par son nom.
     *
     * @var array<string, string>
     */
    public const TYPES_IMAGE = [
        'image/jpeg' => 'jpg',
        'image/png' => 'png',
        'image/webp' => 'webp',
    ];

    public function __construct(
        private readonly NettoyeurMetadonnees $nettoyeur,
        #[Autowire('%app.media_dir%')] private readonly string $repertoire,
        #[Autowire('%app.media_max_bytes%')] private readonly int $tailleMaximale,
    ) {
    }

    public function tailleMaximale(): int
    {
        return $this->tailleMaximale;
    }

    /**
     * Valide le fichier déposé, retire ses métadonnées, le range et construit le
     * média correspondant. Le média n'est pas persisté ici. La taille retenue
     * est celle du fichier effectivement stocké, après nettoyage.
     */
    public function deposer(UploadedFile $fichier): Media
    {
        $this->refuserDepotIncomplet($fichier);

        $mimeType = $this->typeAccepte($fichier);
        [$largeur, $hauteur] = $this->dimensions($fichier, $mimeType);

        $contenu = @file_get_contents($fichier->getPathname());
        if ($contenu === false) {
            throw new ErreurValidation(['fichier' => ['Le fichier déposé n’a pas pu être lu.']]);
        }
        $contenu = $this->nettoyeur->nettoyer($contenu, $mimeType);

        $chemin = $this->cheminInterne(self::TYPES_IMAGE[$mimeType]);
        $this->ecrire($chemin, $contenu);

        $media = new Media($chemin, $this->nomOriginalAssaini($fichier), $mimeType, strlen($contenu));
        $media->setType(TypeMedia::Image)
            ->setLargeur($largeur)
            ->setHauteur($hauteur);

        return $media;
    }

    public function chemin(Media $media): string
    {
        return $this->repertoire . '/' . $media->getCheminStockage();
    }

    public function fichierExiste(Media $media): bool
    {
        return is_file($this->chemin($media));
    }

    /**
     * Supprime le fichier du média ; l'absence de fichier n'est pas une erreur,
     * afin qu'un enregistrement orphelin reste supprimable.
     */
    public function supprimerFichier(Media $media): void
    {
        $chemin = $this->chemin($media);
        if (is_file($chemin)) {
            @unlink($chemin);
        }
    }

    /**
     * Nom de fichier lisible utilisé dans les URL publiques. Il est dérivé du
     * nom d'origine mais n'a aucun rôle dans la résolution du fichier.
     */
    public function nomPublic(Media $media): string
    {
        $base = pathinfo($media->getNomOriginal(), PATHINFO_FILENAME);
        $translitere = @iconv('UTF-8', 'ASCII//TRANSLIT', $base);
        $base = strtolower((string) preg_replace('/[^a-zA-Z0-9]+/', '-', $translitere === false ? '' : $translitere));
        $base = trim($base, '-');

        $extension = self::TYPES_IMAGE[$media->getMimeType()] ?? pathinfo($media->getCheminStockage(), PATHINFO_EXTENSION);

        return ($base === '' ? 'media' : mb_substr($base, 0, 80)) . '.' . $extension;
    }

    private function refuserDepotIncomplet(UploadedFile $fichier): void
    {
        if ($fichier->isValid()) {
            if ($fichier->getSize() > $this->tailleMaximale) {
                throw new ErreurValidation(['fichier' => [$this->messageTaille()]]);
            }

            return;
        }

        $depassement = [\UPLOAD_ERR_INI_SIZE, \UPLOAD_ERR_FORM_SIZE];

        throw new ErreurValidation(['fichier' => [
            in_array($fichier->getError(), $depassement, true)
                ? $this->messageTaille()
                : 'Le dépôt du fichier a échoué ; réessayez.',
        ]]);
    }

    private function typeAccepte(UploadedFile $fichier): string
    {
        $mimeType = $fichier->getMimeType();
        if ($mimeType === null || !array_key_exists($mimeType, self::TYPES_IMAGE)) {
            throw new ErreurValidation(['fichier' => [sprintf(
                'Seules les images %s sont acceptées.',
                implode(', ', array_map(strtoupper(...), self::TYPES_IMAGE)),
            )]]);
        }

        return $mimeType;
    }

    /**
     * @return array{int, int}
     */
    private function dimensions(UploadedFile $fichier, string $mimeType): array
    {
        $informations = @getimagesize($fichier->getPathname());
        if ($informations === false || ($informations['mime'] ?? null) !== $mimeType) {
            throw new ErreurValidation(['fichier' => ['Le contenu de ce fichier n’est pas une image exploitable.']]);
        }

        return [(int) $informations[0], (int) $informations[1]];
    }

    private function cheminInterne(string $extension): string
    {
        return sprintf('%s/%s.%s', date('Y/m'), bin2hex(random_bytes(16)), $extension);
    }

    private function ecrire(string $cheminInterne, string $contenu): void
    {
        $destination = $this->repertoire . '/' . dirname($cheminInterne);
        if (!is_dir($destination) && !@mkdir($destination, 0o775, true) && !is_dir($destination)) {
            throw new ErreurValidation(['fichier' => ['Le stockage des médias n’est pas accessible en écriture.']]);
        }

        if (@file_put_contents($this->repertoire . '/' . $cheminInterne, $contenu) !== strlen($contenu)) {
            throw new ErreurValidation(['fichier' => ['Le fichier n’a pas pu être enregistré.']]);
        }
    }

    private function nomOriginalAssaini(UploadedFile $fichier): string
    {
        $nom = basename($fichier->getClientOriginalName());
        $nom = (string) preg_replace('/[\x00-\x1F\x7F]/u', '', $nom);

        return mb_substr(trim($nom) === '' ? 'media' : $nom, 0, 255);
    }

    private function messageTaille(): string
    {
        return sprintf('Le fichier dépasse la taille maximale de %d Mo.', intdiv($this->tailleMaximale, 1024 * 1024));
    }
}
