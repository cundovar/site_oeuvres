<?php

declare(strict_types=1);

namespace App\Tests;

use App\Entity\Media;
use App\Entity\Oeuvre;
use App\Enum\StatutPublication;

/**
 * Dépôt, lecture autorisée et suppression des médias, selon les décisions du
 * 4 décembre 2026 : stockage hors de public/, URL publiques opaques, images
 * JPEG, PNG et WebP jusqu'à 15 Mo, suppression refusée si le média est utilisé.
 */
final class MediasApiTest extends ContratApiTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->connecterAdmin();
    }

    public function testDepotDUneImageEtFicheDAdministration(): void
    {
        $this->requeteFichier(
            '/api/admin/medias',
            ['fichier' => $this->imageTeleversee('Vue d’atelier.JPG')],
            ['altFr' => 'Vue de l’atelier'],
            $this->jetonCsrf(),
        );

        self::assertResponseStatusCodeSame(201);
        $media = $this->contenu();
        self::assertSame('image', $media['type']);
        self::assertSame('image/jpeg', $media['mimeType']);
        self::assertSame('Vue d’atelier.JPG', $media['nomOriginal']);
        self::assertSame(1, $media['largeur']);
        self::assertSame(1, $media['hauteur']);
        self::assertGreaterThan(0, $media['taille']);
        self::assertSame('Vue de l’atelier', $media['altFr']);
        self::assertNull($media['altEn']);
        self::assertSame('/api/admin/medias/' . $media['id'] . '/fichier', $media['url']);
        self::assertSame(
            '/api/admin/medias/' . $media['id'],
            $this->client()->getResponse()->headers->get('Location'),
        );

        $this->requete('GET', '/api/admin/medias/' . $media['id']);
        self::assertResponseStatusCodeSame(200);
        self::assertSame($media['id'], $this->contenu()['id']);
    }

    public function testUrlPubliqueNexposePasLeCheminDeStockage(): void
    {
        $media = $this->deposer();

        self::assertSame(
            '/medias/' . $media['id'] . '/vue-atelier.jpg',
            $media['urlPublique'],
        );
        self::assertStringNotContainsString(date('Y'), $media['urlPublique']);

        $this->requete('GET', '/api/admin/medias/' . $media['id']);
        $corps = json_encode($this->contenu(), JSON_THROW_ON_ERROR);
        self::assertStringNotContainsString('cheminStockage', $corps);
        self::assertStringNotContainsString('var/medias', $corps);
    }

    public function testLeFichierEstRangeHorsDuRepertoirePublic(): void
    {
        $media = $this->deposer();

        $fichiers = glob($this->repertoireMedias() . '/*/*/*') ?: [];
        self::assertCount(1, $fichiers);
        self::assertStringNotContainsString('/public/', $fichiers[0]);
        self::assertMatchesRegularExpression('#/\d{4}/\d{2}/[0-9a-f]{32}\.jpg$#', $fichiers[0]);
        self::assertSame(self::IMAGE_JPEG_MINIMALE, file_get_contents($fichiers[0]));

        $this->requete('GET', '/api/admin/medias/' . $media['id'] . '/fichier');
        self::assertResponseStatusCodeSame(200);
        self::assertSame('image/jpeg', $this->client()->getResponse()->headers->get('Content-Type'));
    }

    public function testFichierPublicSeulementPourUneOeuvrePublique(): void
    {
        $media = $this->deposer();
        $url = $media['urlPublique'];

        $this->requete('GET', $url);
        self::assertResponseStatusCodeSame(404);

        $oeuvreId = $this->creerOeuvre('vue', 'Vue')->getId();
        $this->rattacher($oeuvreId, (int) $media['id']);

        // Brouillon : le média n'illustre aucune œuvre publique.
        $this->requete('GET', $url);
        self::assertResponseStatusCodeSame(404);

        $this->modifierOeuvre($oeuvreId, static fn (Oeuvre $oeuvre) => $oeuvre->setStatut(StatutPublication::Publie));

        $this->requete('GET', $url);
        self::assertResponseStatusCodeSame(200);
        self::assertSame('image/jpeg', $this->client()->getResponse()->headers->get('Content-Type'));

        $this->modifierOeuvre($oeuvreId, static fn (Oeuvre $oeuvre) => $oeuvre->mettreALaCorbeille());

        $this->requete('GET', $url);
        self::assertResponseStatusCodeSame(404);
    }

    public function testNomDeFichierDeLUrlIndifferentEtIdentifiantSeulResolvant(): void
    {
        $media = $this->deposer();
        $oeuvre = $this->creerOeuvre('publique', 'Publique');
        $oeuvre->setMedia($this->em()->find(Media::class, $media['id']))
            ->setStatut(StatutPublication::Publie);
        $this->em()->flush();

        $this->requete('GET', '/medias/' . $media['id'] . '/autre-nom.jpg');
        self::assertResponseStatusCodeSame(200);

        $this->requete('GET', '/medias/999999/vue-atelier.jpg');
        self::assertResponseStatusCodeSame(404);
    }

    public function testTypeNonAccepteEstRefuse(): void
    {
        $this->requeteFichier(
            '/api/admin/medias',
            ['fichier' => $this->fichierTeleverse('notes.txt', 'text/plain', 'Ceci n’est pas une image.')],
            [],
            $this->jetonCsrf(),
        );

        self::assertResponseStatusCodeSame(422);
        self::assertSame('VALIDATION_FAILED', $this->contenu()['error']['code']);
        self::assertArrayHasKey('fichier', $this->contenu()['error']['fields']);
        self::assertSame([], glob($this->repertoireMedias() . '/*/*/*') ?: []);
    }

    public function testExtensionMensongereEstRefusee(): void
    {
        $this->requeteFichier(
            '/api/admin/medias',
            ['fichier' => $this->fichierTeleverse('piege.jpg', 'image/jpeg', '<?php echo "non"; ?>')],
            [],
            $this->jetonCsrf(),
        );

        self::assertResponseStatusCodeSame(422);
        self::assertArrayHasKey('fichier', $this->contenu()['error']['fields']);
        self::assertSame([], glob($this->repertoireMedias() . '/*/*/*') ?: []);
    }

    public function testPngAccepteEtExtensionInterneCoherente(): void
    {
        $this->requeteFichier(
            '/api/admin/medias',
            ['fichier' => $this->fichierTeleverse(
                'motif.png',
                'image/png',
                (string) base64_decode(self::IMAGE_PNG_MINIMALE_BASE64, true),
            )],
            [],
            $this->jetonCsrf(),
        );

        self::assertResponseStatusCodeSame(201);
        self::assertSame('image/png', $this->contenu()['mimeType']);
        self::assertStringEndsWith('.png', $this->contenu()['urlPublique']);

        $fichiers = glob($this->repertoireMedias() . '/*/*/*') ?: [];
        self::assertStringEndsWith('.png', $fichiers[0]);
    }

    public function testLesMetadonneesNeSontNiStockeesNiServies(): void
    {
        $exif = 'GPS 48.8566, 2.3522 — atelier';
        $this->requeteFichier(
            '/api/admin/medias',
            ['fichier' => $this->fichierTeleverse('photo.jpg', 'image/jpeg', FixturesImages::jpegAvecExif($exif))],
            [],
            $this->jetonCsrf(),
        );
        self::assertResponseStatusCodeSame(201);
        $media = $this->contenu();

        $fichiers = glob($this->repertoireMedias() . '/*/*/*') ?: [];
        self::assertCount(1, $fichiers);
        $stocke = (string) file_get_contents($fichiers[0]);
        self::assertStringNotContainsString('48.8566', $stocke);
        self::assertSame(strlen($stocke), $media['taille']);
        self::assertSame([1, 1], [$media['largeur'], $media['hauteur']]);

        $this->requete('GET', '/api/admin/medias/' . $media['id'] . '/fichier');
        self::assertResponseStatusCodeSame(200);
        $servi = $this->corpsFichierServi();
        self::assertStringNotContainsString('48.8566', $servi);
        self::assertSame($stocke, $servi);
    }

    public function testDepotSansFichierEstRefuse(): void
    {
        $this->requeteFichier('/api/admin/medias', [], [], $this->jetonCsrf());

        self::assertResponseStatusCodeSame(400);
        self::assertSame('INVALID_REQUEST', $this->contenu()['error']['code']);
    }

    public function testDepotSansJetonCsrfEstRefuse(): void
    {
        $this->requeteFichier('/api/admin/medias', ['fichier' => $this->imageTeleversee()]);

        self::assertResponseStatusCodeSame(403);
        self::assertSame([], glob($this->repertoireMedias() . '/*/*/*') ?: []);
    }

    public function testModificationDesTextesAlternatifs(): void
    {
        $media = $this->deposer();

        $this->requete('PATCH', '/api/admin/medias/' . $media['id'], [
            'altFr' => 'Un cadrage serré',
            'altEn' => 'A tight framing',
        ], $this->jetonCsrf());
        self::assertResponseStatusCodeSame(200);
        self::assertSame('Un cadrage serré', $this->contenu()['altFr']);
        self::assertSame('A tight framing', $this->contenu()['altEn']);

        $this->requete('PATCH', '/api/admin/medias/' . $media['id'], ['altEn' => null], $this->jetonCsrf());
        self::assertResponseStatusCodeSame(200);
        self::assertNull($this->contenu()['altEn']);
        self::assertSame('Un cadrage serré', $this->contenu()['altFr']);

        $this->requete('PATCH', '/api/admin/medias/' . $media['id'], ['altFr' => str_repeat('a', 256)], $this->jetonCsrf());
        self::assertResponseStatusCodeSame(422);
        self::assertArrayHasKey('altFr', $this->contenu()['error']['fields']);

        $this->requete('GET', '/api/admin/medias/' . $media['id']);
        self::assertSame('Un cadrage serré', $this->contenu()['altFr']);
    }

    public function testSuppressionRefuseeTantQueLeMediaEstUtilise(): void
    {
        $media = $this->deposer();
        $entite = $this->em()->find(Media::class, $media['id']);
        foreach ([['affiche', 'Affiche'], ['revers', 'Revers']] as [$slug, $titre]) {
            $this->creerOeuvre($slug, $titre)->setMedia($entite);
        }
        $this->em()->flush();

        $this->requete('DELETE', '/api/admin/medias/' . $media['id'], null, $this->jetonCsrf());
        self::assertResponseStatusCodeSame(409);
        $erreur = $this->contenu()['error'];
        self::assertSame('CONFLICT', $erreur['code']);
        self::assertStringContainsString('2 œuvres', $erreur['message']);
        self::assertSame(['affiche', 'revers'], $erreur['fields']['oeuvres']);
        self::assertCount(1, glob($this->repertoireMedias() . '/*/*/*') ?: []);
    }

    public function testSuppressionRefuseeMemePourUneOeuvreEnCorbeille(): void
    {
        $media = $this->deposer();
        $oeuvre = $this->creerOeuvre('au-rebut', 'Au rebut');
        $oeuvre->setMedia($this->em()->find(Media::class, $media['id']));
        $oeuvre->mettreALaCorbeille();
        $this->em()->flush();

        $this->requete('DELETE', '/api/admin/medias/' . $media['id'], null, $this->jetonCsrf());
        self::assertResponseStatusCodeSame(409);
        self::assertSame(['au-rebut'], $this->contenu()['error']['fields']['oeuvres']);
    }

    public function testSuppressionDUnMediaLibreRetireAussiLeFichier(): void
    {
        $media = $this->deposer();
        self::assertCount(1, glob($this->repertoireMedias() . '/*/*/*') ?: []);

        $this->requete('DELETE', '/api/admin/medias/' . $media['id'], null, $this->jetonCsrf());
        self::assertResponseStatusCodeSame(204);
        self::assertSame([], glob($this->repertoireMedias() . '/*/*/*') ?: []);

        $this->requete('GET', '/api/admin/medias/' . $media['id']);
        self::assertResponseStatusCodeSame(404);
    }

    public function testMediaDetacheRedevientSupprimable(): void
    {
        $media = $this->deposer();
        $oeuvre = $this->creerOeuvre('detachable', 'Détachable');
        $oeuvre->setMedia($this->em()->find(Media::class, $media['id']));
        $this->em()->flush();

        $this->requete('DELETE', '/api/admin/medias/' . $media['id'], null, $this->jetonCsrf());
        self::assertResponseStatusCodeSame(409);

        $this->requete('PATCH', '/api/admin/oeuvres/' . $oeuvre->getId(), ['mediaId' => null], $this->jetonCsrf());
        self::assertResponseStatusCodeSame(200);

        $this->requete('DELETE', '/api/admin/medias/' . $media['id'], null, $this->jetonCsrf());
        self::assertResponseStatusCodeSame(204);
    }

    public function testFichierAbsentDuStockageRepond404EtLeMediaResteSupprimable(): void
    {
        $media = $this->deposer();
        foreach (glob($this->repertoireMedias() . '/*/*/*') ?: [] as $fichier) {
            unlink($fichier);
        }

        $this->requete('GET', '/api/admin/medias/' . $media['id'] . '/fichier');
        self::assertResponseStatusCodeSame(404);
        self::assertSame('NOT_FOUND', $this->contenu()['error']['code']);

        $this->requete('DELETE', '/api/admin/medias/' . $media['id'], null, $this->jetonCsrf());
        self::assertResponseStatusCodeSame(204);
    }

    public function testListePaginee(): void
    {
        $this->deposer('premiere.jpg');
        $this->deposer('seconde.jpg');

        $this->requete('GET', '/api/admin/medias');
        self::assertResponseStatusCodeSame(200);
        $contenu = $this->contenu();
        self::assertSame(['seconde.jpg', 'premiere.jpg'], array_column($contenu['items'], 'nomOriginal'));
        self::assertSame(['page' => 1, 'limit' => 20, 'total' => 2, 'pages' => 1], $contenu['pagination']);

        $this->requete('GET', '/api/admin/medias?limit=101');
        self::assertResponseStatusCodeSame(400);
    }

    public function testPublicationDUneOeuvreUtiliseLeTexteAlternatifDuMedia(): void
    {
        $media = $this->deposer();
        $this->requete('POST', '/api/admin/oeuvres', ['slug' => 'avec-media', 'titreFr' => 'Avec média'], $this->jetonCsrf());
        $oeuvre = $this->contenu();

        $this->requete('PATCH', '/api/admin/oeuvres/' . $oeuvre['id'], [
            'mediaId' => $media['id'],
            'visibleIndex' => true,
        ], $this->jetonCsrf());
        self::assertResponseStatusCodeSame(200);

        $this->requete('POST', '/api/admin/oeuvres/' . $oeuvre['id'] . '/publier', null, $this->jetonCsrf());
        self::assertResponseStatusCodeSame(422);
        self::assertArrayHasKey('mediaId', $this->contenu()['error']['fields']);

        $this->requete('PATCH', '/api/admin/medias/' . $media['id'], ['altFr' => 'Une vue'], $this->jetonCsrf());
        $this->requete('POST', '/api/admin/oeuvres/' . $oeuvre['id'] . '/publier', null, $this->jetonCsrf());
        self::assertResponseStatusCodeSame(200);

        $this->requete('GET', '/api/oeuvres/avec-media');
        self::assertResponseStatusCodeSame(200);
        $publique = $this->contenu();
        self::assertSame('Une vue', $publique['media']['alt']);
        self::assertSame($media['urlPublique'], $publique['media']['url']);

        $this->requete('GET', $publique['media']['url']);
        self::assertResponseStatusCodeSame(200);
    }

    /**
     * Les services, dont l'EntityManager, sont réinitialisés entre deux
     * requêtes BrowserKit : il faut donc relire l'œuvre avant de la modifier.
     *
     * @param callable(Oeuvre): mixed $changement
     */
    private function modifierOeuvre(?int $id, callable $changement): void
    {
        $em = $this->em();
        $oeuvre = $em->find(Oeuvre::class, $id);
        self::assertNotNull($oeuvre);
        $changement($oeuvre);
        $em->flush();
    }

    private function rattacher(?int $oeuvreId, int $mediaId): void
    {
        $em = $this->em();
        $this->modifierOeuvre(
            $oeuvreId,
            static fn (Oeuvre $oeuvre) => $oeuvre->setMedia($em->find(Media::class, $mediaId)),
        );
    }

    /**
     * @return array<string, mixed>
     */
    private function deposer(string $nom = 'vue-atelier.jpg'): array
    {
        $this->requeteFichier(
            '/api/admin/medias',
            ['fichier' => $this->imageTeleversee($nom)],
            [],
            $this->jetonCsrf(),
        );
        self::assertResponseStatusCodeSame(201);

        return $this->contenu();
    }
}
