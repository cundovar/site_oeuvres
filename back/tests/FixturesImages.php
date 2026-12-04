<?php

declare(strict_types=1);

namespace App\Tests;

/**
 * Images de test construites en mémoire, porteuses de métadonnées. Aucun
 * fichier du dépôt n'est utilisé et aucune donnée réelle n'y figure.
 */
final class FixturesImages
{
    /**
     * Insère un segment APP1 « Exif » après le marqueur de début d'image.
     */
    public static function jpegAvecExif(string $charge): string
    {
        $jpeg = ContratApiTestCase::IMAGE_JPEG_MINIMALE;
        $donnees = "Exif\x00\x00" . $charge;
        $segment = "\xFF\xE1" . pack('n', strlen($donnees) + 2) . $donnees;

        return substr($jpeg, 0, 2) . $segment . substr($jpeg, 2);
    }

    /**
     * Insère un bloc tEXt avant le bloc final IEND.
     */
    public static function pngAvecTexte(string $cle, string $valeur): string
    {
        $png = (string) base64_decode(ContratApiTestCase::IMAGE_PNG_MINIMALE_BASE64, true);
        $position = strrpos($png, 'IEND');
        if ($position === false) {
            throw new \LogicException('PNG de test invalide.');
        }

        return substr($png, 0, $position - 4)
            . self::blocPng('tEXt', $cle . "\x00" . $valeur)
            . substr($png, $position - 4);
    }

    /**
     * WebP au format étendu : VP8X déclarant des métadonnées EXIF, une charge
     * d'image opaque et un bloc EXIF. Suffisant pour éprouver le nettoyage au
     * niveau du conteneur, qui ne décode pas l'image.
     */
    public static function webpAvecExif(string $charge): string
    {
        $vp8x = self::blocRiff('VP8X', chr(0b0000_1000) . "\x00\x00\x00" . "\x00\x00\x00" . "\x00\x00\x00");
        $image = self::blocRiff('VP8L', "\x2F\x00\x00\x00\x00");
        $exif = self::blocRiff('EXIF', $charge);
        $blocs = $vp8x . $image . $exif;

        return 'RIFF' . pack('V', 4 + strlen($blocs)) . 'WEBP' . $blocs;
    }

    public static function drapeauxVp8x(string $webp): int
    {
        $position = strpos($webp, 'VP8X');
        if ($position === false) {
            throw new \LogicException('WebP sans bloc VP8X.');
        }

        return ord($webp[$position + 8]);
    }

    private static function blocPng(string $type, string $donnees): string
    {
        return pack('N', strlen($donnees)) . $type . $donnees . pack('N', crc32($type . $donnees));
    }

    private static function blocRiff(string $type, string $donnees): string
    {
        return $type . pack('V', strlen($donnees)) . $donnees . (strlen($donnees) % 2 === 1 ? "\x00" : '');
    }
}
