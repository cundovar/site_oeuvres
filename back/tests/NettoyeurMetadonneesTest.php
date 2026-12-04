<?php

declare(strict_types=1);

namespace App\Tests;

use App\Service\NettoyeurMetadonnees;
use PHPUnit\Framework\TestCase;

/**
 * Retrait des métadonnées par format. Le contenu de l'image doit rester
 * décodable et inchangé ; seules les métadonnées disparaissent.
 */
final class NettoyeurMetadonneesTest extends TestCase
{
    private NettoyeurMetadonnees $nettoyeur;

    protected function setUp(): void
    {
        $this->nettoyeur = new NettoyeurMetadonnees();
    }

    public function testJpegPerdSonExifEtResteDecodable(): void
    {
        $avant = FixturesImages::jpegAvecExif('GPS 48.8566, 2.3522 — appareil de test');

        $apres = $this->nettoyeur->nettoyer($avant, 'image/jpeg');

        self::assertStringNotContainsString('48.8566', $apres);
        self::assertStringNotContainsString('Exif', $apres);
        self::assertLessThan(strlen($avant), strlen($apres));
        self::assertSame(ContratApiTestCase::IMAGE_JPEG_MINIMALE, $apres);
        self::assertIsArray($this->mesurer($apres));
    }

    public function testJpegSansMetadonneesEstInchange(): void
    {
        $image = ContratApiTestCase::IMAGE_JPEG_MINIMALE;

        self::assertSame($image, $this->nettoyeur->nettoyer($image, 'image/jpeg'));
    }

    public function testJpegConserveLeProfilDeCouleur(): void
    {
        $avecExif = FixturesImages::jpegAvecExif('secret');
        $charge = 'ICC_PROFILE';
        $icc = "\xFF\xE2" . pack('n', 2 + strlen($charge)) . $charge;
        $avant = substr($avecExif, 0, 2) . $icc . substr($avecExif, 2);

        $apres = $this->nettoyeur->nettoyer($avant, 'image/jpeg');

        self::assertStringContainsString('ICC_PROFILE', $apres);
        self::assertStringNotContainsString('secret', $apres);
        self::assertStringNotContainsString('Exif', $apres);
    }

    public function testPngPerdSesBlocsDeTexteEtResteDecodable(): void
    {
        $avant = FixturesImages::pngAvecTexte('Comment', 'Atelier, 12 rue de test');

        $apres = $this->nettoyeur->nettoyer($avant, 'image/png');

        self::assertStringNotContainsString('rue de test', $apres);
        self::assertStringNotContainsString('tEXt', $apres);
        self::assertSame(base64_decode(ContratApiTestCase::IMAGE_PNG_MINIMALE_BASE64, true), $apres);

        $mesure = $this->mesurer($apres);
        self::assertSame([1, 1], [$mesure[0], $mesure[1]]);
    }

    public function testWebpPerdSonExifEtLeDrapeauCorrespondant(): void
    {
        $avant = FixturesImages::webpAvecExif('GPS 48.8566');
        self::assertSame(0b0000_1000, FixturesImages::drapeauxVp8x($avant));

        $apres = $this->nettoyeur->nettoyer($avant, 'image/webp');

        self::assertStringNotContainsString('48.8566', $apres);
        self::assertStringNotContainsString('EXIF', $apres);
        self::assertSame(0, FixturesImages::drapeauxVp8x($apres));
        self::assertStringContainsString('VP8L', $apres);
        self::assertSame(strlen($apres) - 8, unpack('V', substr($apres, 4, 4))[1]);
    }

    public function testContenuInattenduEstRenvoyeTelQuel(): void
    {
        foreach ([
            ['pas une image', 'image/jpeg'],
            ["\xFF\xD8tronque", 'image/jpeg'],
            ['pas un png', 'image/png'],
            ['RIFFxxxxPASWEBP', 'image/webp'],
            ['contenu', 'application/octet-stream'],
        ] as [$contenu, $mimeType]) {
            self::assertSame($contenu, $this->nettoyeur->nettoyer($contenu, $mimeType));
        }
    }

    /**
     * @return array<int|string, mixed>
     */
    private function mesurer(string $contenu): array
    {
        $chemin = tempnam(sys_get_temp_dir(), 'img');
        self::assertIsString($chemin);
        file_put_contents($chemin, $contenu);
        $mesure = getimagesize($chemin);
        unlink($chemin);
        self::assertIsArray($mesure);

        return $mesure;
    }
}
