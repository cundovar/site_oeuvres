<?php

declare(strict_types=1);

namespace App\Service;

use App\Api\ErreurValidation;
use App\Entity\Media;
use App\Enum\TypeMedia;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\HttpFoundation\File\Exception\FileException;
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

    /**
     * Formats vidéo acceptés. Aucun transcodage n'étant fait, le fichier doit
     * déjà être lisible par les navigateurs : MP4 (H.264 et AAC).
     *
     * @var array<string, string>
     */
    public const TYPES_VIDEO = ['video/mp4' => 'mp4'];

    public function __construct(
        private readonly NettoyeurMetadonnees $nettoyeur,
        #[Autowire('%app.media_dir%')] private readonly string $repertoire,
        #[Autowire('%app.media_max_bytes%')] private readonly int $tailleMaximale,
        #[Autowire('%app.video_max_bytes%')] private readonly int $tailleMaximaleVideo = 524288000,
        #[Autowire('%app.sous_titre_max_bytes%')] private readonly int $tailleMaximaleSousTitre = 1048576,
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
    public function deposerImage(UploadedFile $fichier): Media
    {
        $this->refuserDepotIncomplet($fichier, $this->tailleMaximale);

        $mimeType = $this->typeAccepte($fichier, self::TYPES_IMAGE, 'Seules les images %s sont acceptées.');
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

    /**
     * Range un fichier vidéo. Il est déplacé sans être lu en mémoire ni
     * réencodé : aucun transcodage n'est effectué, et les métadonnées d'un MP4
     * ne sont donc pas retirées, faute d'outil capable de le faire.
     */
    public function deposerVideo(UploadedFile $fichier): Media
    {
        $this->refuserDepotIncomplet($fichier, $this->tailleMaximaleVideo);

        $mimeType = $this->typeAccepte($fichier, self::TYPES_VIDEO, 'Seules les vidéos %s sont acceptées.');

        $taille = $fichier->getSize();
        if ($taille === false) {
            throw new ErreurValidation(['fichier' => ['La taille du fichier n’a pas pu être déterminée.']]);
        }

        $chemin = $this->cheminInterne(self::TYPES_VIDEO[$mimeType]);
        $this->deplacer($fichier, $chemin);

        $media = new Media($chemin, $this->nomOriginalAssaini($fichier), $mimeType, $taille);
        $media->setType(TypeMedia::Video);

        return $media;
    }

    /**
     * Range un fichier de sous-titres WebVTT et renvoie son chemin interne, sa
     * taille et son nom d'origine assaini.
     *
     * @return array{chemin: string, nomOriginal: string, taille: int}
     */
    public function deposerSousTitre(UploadedFile $fichier): array
    {
        $this->refuserDepotIncomplet($fichier, $this->tailleMaximaleSousTitre);

        $contenu = @file_get_contents($fichier->getPathname());
        if ($contenu === false) {
            throw new ErreurValidation(['fichier' => ['Le fichier déposé n’a pas pu être lu.']]);
        }

        // Le contenu réel décide : un fichier WebVTT commence par « WEBVTT »,
        // éventuellement précédé de la marque d'ordre des octets.
        $entete = ltrim($contenu, "\xEF\xBB\xBF");
        if (!preg_match('/^WEBVTT(\s|$)/', $entete)) {
            throw new ErreurValidation(['fichier' => ['Le fichier doit être au format WebVTT et commencer par « WEBVTT ».']]);
        }

        $chemin = 'sous-titres/' . $this->cheminInterne('vtt');
        $this->ecrire($chemin, $contenu);

        return [
            'chemin' => $chemin,
            'nomOriginal' => $this->nomOriginalAssaini($fichier),
            'taille' => strlen($contenu),
        ];
    }

    public function chemin(Media $media): string
    {
        return $this->repertoire . '/' . $media->getCheminStockage();
    }

    public function cheminAbsolu(string $cheminInterne): string
    {
        return $this->repertoire . '/' . $cheminInterne;
    }

    public function fichierInterneExiste(string $cheminInterne): bool
    {
        return is_file($this->cheminAbsolu($cheminInterne));
    }

    public function supprimerFichierInterne(string $cheminInterne): void
    {
        $chemin = $this->cheminAbsolu($cheminInterne);
        if (is_file($chemin)) {
            @unlink($chemin);
        }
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

        $extension = self::TYPES_IMAGE[$media->getMimeType()]
            ?? self::TYPES_VIDEO[$media->getMimeType()]
            ?? pathinfo($media->getCheminStockage(), PATHINFO_EXTENSION);

        return ($base === '' ? 'media' : mb_substr($base, 0, 80)) . '.' . $extension;
    }

    private function refuserDepotIncomplet(UploadedFile $fichier, int $tailleMaximale): void
    {
        if ($fichier->isValid()) {
            if ($fichier->getSize() > $tailleMaximale) {
                throw new ErreurValidation(['fichier' => [$this->messageTaille($tailleMaximale)]]);
            }

            return;
        }

        $depassement = [\UPLOAD_ERR_INI_SIZE, \UPLOAD_ERR_FORM_SIZE];

        throw new ErreurValidation(['fichier' => [
            in_array($fichier->getError(), $depassement, true)
                ? $this->messageTaille($tailleMaximale)
                : 'Le dépôt du fichier a échoué ; réessayez.',
        ]]);
    }

    /**
     * @param array<string, string> $typesAcceptes
     */
    private function typeAccepte(UploadedFile $fichier, array $typesAcceptes, string $message): string
    {
        $mimeType = $fichier->getMimeType();
        if ($mimeType === null || !array_key_exists($mimeType, $typesAcceptes)) {
            throw new ErreurValidation(['fichier' => [sprintf(
                $message,
                implode(', ', array_map(strtoupper(...), $typesAcceptes)),
            )]]);
        }

        return $mimeType;
    }

    private function deplacer(UploadedFile $fichier, string $cheminInterne): void
    {
        $destination = $this->repertoire . '/' . dirname($cheminInterne);
        if (!is_dir($destination) && !@mkdir($destination, 0o775, true) && !is_dir($destination)) {
            throw new ErreurValidation(['fichier' => ['Le stockage des médias n’est pas accessible en écriture.']]);
        }

        try {
            $fichier->move($destination, basename($cheminInterne));
        } catch (FileException) {
            throw new ErreurValidation(['fichier' => ['Le fichier n’a pas pu être enregistré.']]);
        }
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

    private function messageTaille(int $tailleMaximale): string
    {
        return sprintf('Le fichier dépasse la taille maximale de %d Mo.', intdiv($tailleMaximale, 1024 * 1024));
    }
}
