<?php

declare(strict_types=1);

namespace App\Tests;

use Symfony\Component\HttpFoundation\File\UploadedFile;


/**
 * Films et sous-titres, selon les décisions du 4 décembre 2026 : vidéo hébergée
 * et servie telle quelle, sous-titres WebVTT par langue, film suivant déduit de
 * l'ordre d'affichage, mise à la une unique.
 */
final class FilmsApiTest extends ContratApiTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->connecterAdmin();
    }

    public function testCreationEtChampsEditoriaux(): void
    {
        $this->requete('POST', '/api/admin/films', ['slug' => 'lignes-de-fuite', 'titreFr' => 'Lignes de fuite'], $this->jetonCsrf());
        self::assertResponseStatusCodeSame(201);
        $film = $this->contenu();
        self::assertSame('brouillon', $film['statut']);
        self::assertFalse($film['visibleIndex']);
        self::assertFalse($film['miseEnAvant']);
        self::assertSame([], $film['sousTitres']);
        self::assertSame(
            '/api/admin/films/' . $film['id'],
            $this->client()->getResponse()->headers->get('Location'),
        );

        $this->requete('PATCH', '/api/admin/films/' . $film['id'], [
            'titreEn' => 'Vanishing lines',
            'synopsisFr' => 'Un parcours en atelier.',
            'annee' => 2025,
            'dureeSecondes' => 754,
            'creditsFr' => 'Image et montage : test.',
        ], $this->jetonCsrf());
        self::assertResponseStatusCodeSame(200);
        $film = $this->contenu();
        self::assertSame('Vanishing lines', $film['titreEn']);
        self::assertSame('Un parcours en atelier.', $film['synopsisFr']);
        self::assertSame(2025, $film['annee']);
        self::assertSame(754, $film['dureeSecondes']);
        self::assertSame('Image et montage : test.', $film['creditsFr']);
    }

    public function testCreationSansChampsRequisEtValeursInvalides(): void
    {
        $this->requete('POST', '/api/admin/films', ['titreEn' => 'Nope'], $this->jetonCsrf());
        self::assertResponseStatusCodeSame(422);
        self::assertSame(['slug', 'titreFr'], array_keys($this->contenu()['error']['fields']));

        $id = $this->creerFilm('essai', 'Essai')['id'];

        foreach ([
            ['dureeSecondes' => 0],
            ['dureeSecondes' => -5],
            ['dureeSecondes' => '12 minutes'],
            ['annee' => 'récemment'],
            ['visibleIndex' => 'oui'],
        ] as $corps) {
            $this->requete('PATCH', '/api/admin/films/' . $id, $corps, $this->jetonCsrf());
            self::assertResponseStatusCodeSame(422);
            self::assertArrayHasKey(array_key_first($corps), $this->contenu()['error']['fields']);
        }
    }

    public function testPublicationExigeAfficheAvecAltEtVideo(): void
    {
        $id = $this->creerFilm('a-publier', 'À publier')['id'];

        $this->requete('POST', '/api/admin/films/' . $id . '/publier', null, $this->jetonCsrf());
        self::assertResponseStatusCodeSame(422);
        $champs = $this->contenu()['error']['fields'];
        self::assertArrayHasKey('afficheId', $champs);
        self::assertArrayHasKey('videoId', $champs);

        $affiche = $this->deposerMedia($this->imageTeleversee('affiche.jpg'));
        $this->requete('PATCH', '/api/admin/films/' . $id, ['afficheId' => $affiche['id']], $this->jetonCsrf());
        self::assertResponseStatusCodeSame(200);

        // L'affiche existe mais sans texte alternatif français.
        $this->requete('POST', '/api/admin/films/' . $id . '/publier', null, $this->jetonCsrf());
        self::assertResponseStatusCodeSame(422);
        self::assertArrayHasKey('afficheId', $this->contenu()['error']['fields']);

        $this->requete('PATCH', '/api/admin/medias/' . $affiche['id'], ['altFr' => 'Affiche du film'], $this->jetonCsrf());
        $video = $this->deposerMedia($this->videoTeleversee());
        $this->requete('PATCH', '/api/admin/films/' . $id, ['videoId' => $video['id']], $this->jetonCsrf());
        self::assertResponseStatusCodeSame(200);

        $this->requete('POST', '/api/admin/films/' . $id . '/publier', null, $this->jetonCsrf());
        self::assertResponseStatusCodeSame(200);
        self::assertSame('publie', $this->contenu()['statut']);
    }

    public function testAfficheEtVideoDoiventAvoirLeBonType(): void
    {
        $id = $this->creerFilm('types', 'Types')['id'];
        $image = $this->deposerMedia($this->imageTeleversee());
        $video = $this->deposerMedia($this->videoTeleversee());

        $this->requete('PATCH', '/api/admin/films/' . $id, ['afficheId' => $video['id']], $this->jetonCsrf());
        self::assertResponseStatusCodeSame(422);
        self::assertArrayHasKey('afficheId', $this->contenu()['error']['fields']);

        $this->requete('PATCH', '/api/admin/films/' . $id, ['videoId' => $image['id']], $this->jetonCsrf());
        self::assertResponseStatusCodeSame(422);
        self::assertArrayHasKey('videoId', $this->contenu()['error']['fields']);

        $this->requete('PATCH', '/api/admin/films/' . $id, ['afficheId' => 999999], $this->jetonCsrf());
        self::assertResponseStatusCodeSame(422);
    }

    public function testUneVideoNePeutPasIllustrerUneOeuvre(): void
    {
        $video = $this->deposerMedia($this->videoTeleversee());
        $this->requete('POST', '/api/admin/oeuvres', ['slug' => 'oeuvre', 'titreFr' => 'Œuvre'], $this->jetonCsrf());
        $oeuvre = $this->contenu();

        $this->requete('PATCH', '/api/admin/oeuvres/' . $oeuvre['id'], ['mediaId' => $video['id']], $this->jetonCsrf());

        self::assertResponseStatusCodeSame(422);
        self::assertArrayHasKey('mediaId', $this->contenu()['error']['fields']);
    }

    public function testFicheEtIndexPublics(): void
    {
        $this->publierFilm('premier', 'Premier', ['visibleIndex' => true, 'annee' => 2024, 'dureeSecondes' => 600]);

        $this->requete('GET', '/api/films');
        self::assertResponseStatusCodeSame(200);
        $contenu = $this->contenu();
        self::assertSame(['premier'], array_column($contenu['items'], 'slug'));
        self::assertSame(['page' => 1, 'limit' => 20, 'total' => 1, 'pages' => 1], $contenu['pagination']);
        self::assertArrayNotHasKey('video', $contenu['items'][0]);

        $this->requete('GET', '/api/films/premier');
        self::assertResponseStatusCodeSame(200);
        $public = $this->contenu();
        self::assertSame('Premier', $public['titre']);
        self::assertSame(2024, $public['annee']);
        self::assertSame(600, $public['dureeSecondes']);
        self::assertSame('video/mp4', $public['video']['mimeType']);
        self::assertMatchesRegularExpression('#^/medias/\d+/#', $public['video']['url']);
        self::assertSame('Affiche', $public['affiche']['alt']);
        self::assertNull($public['suivant']);
        self::assertArrayNotHasKey('titreEn', $public);
        self::assertArrayNotHasKey('statut', $public);
        self::assertStringNotContainsString('cheminStockage', json_encode($public, JSON_THROW_ON_ERROR));
    }

    public function testBrouillonEtFilmMasqueDeLIndex(): void
    {
        $this->creerFilm('brouillon', 'Brouillon');
        $this->requete('GET', '/api/films/brouillon');
        self::assertResponseStatusCodeSame(404);
        self::assertSame('NOT_FOUND', $this->contenu()['error']['code']);

        // Publié mais hors index : accessible par son slug, absent de la liste.
        $this->publierFilm('masque', 'Masqué', ['visibleIndex' => false]);
        $this->requete('GET', '/api/films');
        self::assertSame([], $this->contenu()['items']);
        $this->requete('GET', '/api/films/masque');
        self::assertResponseStatusCodeSame(200);

        $this->requete('GET', '/api/films/inconnu');
        self::assertResponseStatusCodeSame(404);
    }

    public function testFilmSuivantSuitLOrdreDAffichageEtBoucle(): void
    {
        $this->publierFilm('premier', 'Premier', ['visibleIndex' => true, 'ordreIndex' => 1]);
        $b = $this->publierFilm('deuxieme', 'Deuxième', ['visibleIndex' => true, 'ordreIndex' => 2]);
        $c = $this->publierFilm('troisieme', 'Troisième', ['visibleIndex' => true, 'ordreIndex' => 3]);

        foreach ([['premier', 'deuxieme'], ['deuxieme', 'troisieme'], ['troisieme', 'premier']] as [$slug, $attendu]) {
            $this->requete('GET', '/api/films/' . $slug);
            self::assertResponseStatusCodeSame(200);
            self::assertSame($attendu, $this->contenu()['suivant']['slug'], 'après ' . $slug);
        }

        // Changer l'ordre change le film suivant, sans rien saisir.
        $this->requete('PATCH', '/api/admin/films/' . $c['id'], ['ordreIndex' => 0], $this->jetonCsrf());
        self::assertResponseStatusCodeSame(200);
        $this->requete('GET', '/api/films/troisieme');
        self::assertSame('premier', $this->contenu()['suivant']['slug']);

        // Dépublier un film le retire de la chaîne.
        $this->requete('POST', '/api/admin/films/' . $b['id'] . '/depublier', null, $this->jetonCsrf());
        self::assertResponseStatusCodeSame(200);
        $this->requete('GET', '/api/films/premier');
        self::assertSame('troisieme', $this->contenu()['suivant']['slug']);
    }

    public function testMiseEnAvantRemplaceLaPrecedente(): void
    {
        $premier = $this->creerFilm('premier', 'Premier');
        $second = $this->creerFilm('second', 'Second');

        $this->requete('PATCH', '/api/admin/films/' . $premier['id'], ['miseEnAvant' => true], $this->jetonCsrf());
        self::assertResponseStatusCodeSame(200);
        self::assertTrue($this->contenu()['miseEnAvant']);

        $this->requete('PATCH', '/api/admin/films/' . $second['id'], ['miseEnAvant' => true], $this->jetonCsrf());
        self::assertResponseStatusCodeSame(200);
        self::assertTrue($this->contenu()['miseEnAvant']);

        $this->requete('GET', '/api/admin/films/' . $premier['id']);
        self::assertFalse($this->contenu()['miseEnAvant']);
    }

    public function testSousTitresParLangue(): void
    {
        $film = $this->publierFilm('sous-titre', 'Sous-titré', ['visibleIndex' => true]);

        $this->requeteFichier(
            '/api/admin/films/' . $film['id'] . '/sous-titres/fr',
            ['fichier' => $this->sousTitreTeleverse()],
            [],
            $this->jetonCsrf(),
        );
        self::assertResponseStatusCodeSame(200);
        $pistes = $this->contenu()['sousTitres'];
        self::assertCount(1, $pistes);
        self::assertSame('fr', $pistes[0]['langue']);
        self::assertSame('/sous-titres/' . $pistes[0]['id'] . '/fr.vtt', $pistes[0]['url']);

        $this->requeteFichier(
            '/api/admin/films/' . $film['id'] . '/sous-titres/en',
            ['fichier' => $this->sousTitreTeleverse('film-en.vtt')],
            [],
            $this->jetonCsrf(),
        );
        self::assertResponseStatusCodeSame(200);
        self::assertSame(['en', 'fr'], array_column($this->contenu()['sousTitres'], 'langue'));

        $this->requete('GET', '/api/films/sous-titre');
        self::assertSame(['en', 'fr'], array_column($this->contenu()['sousTitres'], 'langue'));
    }

    public function testLeFichierDeSousTitreEstServiPourUnFilmPublie(): void
    {
        $film = $this->publierFilm('diffuse', 'Diffusé', ['visibleIndex' => true]);
        $url = $this->deposerSousTitre((int) $film['id'])['url'];

        $this->requete('GET', $url);
        self::assertResponseStatusCodeSame(200);
        self::assertSame('text/vtt; charset=utf-8', $this->client()->getResponse()->headers->get('Content-Type'));
        self::assertStringStartsWith('WEBVTT', $this->corpsFichierServi());

        $this->requete('POST', '/api/admin/films/' . $film['id'] . '/depublier', null, $this->jetonCsrf());
        $this->requete('GET', $url);
        self::assertResponseStatusCodeSame(404);
    }

    public function testDepotDeSousTitreRemplaceLaPisteDeLaMemeLangue(): void
    {
        $film = $this->creerFilm('remplace', 'Remplacé');
        $premiere = $this->deposerSousTitre((int) $film['id']);
        self::assertCount(1, $this->fichiersSousTitres());

        $this->requeteFichier(
            '/api/admin/films/' . $film['id'] . '/sous-titres/fr',
            ['fichier' => $this->sousTitreTeleverse('nouveau.vtt', "WEBVTT\n\n00:00:02.000 --> 00:00:03.000\nAutre.\n")],
            [],
            $this->jetonCsrf(),
        );
        self::assertResponseStatusCodeSame(200);
        $pistes = $this->contenu()['sousTitres'];
        self::assertCount(1, $pistes);
        self::assertSame('nouveau.vtt', $pistes[0]['nomOriginal']);
        self::assertSame((int) $premiere['id'], $pistes[0]['id']);
        // L'ancien fichier est retiré du stockage.
        self::assertCount(1, $this->fichiersSousTitres());
    }

    public function testFichierNonWebvttEstRefuse(): void
    {
        $film = $this->creerFilm('refus', 'Refus');

        $this->requeteFichier(
            '/api/admin/films/' . $film['id'] . '/sous-titres/fr',
            ['fichier' => $this->fichierTeleverse('faux.vtt', 'text/vtt', "1\n00:00:01,000 --> 00:00:02,000\nSRT.\n")],
            [],
            $this->jetonCsrf(),
        );

        self::assertResponseStatusCodeSame(422);
        self::assertArrayHasKey('fichier', $this->contenu()['error']['fields']);
        self::assertSame([], $this->fichiersSousTitres());
    }

    public function testSuppressionDeSousTitre(): void
    {
        $film = $this->creerFilm('sans-piste', 'Sans piste');
        $this->deposerSousTitre((int) $film['id']);

        $this->requete('DELETE', '/api/admin/films/' . $film['id'] . '/sous-titres/fr', null, $this->jetonCsrf());
        self::assertResponseStatusCodeSame(204);
        self::assertSame([], $this->fichiersSousTitres());

        $this->requete('DELETE', '/api/admin/films/' . $film['id'] . '/sous-titres/fr', null, $this->jetonCsrf());
        self::assertResponseStatusCodeSame(404);

        $this->requete('GET', '/api/admin/films/' . $film['id']);
        self::assertSame([], $this->contenu()['sousTitres']);
    }

    public function testLangueInconnueNestPasUneRoute(): void
    {
        $film = $this->creerFilm('langue', 'Langue');

        $this->requeteFichier(
            '/api/admin/films/' . $film['id'] . '/sous-titres/it',
            ['fichier' => $this->sousTitreTeleverse()],
            [],
            $this->jetonCsrf(),
        );

        self::assertResponseStatusCodeSame(404);
    }

    public function testSuppressionDuFilmRetireSesSousTitresEtConserveLesMedias(): void
    {
        $film = $this->publierFilm('supprime', 'Supprimé', ['visibleIndex' => true]);
        $this->deposerSousTitre((int) $film['id']);
        self::assertCount(1, $this->fichiersSousTitres());

        $this->requete('GET', '/api/admin/films/' . $film['id']);
        $afficheId = $this->contenu()['afficheId'];

        $this->requete('DELETE', '/api/admin/films/' . $film['id'], null, $this->jetonCsrf());
        self::assertResponseStatusCodeSame(204);
        self::assertSame([], $this->fichiersSousTitres());

        $this->requete('GET', '/api/admin/films/' . $film['id']);
        self::assertResponseStatusCodeSame(404);

        // Les médias appartiennent à la médiathèque et survivent au film.
        $this->requete('GET', '/api/admin/medias/' . $afficheId);
        self::assertResponseStatusCodeSame(200);
    }

    public function testSuppressionDUnMediaUtiliseParUnFilmEstRefusee(): void
    {
        $film = $this->publierFilm('avec-medias', 'Avec médias', ['visibleIndex' => true]);
        $this->requete('GET', '/api/admin/films/' . $film['id']);
        $fiche = $this->contenu();

        $this->requete('DELETE', '/api/admin/medias/' . $fiche['videoId'], null, $this->jetonCsrf());
        self::assertResponseStatusCodeSame(409);
        $erreur = $this->contenu()['error'];
        self::assertSame('CONFLICT', $erreur['code']);
        self::assertStringContainsString('1 film', $erreur['message']);
        self::assertSame(['avec-medias'], $erreur['fields']['films']);

        $this->requete('PATCH', '/api/admin/films/' . $film['id'], ['videoId' => null], $this->jetonCsrf());
        self::assertResponseStatusCodeSame(200);
        $this->requete('DELETE', '/api/admin/medias/' . $fiche['videoId'], null, $this->jetonCsrf());
        self::assertResponseStatusCodeSame(204);
    }

    public function testLaVideoDUnFilmPublieEstServieEtAccepteLesPlages(): void
    {
        $film = $this->publierFilm('lecture', 'Lecture', ['visibleIndex' => true]);
        $this->requete('GET', '/api/films/lecture');
        $url = $this->contenu()['video']['url'];

        $this->requete('GET', $url);
        self::assertResponseStatusCodeSame(200);
        $reponse = $this->client()->getResponse();
        self::assertSame('video/mp4', $reponse->headers->get('Content-Type'));
        self::assertSame('bytes', $reponse->headers->get('Accept-Ranges'));

        // Requête par plage : nécessaire pour naviguer dans la vidéo.
        $this->client()->request('GET', $url, [], [], ['HTTP_RANGE' => 'bytes=0-9']);
        self::assertResponseStatusCodeSame(206);
        self::assertSame(10, strlen($this->corpsFichierServi()));
    }

    public function testVideoDUnBrouillonNestPasServie(): void
    {
        $film = $this->creerFilm('non-publie', 'Non publié');
        $video = $this->deposerMedia($this->videoTeleversee());
        $this->requete('PATCH', '/api/admin/films/' . $film['id'], ['videoId' => $video['id']], $this->jetonCsrf());
        self::assertResponseStatusCodeSame(200);

        $this->requete('GET', $this->contenu()['video']['urlPublique']);
        self::assertResponseStatusCodeSame(404);
    }

    public function testConflitDeSlugEtListeDAdministration(): void
    {
        $this->creerFilm('deja-pris', 'Déjà pris');
        $autre = $this->creerFilm('libre', 'Libre');

        $this->requete('PATCH', '/api/admin/films/' . $autre['id'], ['slug' => 'deja-pris'], $this->jetonCsrf());
        self::assertResponseStatusCodeSame(409);
        self::assertSame('CONFLICT', $this->contenu()['error']['code']);

        $this->requete('GET', '/api/admin/films');
        self::assertResponseStatusCodeSame(200);
        self::assertSame(['deja-pris', 'libre'], array_column($this->contenu()['items'], 'slug'));

        $this->requete('GET', '/api/admin/films?q=libr');
        self::assertSame(['libre'], array_column($this->contenu()['items'], 'slug'));

        $this->requete('GET', '/api/admin/films?statut=brouillon');
        self::assertSame(['deja-pris', 'libre'], array_column($this->contenu()['items'], 'slug'));

        $this->requete('GET', '/api/admin/films?statut=inconnu');
        self::assertResponseStatusCodeSame(400);

        $this->requete('GET', '/api/admin/films?limit=101');
        self::assertResponseStatusCodeSame(400);
    }

    public function testDepublicationRendLeFilmInaccessible(): void
    {
        $film = $this->publierFilm('ephemere', 'Éphémère', ['visibleIndex' => true]);

        $this->requete('POST', '/api/admin/films/' . $film['id'] . '/depublier', null, $this->jetonCsrf());
        self::assertResponseStatusCodeSame(200);
        self::assertSame('brouillon', $this->contenu()['statut']);

        $this->requete('GET', '/api/films/ephemere');
        self::assertResponseStatusCodeSame(404);
    }

    /**
     * @return array<string, mixed>
     */
    private function creerFilm(string $slug, string $titreFr): array
    {
        $this->requete('POST', '/api/admin/films', ['slug' => $slug, 'titreFr' => $titreFr], $this->jetonCsrf());
        self::assertResponseStatusCodeSame(201);

        return $this->contenu();
    }

    /**
     * @param array<string, mixed> $champs
     *
     * @return array<string, mixed>
     */
    private function publierFilm(string $slug, string $titreFr, array $champs = []): array
    {
        $film = $this->creerFilm($slug, $titreFr);
        $affiche = $this->deposerMedia($this->imageTeleversee('affiche-' . $slug . '.jpg'));
        $this->requete('PATCH', '/api/admin/medias/' . $affiche['id'], ['altFr' => 'Affiche'], $this->jetonCsrf());
        $video = $this->deposerMedia($this->videoTeleversee($slug . '.mp4'));

        $this->requete('PATCH', '/api/admin/films/' . $film['id'], [
            'afficheId' => $affiche['id'],
            'videoId' => $video['id'],
            ...$champs,
        ], $this->jetonCsrf());
        self::assertResponseStatusCodeSame(200);

        $this->requete('POST', '/api/admin/films/' . $film['id'] . '/publier', null, $this->jetonCsrf());
        self::assertResponseStatusCodeSame(200);

        return $this->contenu();
    }

    /**
     * @return array<string, mixed>
     */
    private function deposerMedia(UploadedFile $fichier): array
    {
        $this->requeteFichier('/api/admin/medias', ['fichier' => $fichier], [], $this->jetonCsrf());
        self::assertResponseStatusCodeSame(201);

        return $this->contenu();
    }

    /**
     * @return array<string, mixed>
     */
    private function deposerSousTitre(int $filmId, string $langue = 'fr'): array
    {
        $this->requeteFichier(
            '/api/admin/films/' . $filmId . '/sous-titres/' . $langue,
            ['fichier' => $this->sousTitreTeleverse()],
            [],
            $this->jetonCsrf(),
        );
        self::assertResponseStatusCodeSame(200);

        return $this->contenu()['sousTitres'][0];
    }

    /**
     * @return list<string>
     */
    private function fichiersSousTitres(): array
    {
        return array_values(glob($this->repertoireMedias() . '/sous-titres/*/*/*') ?: []);
    }
}
