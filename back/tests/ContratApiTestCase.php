<?php

declare(strict_types=1);

namespace App\Tests;

use App\Entity\Administrateur;
use App\Entity\Categorie;
use App\Entity\Media;
use App\Entity\Oeuvre;
use App\Entity\Serie;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Console\Application;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\Console\Input\ArrayInput;
use Symfony\Component\Console\Output\NullOutput;
use Symfony\Component\HttpFoundation\File\UploadedFile;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;

/**
 * Socle commun aux tests du contrat API : base de test migrée, nettoyage par
 * test, session administrateur et aides de requêtes JSON.
 */
abstract class ContratApiTestCase extends WebTestCase
{
    /**
     * Image JPEG valide de 1 × 1 pixel, pour éprouver le dépôt sans dépendre
     * d'un fichier du dépôt.
     */
    public const IMAGE_JPEG_MINIMALE = "\xFF\xD8\xFF\xE0\x00\x10JFIF\x00\x01\x01\x00\x00\x01\x00\x01\x00\x00"
        . "\xFF\xDB\x00C\x00\x03\x02\x02\x03\x02\x02\x03\x03\x03\x03\x04\x03\x03\x04\x05\x08\x05\x05"
        . "\x04\x04\x05\x0A\x07\x07\x06\x08\x0C\x0A\x0C\x0C\x0B\x0A\x0B\x0B\x0D\x0E\x12\x10\x0D\x0E"
        . "\x11\x0E\x0B\x0B\x10\x16\x10\x11\x13\x14\x15\x15\x15\x0C\x0F\x17\x18\x16\x14\x18\x12\x14"
        . "\x15\x14\xFF\xC9\x00\x0B\x08\x00\x01\x00\x01\x01\x01\x11\x00\xFF\xCC\x00\x06\x00\x10\x10"
        . "\x05\xFF\xDA\x00\x08\x01\x01\x00\x00\x3F\x00\xD2\xCF\x20\xFF\xD9";

    /** Image PNG valide de 1 × 1 pixel. */
    public const IMAGE_PNG_MINIMALE_BASE64 = 'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mP8z8DwHwAFAAH/q842iQAAAABJRU5ErkJggg==';

    private ?string $dossierTemporaire = null;

    protected function setUp(): void
    {
        self::ensureKernelShutdown();
        $client = static::createClient();
        $client->disableReboot();
    }

    public static function setUpBeforeClass(): void
    {
        self::bootKernel();
        $application = new Application(self::$kernel);
        $application->setAutoExit(false);
        $application->run(
            new ArrayInput(['command' => 'doctrine:database:create', '--if-not-exists' => true]),
            new NullOutput()
        );
        $application->run(
            new ArrayInput(['command' => 'doctrine:migrations:migrate', '--no-interaction' => true]),
            new NullOutput()
        );
        self::ensureKernelShutdown();
    }

    protected function tearDown(): void
    {
        self::ensureKernelShutdown();
        $client = static::createClient();
        $client->disableReboot();
        $em = self::getContainer()->get(EntityManagerInterface::class);
        foreach ([
            'App\Entity\SousTitre',
            'App\Entity\Film',
            'App\Entity\Serie',
            'App\Entity\Oeuvre',
            'App\Entity\Categorie',
            'App\Entity\Media',
            'App\Entity\Administrateur',
        ] as $entite) {
            $em->createQuery(sprintf('DELETE FROM %s e', $entite))->execute();
        }
        $em->clear();
        self::getContainer()->get('cache.app')->clear();
        self::getContainer()->get('cache.rate_limiter')->clear();
        $this->viderStockageMedias();
        self::ensureKernelShutdown();
        $this->supprimerDossierTemporaire();
        parent::tearDown();
    }

    protected function em(): EntityManagerInterface
    {
        return self::getContainer()->get(EntityManagerInterface::class);
    }

    protected function client(): KernelBrowser
    {
        return static::getClient();
    }

    protected function creerCompte(string $email, ?string $motDePasse): void
    {
        $em = $this->em();
        $administrateur = new Administrateur($email);
        if ($motDePasse !== null) {
            $hasher = self::getContainer()->get(UserPasswordHasherInterface::class);
            $administrateur->setPassword($hasher->hashPassword($administrateur, $motDePasse));
        }
        $em->persist($administrateur);
        $em->flush();
        $em->clear();
    }

    /**
     * Ouvre une session administrateur par mot de passe sur le client courant.
     */
    protected function connecterAdmin(): string
    {
        $email = sprintf('admin-%s@test.local', uniqid());
        $this->creerCompte($email, 'UnMotDePasseSuffisant123');
        $jeton = $this->jetonCsrf();
        $this->requete('POST', '/api/admin/connexion/mot-de-passe', [
            'email' => $email,
            'motDePasse' => 'UnMotDePasseSuffisant123',
            'csrf' => $jeton,
        ]);
        self::assertResponseStatusCodeSame(200);

        return $email;
    }

    protected function jetonCsrf(): string
    {
        $this->client()->request('GET', '/api/admin/csrf');
        self::assertResponseStatusCodeSame(200);
        $contenu = json_decode($this->client()->getResponse()->getContent(), true, 512, JSON_THROW_ON_ERROR);

        return $contenu['csrf'];
    }

    protected function requete(string $methode, string $uri, ?array $corps = null, ?string $jetonCsrf = null): void
    {
        $this->client()->request(
            $methode,
            $uri,
            [],
            [],
            $this->entetes($jetonCsrf),
            $corps === null ? null : json_encode($corps, JSON_THROW_ON_ERROR),
        );
    }

    /**
     * Requête avec un corps brut, pour tester les corps non valides.
     */
    protected function requeteBrute(string $methode, string $uri, string $contenu, ?string $jetonCsrf = null): void
    {
        $this->client()->request($methode, $uri, [], [], $this->entetes($jetonCsrf), $contenu);
    }

    /**
     * @return array<string, mixed>
     */
    protected function contenu(): array
    {
        return json_decode($this->client()->getResponse()->getContent(), true, 512, JSON_THROW_ON_ERROR);
    }

    protected function creerMedia(?string $altFr = null): Media
    {
        $media = new Media('supports/test-' . uniqid() . '.jpg', 'test.jpg', 'image/jpeg', 1234);
        if ($altFr !== null) {
            $media->setAltFr($altFr);
        }
        $this->em()->persist($media);
        $this->em()->flush();

        return $media;
    }

    protected function creerOeuvre(string $slug, string $titreFr): Oeuvre
    {
        $oeuvre = new Oeuvre($slug, $titreFr);
        $this->em()->persist($oeuvre);
        $this->em()->flush();

        return $oeuvre;
    }

    protected function creerSerie(string $slug, string $titreFr): Serie
    {
        $serie = new Serie($slug, $titreFr);
        $this->em()->persist($serie);
        $this->em()->flush();

        return $serie;
    }

    protected function creerCategorie(string $nomFr): Categorie
    {
        $categorie = new Categorie($nomFr);
        $this->em()->persist($categorie);
        $this->em()->flush();

        return $categorie;
    }

    /**
     * Requête multipart : fichiers et champs de formulaire, sans corps JSON.
     *
     * @param array<string, \Symfony\Component\HttpFoundation\File\UploadedFile> $fichiers
     * @param array<string, string> $champs
     */
    protected function requeteFichier(string $uri, array $fichiers, array $champs = [], ?string $jetonCsrf = null): void
    {
        $entetes = $jetonCsrf === null ? [] : ['HTTP_X-CSRF-Token' => $jetonCsrf];
        $this->client()->request('POST', $uri, $champs, $fichiers, $entetes);
    }

    /**
     * Écrit une image réelle dans un dossier temporaire du test et la présente
     * comme un fichier téléversé. Aucun fichier du dépôt n'est utilisé.
     */
    protected function imageTeleversee(string $nom = 'vue-atelier.jpg', string $type = 'image/jpeg'): UploadedFile
    {
        return $this->fichierTeleverse($nom, $type, self::IMAGE_JPEG_MINIMALE);
    }

    protected function fichierTeleverse(string $nom, string $type, string $contenu): UploadedFile
    {
        $chemin = $this->dossierTemporaire() . '/' . bin2hex(random_bytes(6)) . '-' . $nom;
        file_put_contents($chemin, $contenu);

        return new UploadedFile($chemin, $nom, $type, null, true);
    }

    /**
     * Corps d'une réponse de fichier : BinaryFileResponse diffuse le contenu au
     * lieu de le conserver, donc il faut capturer sa sortie.
     */
    protected function corpsFichierServi(): string
    {
        $reponse = $this->client()->getResponse();
        ob_start();
        $reponse->sendContent();

        return (string) ob_get_clean();
    }

    /**
     * MP4 minimal : un en-tête ftyp suivi d'une boîte vide. Suffisant pour
     * éprouver le dépôt, qui ne décode pas la vidéo.
     */
    protected function videoTeleversee(string $nom = 'film.mp4'): UploadedFile
    {
        $ftyp = "\x00\x00\x00\x18ftypisom\x00\x00\x02\x00isomiso2mp41";
        $libre = "\x00\x00\x00\x08free";

        return $this->fichierTeleverse($nom, 'video/mp4', $ftyp . $libre . str_repeat("\x00", 256));
    }

    protected function sousTitreTeleverse(string $nom = 'film-fr.vtt', ?string $contenu = null): UploadedFile
    {
        return $this->fichierTeleverse(
            $nom,
            'text/vtt',
            $contenu ?? "WEBVTT\n\n00:00:01.000 --> 00:00:04.000\nPremière réplique.\n",
        );
    }

    protected function dossierTemporaire(): string
    {
        if ($this->dossierTemporaire === null) {
            $this->dossierTemporaire = sys_get_temp_dir() . '/oeuvres-test-' . bin2hex(random_bytes(6));
            mkdir($this->dossierTemporaire, 0o775, true);
        }

        return $this->dossierTemporaire;
    }

    /**
     * Répertoire de stockage des médias configuré pour l'environnement de test.
     */
    protected function repertoireMedias(): string
    {
        return (string) self::getContainer()->getParameter('app.media_dir');
    }

    private function supprimerDossierTemporaire(): void
    {
        if ($this->dossierTemporaire === null) {
            return;
        }

        foreach (glob($this->dossierTemporaire . '/*') ?: [] as $fichier) {
            @unlink($fichier);
        }
        @rmdir($this->dossierTemporaire);
        $this->dossierTemporaire = null;
    }

    /**
     * Supprime les seuls fichiers déposés pendant les tests ; le répertoire de
     * stockage de test est distinct de celui du développement.
     */
    private function viderStockageMedias(): void
    {
        $racine = $this->repertoireMedias();
        if (!is_dir($racine)) {
            return;
        }

        $iterateur = new \RecursiveIteratorIterator(
            new \RecursiveDirectoryIterator($racine, \FilesystemIterator::SKIP_DOTS),
            \RecursiveIteratorIterator::CHILD_FIRST,
        );
        foreach ($iterateur as $entree) {
            $entree->isDir() ? @rmdir($entree->getPathname()) : @unlink($entree->getPathname());
        }
    }

    private function entetes(?string $jetonCsrf): array
    {
        $entetes = ['CONTENT_TYPE' => 'application/json'];
        if ($jetonCsrf !== null) {
            $entetes['HTTP_X-CSRF-Token'] = $jetonCsrf;
        }

        return $entetes;
    }
}
