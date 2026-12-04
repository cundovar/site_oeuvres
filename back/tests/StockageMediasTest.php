<?php

declare(strict_types=1);

namespace App\Tests;

use App\Api\ErreurValidation;
use App\Entity\Media;
use App\Service\NettoyeurMetadonnees;
use App\Service\StockageMedias;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpFoundation\File\UploadedFile;

/**
 * Validation du dépôt au niveau du service, y compris les cas que les requêtes
 * de test ne peuvent pas provoquer : dépassement de taille et échec de dépôt
 * signalé par PHP.
 */
final class StockageMediasTest extends TestCase
{
    private string $racine;
    private string $sources;

    protected function setUp(): void
    {
        $this->racine = sys_get_temp_dir() . '/medias-' . bin2hex(random_bytes(6));
        $this->sources = sys_get_temp_dir() . '/sources-' . bin2hex(random_bytes(6));
        mkdir($this->racine, 0o775, true);
        mkdir($this->sources, 0o775, true);
    }

    protected function tearDown(): void
    {
        foreach ([$this->racine, $this->sources] as $dossier) {
            if (!is_dir($dossier)) {
                continue;
            }
            $entrees = new \RecursiveIteratorIterator(
                new \RecursiveDirectoryIterator($dossier, \FilesystemIterator::SKIP_DOTS),
                \RecursiveIteratorIterator::CHILD_FIRST,
            );
            foreach ($entrees as $entree) {
                $entree->isDir() ? @rmdir($entree->getPathname()) : @unlink($entree->getPathname());
            }
            @rmdir($dossier);
        }
    }

    public function testDepotNominalRangeLeFichierEtRenseigneLesMetadonnees(): void
    {
        $media = $this->stockage()->deposerImage($this->image('Vue d’atelier.jpg'));

        self::assertSame('image/jpeg', $media->getMimeType());
        self::assertSame('Vue d’atelier.jpg', $media->getNomOriginal());
        self::assertSame(1, $media->getLargeur());
        self::assertSame(1, $media->getHauteur());
        self::assertMatchesRegularExpression('#^\d{4}/\d{2}/[0-9a-f]{32}\.jpg$#', $media->getCheminStockage());
        self::assertFileExists($this->racine . '/' . $media->getCheminStockage());
    }

    public function testFichierTropVolumineuxEstRefuse(): void
    {
        $this->attendreErreurFichier(
            fn () => $this->stockage(tailleMaximale: 50)->deposerImage($this->image()),
            'dépasse la taille maximale',
        );
    }

    public function testDepassementSignaleParPhpEstRefuse(): void
    {
        $this->attendreErreurFichier(
            fn () => $this->stockage()->deposerImage($this->image(erreur: \UPLOAD_ERR_INI_SIZE)),
            'dépasse la taille maximale',
        );
    }

    public function testEchecDeDepotEstRefuseSansDetailInterne(): void
    {
        $this->attendreErreurFichier(
            fn () => $this->stockage()->deposerImage($this->image(erreur: \UPLOAD_ERR_PARTIAL)),
            'a échoué',
        );
    }

    public function testTypeNonAccepteEstRefuse(): void
    {
        $fichier = $this->fichier('plan.gif', 'image/gif', 'GIF89a' . str_repeat("\x00", 20));

        $this->attendreErreurFichier(fn () => $this->stockage()->deposerImage($fichier), 'images');
    }

    public function testContenuQuiNestPasUneImageEstRefuse(): void
    {
        $fichier = $this->fichier('piege.jpg', 'image/jpeg', '<?php echo "non"; ?>');

        $this->attendreErreurFichier(fn () => $this->stockage()->deposerImage($fichier), 'image');
        self::assertSame([], glob($this->racine . '/*/*/*') ?: []);
    }

    public function testLesMetadonneesSontRetireesDuFichierStocke(): void
    {
        $avecExif = FixturesImages::jpegAvecExif('48.8566, 2.3522');
        self::assertStringContainsString('48.8566', $avecExif);

        $stockage = $this->stockage();
        $media = $stockage->deposerImage($this->fichier('photo.jpg', 'image/jpeg', $avecExif));

        $stocke = (string) file_get_contents($stockage->chemin($media));
        self::assertStringNotContainsString('48.8566', $stocke);
        self::assertStringNotContainsString('Exif', $stocke);
        self::assertSame(strlen($stocke), (int) $media->getTaille());
        self::assertSame([1, 1], [$media->getLargeur(), $media->getHauteur()]);
    }

    public function testNomPublicEstAssainiEtSansRapportAvecLeStockage(): void
    {
        $stockage = $this->stockage();

        $media = new Media('2026/12/aaaa.jpg', 'Vue d’atelier – été 2026.JPG', 'image/jpeg', 10);
        self::assertSame('vue-d-atelier-ete-2026.jpg', $stockage->nomPublic($media));

        $sansNomUtile = new Media('2026/12/bbbb.png', '///.png', 'image/png', 10);
        self::assertSame('media.png', $stockage->nomPublic($sansNomUtile));
    }

    public function testSuppressionDUnFichierAbsentNestPasUneErreur(): void
    {
        $stockage = $this->stockage();
        $media = $stockage->deposerImage($this->image());
        $stockage->supprimerFichier($media);

        self::assertFalse($stockage->fichierExiste($media));
        $stockage->supprimerFichier($media);
        self::assertFalse($stockage->fichierExiste($media));
    }

    private function stockage(?int $tailleMaximale = null): StockageMedias
    {
        return new StockageMedias(
            new NettoyeurMetadonnees(),
            $this->racine,
            $tailleMaximale ?? 15728640,
            $tailleMaximale ?? 524288000,
            $tailleMaximale ?? 1048576,
        );
    }

    private function attendreErreurFichier(callable $appel, string $fragmentAttendu): void
    {
        try {
            $appel();
            self::fail('Le dépôt aurait dû être refusé.');
        } catch (ErreurValidation $erreur) {
            self::assertArrayHasKey('fichier', $erreur->champs);
            self::assertStringContainsString($fragmentAttendu, $erreur->champs['fichier'][0]);
            self::assertStringNotContainsString($this->racine, $erreur->champs['fichier'][0]);
        }
    }

    private function image(string $nom = 'vue.jpg', ?int $erreur = null): UploadedFile
    {
        return $this->fichier($nom, 'image/jpeg', ContratApiTestCase::IMAGE_JPEG_MINIMALE, $erreur);
    }

    private function fichier(string $nom, string $type, string $contenu, ?int $erreur = null): UploadedFile
    {
        $chemin = $this->sources . '/' . bin2hex(random_bytes(6)) . '-' . $nom;
        file_put_contents($chemin, $contenu);

        return new UploadedFile($chemin, $nom, $type, $erreur, true);
    }
}
