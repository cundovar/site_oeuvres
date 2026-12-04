<?php

declare(strict_types=1);

namespace App\Tests;

final class AdministrationSeriesCategoriesApiTest extends ContratApiTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->connecterAdmin();
    }

    public function testCycleDeVieCompletDUneSerie(): void
    {
        $this->requete('POST', '/api/admin/series', ['slug' => 'gravures', 'titreFr' => 'Gravures'], $this->jetonCsrf());
        self::assertResponseStatusCodeSame(201);
        $serie = $this->contenu();
        self::assertSame('brouillon', $serie['statut']);
        self::assertNull($serie['pieceMaitresseId']);
        self::assertNotNull($this->client()->getResponse()->headers->get('Location'));

        $this->requete('PATCH', '/api/admin/series/' . $serie['id'], [
            'introductionFr' => 'Une série de gravures.',
            'visibleIndex' => true,
            'procedeFr' => 'Eau-forte',
        ], $this->jetonCsrf());
        self::assertResponseStatusCodeSame(200);

        $this->requete('POST', '/api/admin/series/' . $serie['id'] . '/publier', null, $this->jetonCsrf());
        self::assertResponseStatusCodeSame(422);
        self::assertArrayHasKey('oeuvres', $this->contenu()['error']['fields']);

        $oeuvre = $this->creerOeuvrePublieeDansLaSerie((int) $serie['id'], 'gravure-i', 'Gravure I');

        $this->requete('POST', '/api/admin/series/' . $serie['id'] . '/publier', null, $this->jetonCsrf());
        self::assertResponseStatusCodeSame(200);
        self::assertSame('publie', $this->contenu()['statut']);

        $this->requete('PATCH', '/api/admin/series/' . $serie['id'], ['pieceMaitresseId' => $oeuvre['id']], $this->jetonCsrf());
        self::assertResponseStatusCodeSame(200);
        self::assertSame($oeuvre['id'], $this->contenu()['pieceMaitresseId']);

        $this->requete('GET', '/api/series/gravures');
        self::assertResponseStatusCodeSame(200);
        $seriePublique = $this->contenu();
        self::assertSame(['gravure-i'], array_column($seriePublique['oeuvres'], 'slug'));
        self::assertSame('gravure-i', $seriePublique['pieceMaitresse']);
        self::assertSame('Eau-forte', $seriePublique['reperes']['procede']);

        $this->requete('DELETE', '/api/admin/series/' . $serie['id'], null, $this->jetonCsrf());
        self::assertResponseStatusCodeSame(204);

        $this->requete('GET', '/api/admin/series/' . $serie['id']);
        self::assertResponseStatusCodeSame(404);

        $this->requete('GET', '/api/admin/oeuvres/' . $oeuvre['id']);
        self::assertResponseStatusCodeSame(200);
        self::assertNull($this->contenu()['serieId']);

        $this->requete('GET', '/api/series/gravures');
        self::assertResponseStatusCodeSame(404);
    }

    public function testCreationSerieSansTitreEstRefusee(): void
    {
        $this->requete('POST', '/api/admin/series', ['slug' => 'sans-titre'], $this->jetonCsrf());

        self::assertResponseStatusCodeSame(422);
        self::assertSame(['titreFr'], array_keys($this->contenu()['error']['fields']));
    }

    public function testPieceMaitresseDoitAppartenirALaSerie(): void
    {
        $serieA = $this->creerSerieViaApi('serie-a');
        $serieB = $this->creerSerieViaApi('serie-b');
        $oeuvreA = $this->creerOeuvreDansLaSerie((int) $serieA['id'], 'oeuvre-a', 'Œuvre A');
        $oeuvreB = $this->creerOeuvreDansLaSerie((int) $serieB['id'], 'oeuvre-b', 'Œuvre B');

        $this->requete('PATCH', '/api/admin/series/' . $serieA['id'], ['pieceMaitresseId' => $oeuvreB['id']], $this->jetonCsrf());
        self::assertResponseStatusCodeSame(422);
        self::assertArrayHasKey('pieceMaitresseId', $this->contenu()['error']['fields']);

        $this->requete('PATCH', '/api/admin/series/' . $serieB['id'], ['pieceMaitresseId' => $oeuvreB['id']], $this->jetonCsrf());
        self::assertResponseStatusCodeSame(200);
        self::assertSame($oeuvreB['id'], $this->contenu()['pieceMaitresseId']);

        $this->requete('PATCH', '/api/admin/series/' . $serieB['id'], ['pieceMaitresseId' => null], $this->jetonCsrf());
        self::assertResponseStatusCodeSame(200);
        self::assertNull($this->contenu()['pieceMaitresseId']);
    }

    public function testConflitDeSlugSurSerie(): void
    {
        $this->creerSerieViaApi('serie-existante');
        $serie = $this->creerSerieViaApi('serie-libre');

        $this->requete('PATCH', '/api/admin/series/' . $serie['id'], ['slug' => 'serie-existante'], $this->jetonCsrf());

        self::assertResponseStatusCodeSame(409);
    }

    public function testDepublicationSerie(): void
    {
        $serie = $this->creerSerieViaApi('passagere');
        $this->creerOeuvrePublieeDansLaSerie((int) $serie['id'], 'passagere-i', 'Passagère I');

        $this->requete('PATCH', '/api/admin/series/' . $serie['id'], ['visibleIndex' => true], $this->jetonCsrf());
        $this->requete('POST', '/api/admin/series/' . $serie['id'] . '/publier', null, $this->jetonCsrf());
        self::assertResponseStatusCodeSame(200);

        $this->requete('POST', '/api/admin/series/' . $serie['id'] . '/depublier', null, $this->jetonCsrf());
        self::assertResponseStatusCodeSame(200);
        self::assertSame('brouillon', $this->contenu()['statut']);

        $this->requete('GET', '/api/series/passagere');
        self::assertResponseStatusCodeSame(404);
    }

    public function testListeSeriesAdmin(): void
    {
        $serieA = $this->creerSerieViaApi('premiere-serie');
        $this->requete('PATCH', '/api/admin/series/' . $serieA['id'], ['ordreIndex' => 2], $this->jetonCsrf());
        $serieB = $this->creerSerieViaApi('seconde-serie');
        $this->requete('PATCH', '/api/admin/series/' . $serieB['id'], ['ordreIndex' => 1], $this->jetonCsrf());

        $this->requete('GET', '/api/admin/series');
        self::assertResponseStatusCodeSame(200);
        self::assertSame(['seconde-serie', 'premiere-serie'], array_column($this->contenu()['items'], 'slug'));
        self::assertSame(['page' => 1, 'limit' => 20, 'total' => 2, 'pages' => 1], $this->contenu()['pagination']);
    }

    public function testCycleDeVieDUneCategorie(): void
    {
        $this->requete('POST', '/api/admin/categories', ['nomFr' => 'Gravures'], $this->jetonCsrf());
        self::assertResponseStatusCodeSame(201);
        $categorie = $this->contenu();
        self::assertTrue($categorie['dansFiltres']);

        $oeuvre = $this->creerOeuvrePubliee((int) $categorie['id'], 'estampe', 'Estampe');
        $this->requete('PATCH', '/api/admin/categories/' . $categorie['id'], ['nomEn' => 'Prints', 'dansFiltres' => false], $this->jetonCsrf());
        self::assertResponseStatusCodeSame(200);
        self::assertFalse($this->contenu()['dansFiltres']);
        self::assertSame('Prints', $this->contenu()['nomEn']);

        $this->requete('DELETE', '/api/admin/categories/' . $categorie['id'], null, $this->jetonCsrf());
        self::assertResponseStatusCodeSame(204);

        $this->requete('GET', '/api/admin/categories/' . $categorie['id']);
        self::assertResponseStatusCodeSame(404);

        $this->requete('GET', '/api/admin/oeuvres/' . $oeuvre['id']);
        self::assertSame([], $this->contenu()['categorieIds']);

        $this->requete('GET', '/api/categories');
        self::assertSame([], $this->contenu()['items']);
    }

    public function testCategoriesSansOeuvreVisibleDansLesFiltres(): void
    {
        $categorieVisible = $this->creerCategorieViaApi('Visible');
        $categorieMasquee = $this->creerCategorieViaApi('Masquée');
        $this->requete('PATCH', '/api/admin/categories/' . $categorieMasquee['id'], ['dansFiltres' => false], $this->jetonCsrf());
        $this->creerOeuvrePubliee((int) $categorieVisible['id'], 'oeuvre-visible', 'Œuvre visible');

        $this->requete('GET', '/api/categories');
        self::assertResponseStatusCodeSame(200);
        $contenu = $this->contenu();
        self::assertSame([['id' => $categorieVisible['id'], 'nom' => 'Visible', 'nombreOeuvres' => 1]], $contenu['items']);
    }

    public function testCreationCategorieSansNomEstRefusee(): void
    {
        $this->requete('POST', '/api/admin/categories', [], $this->jetonCsrf());

        self::assertResponseStatusCodeSame(422);
        self::assertSame(['nomFr'], array_keys($this->contenu()['error']['fields']));
    }

    /**
     * @return array<string, mixed>
     */
    private function creerSerieViaApi(string $slug): array
    {
        $this->requete('POST', '/api/admin/series', ['slug' => $slug, 'titreFr' => ucfirst($slug)], $this->jetonCsrf());
        self::assertResponseStatusCodeSame(201);

        return $this->contenu();
    }

    /**
     * @return array<string, mixed>
     */
    private function creerCategorieViaApi(string $nomFr): array
    {
        $this->requete('POST', '/api/admin/categories', ['nomFr' => $nomFr], $this->jetonCsrf());
        self::assertResponseStatusCodeSame(201);

        return $this->contenu();
    }

    /**
     * @return array<string, mixed>
     */
    private function creerOeuvreDansLaSerie(int $serieId, string $slug, string $titreFr): array
    {
        $this->requete('POST', '/api/admin/oeuvres', ['slug' => $slug, 'titreFr' => $titreFr], $this->jetonCsrf());
        self::assertResponseStatusCodeSame(201);
        $oeuvre = $this->contenu();

        $this->requete('PATCH', '/api/admin/oeuvres/' . $oeuvre['id'], ['serieId' => $serieId], $this->jetonCsrf());
        self::assertResponseStatusCodeSame(200);

        return $oeuvre;
    }

    /**
     * @return array<string, mixed>
     */
    private function creerOeuvrePublieeDansLaSerie(int $serieId, string $slug, string $titreFr): array
    {
        $oeuvre = $this->creerOeuvreDansLaSerie($serieId, $slug, $titreFr);
        $media = $this->creerMedia('Une œuvre de la série');
        $this->requete('PATCH', '/api/admin/oeuvres/' . $oeuvre['id'], ['mediaId' => $media->getId()], $this->jetonCsrf());
        self::assertResponseStatusCodeSame(200);
        $this->requete('POST', '/api/admin/oeuvres/' . $oeuvre['id'] . '/publier', null, $this->jetonCsrf());
        self::assertResponseStatusCodeSame(200);

        return $oeuvre;
    }

    /**
     * @return array<string, mixed>
     */
    private function creerOeuvrePubliee(int $categorieId, string $slug, string $titreFr): array
    {
        $this->requete('POST', '/api/admin/oeuvres', ['slug' => $slug, 'titreFr' => $titreFr, 'categorieIds' => [$categorieId], 'visibleIndex' => true], $this->jetonCsrf());
        self::assertResponseStatusCodeSame(201);
        $oeuvre = $this->contenu();
        $media = $this->creerMedia('Une œuvre');
        $this->requete('PATCH', '/api/admin/oeuvres/' . $oeuvre['id'], ['mediaId' => $media->getId()], $this->jetonCsrf());
        self::assertResponseStatusCodeSame(200);
        $this->requete('POST', '/api/admin/oeuvres/' . $oeuvre['id'] . '/publier', null, $this->jetonCsrf());
        self::assertResponseStatusCodeSame(200);

        return $oeuvre;
    }
}
