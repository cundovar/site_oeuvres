<?php

declare(strict_types=1);

namespace App\Service;

/**
 * Retire les métadonnées des images déposées : EXIF, XMP, IPTC, commentaires et
 * horodatages. Une photographie prise au téléphone porte souvent les
 * coordonnées GPS du lieu de prise de vue ; elles ne doivent pas se retrouver
 * dans un fichier servi publiquement.
 *
 * Le profil de couleur (ICC) est conservé : le retirer modifierait le rendu des
 * couleurs de l'œuvre. Le travail se fait au niveau des conteneurs de fichiers,
 * sans décoder ni réencoder l'image, donc sans perte de qualité et sans
 * dépendance à une extension de traitement d'images.
 */
final class NettoyeurMetadonnees
{
    /**
     * Segments JPEG portant des métadonnées : APP1 (EXIF et XMP), APP13
     * (IPTC/Photoshop) et le commentaire. APP0 (JFIF) et APP2 (ICC) restent.
     */
    private const SEGMENTS_JPEG_RETIRES = [0xE1, 0xED, 0xFE];

    /**
     * Blocs PNG auxiliaires porteurs de métadonnées ou d'horodatage. Les blocs
     * de couleur (iCCP, gAMA, cHRM, sRGB) et d'image sont conservés.
     */
    private const BLOCS_PNG_RETIRES = ['tEXt', 'zTXt', 'iTXt', 'eXIf', 'tIME'];

    /** Blocs WebP porteurs de métadonnées, et bits correspondants de VP8X. */
    private const BLOCS_WEBP_RETIRES = ['EXIF' => 0b0000_1000, 'XMP ' => 0b0000_0100];

    /**
     * Renvoie le contenu débarrassé de ses métadonnées. Si le format n'est pas
     * reconnu ou si la structure est inattendue, le contenu est renvoyé tel
     * quel : le nettoyage ne doit jamais corrompre un fichier déjà validé.
     */
    public function nettoyer(string $contenu, string $mimeType): string
    {
        return match ($mimeType) {
            'image/jpeg' => $this->nettoyerJpeg($contenu),
            'image/png' => $this->nettoyerPng($contenu),
            'image/webp' => $this->nettoyerWebp($contenu),
            default => $contenu,
        };
    }

    private function nettoyerJpeg(string $contenu): string
    {
        if (!str_starts_with($contenu, "\xFF\xD8")) {
            return $contenu;
        }

        $sortie = "\xFF\xD8";
        $position = 2;
        $longueurTotale = strlen($contenu);

        while ($position + 4 <= $longueurTotale) {
            if ($contenu[$position] !== "\xFF") {
                return $contenu;
            }

            $marqueur = ord($contenu[$position + 1]);

            // Début de l'image compressée : le reste est recopié tel quel.
            if ($marqueur === 0xDA) {
                return $sortie . substr($contenu, $position);
            }

            // Marqueurs sans charge utile.
            if ($marqueur === 0x01 || ($marqueur >= 0xD0 && $marqueur <= 0xD9)) {
                $sortie .= substr($contenu, $position, 2);
                $position += 2;

                continue;
            }

            $longueur = unpack('n', substr($contenu, $position + 2, 2))[1] ?? 0;
            if ($longueur < 2 || $position + 2 + $longueur > $longueurTotale) {
                return $contenu;
            }

            if (!in_array($marqueur, self::SEGMENTS_JPEG_RETIRES, true)) {
                $sortie .= substr($contenu, $position, 2 + $longueur);
            }

            $position += 2 + $longueur;
        }

        return $sortie === "\xFF\xD8" ? $contenu : $sortie . substr($contenu, $position);
    }

    private function nettoyerPng(string $contenu): string
    {
        $signature = "\x89PNG\r\n\x1A\n";
        if (!str_starts_with($contenu, $signature)) {
            return $contenu;
        }

        $sortie = $signature;
        $position = strlen($signature);
        $longueurTotale = strlen($contenu);

        while ($position + 8 <= $longueurTotale) {
            $longueur = unpack('N', substr($contenu, $position, 4))[1] ?? 0;
            $type = substr($contenu, $position + 4, 4);
            $taillePaquet = 12 + $longueur;

            if ($position + $taillePaquet > $longueurTotale) {
                return $contenu;
            }

            if (!in_array($type, self::BLOCS_PNG_RETIRES, true)) {
                $sortie .= substr($contenu, $position, $taillePaquet);
            }

            $position += $taillePaquet;

            if ($type === 'IEND') {
                return $sortie;
            }
        }

        return $contenu;
    }

    private function nettoyerWebp(string $contenu): string
    {
        if (!str_starts_with($contenu, 'RIFF') || substr($contenu, 8, 4) !== 'WEBP') {
            return $contenu;
        }

        $longueurTotale = strlen($contenu);
        $blocs = '';
        $position = 12;
        $drapeauxARetirer = 0;

        while ($position + 8 <= $longueurTotale) {
            $type = substr($contenu, $position, 4);
            $longueur = unpack('V', substr($contenu, $position + 4, 4))[1] ?? 0;
            // Les blocs RIFF sont alignés sur un nombre pair d'octets.
            $taillePaquet = 8 + $longueur + ($longueur % 2);

            if ($position + 8 + $longueur > $longueurTotale) {
                return $contenu;
            }

            if (array_key_exists($type, self::BLOCS_WEBP_RETIRES)) {
                $drapeauxARetirer |= self::BLOCS_WEBP_RETIRES[$type];
            } else {
                $blocs .= substr($contenu, $position, $taillePaquet);
            }

            $position += $taillePaquet;
        }

        if ($drapeauxARetirer === 0) {
            return $contenu;
        }

        $blocs = $this->corrigerDrapeauxVp8x($blocs, $drapeauxARetirer);

        return 'RIFF' . pack('V', 4 + strlen($blocs)) . 'WEBP' . $blocs;
    }

    /**
     * VP8X déclare la présence des métadonnées : les bits correspondants
     * doivent être remis à zéro, sinon un décodeur cherche des blocs absents.
     */
    private function corrigerDrapeauxVp8x(string $blocs, int $drapeauxARetirer): string
    {
        if (substr($blocs, 0, 4) !== 'VP8X' || strlen($blocs) < 13) {
            return $blocs;
        }

        $blocs[8] = chr(ord($blocs[8]) & ~$drapeauxARetirer & 0xFF);

        return $blocs;
    }
}
