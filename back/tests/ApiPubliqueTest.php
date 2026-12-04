<?php

declare(strict_types=1);

namespace App\Tests;

use App\Enum\StatutPublication;

final class ApiPubliqueTest extends ContratApiTestCase
{
    private int $categorieVisibleId;
    private int $categorieMasqueeId;
    private int $categorieSansVisibleId;

    private function chargerFixtures(): void
    {
        $media = $this->creerMedia('Photographie d’une ligne');

        $categorieVisible = $this->creerCategorie('Paysage');
        $categorieMasquee = $this->creerCategorie('Cachée');
        $categorieMasquee->setDansFiltres(false);
        $categorieSansVisible = $this->creerCategorie('Sans œuvre visible');
        $this->em()->flush();
        $this->categorieVisibleId = $categorieVisible->getId();
        $this->categorieMasqueeId = $categorieMasquee->getId();
        $this->categorieSansVisibleId = $categorieSansVisible->getId();

        $serieLignes = $this->creerSerie('lignes', 'Lignes');
        $serieLignes->setStatut(StatutPublication::Publie)
            ->setVisibleIndex(true)
            ->setProcedeFr('Tirage argentique');

        $oeuvreHorizontale = $this->creerOeuvre('ligne-horizontale', 'Ligne horizontale');
        $oeuvreHorizontale->setStatut(StatutPublication::Publie)
            ->setVisibleIndex(true)
            ->setAnnee(2020)
            ->setOrdreSerie(2)
            ->setMedia($media)
            ->setPrixSurDemande(true)
            ->setNombreRestant(3)
            ->setSerie($serieLignes);
        $oeuvreHorizontale->addCategorie($categorieVisible);
        $oeuvreHorizontale->addCategorie($categorieMasquee);

        $oeuvreCourbe = $this->creerOeuvre('ligne-courbe', 'Ligne courbe');
        $oeuvreCourbe->setStatut(StatutPublication::Publie)
            ->setVisibleIndex(false)
            ->setAnnee(2021)
            ->setOrdreSerie(1)
            ->setSerie($serieLignes);
        $serieLignes->setPieceMaitresse($oeuvreHorizontale);

        $serieFormes = $this->creerSerie('formes', 'Formes');
        $oeuvreCercle = $this->creerOeuvre('cercle', 'Cercle');
        $oeuvreCercle->setStatut(StatutPublication::Publie)
            ->setVisibleIndex(true)
            ->setAnnee(2019)
            ->setSerie($serieFormes);

        $oeuvreCroix = $this->creerOeuvre('croix', 'Croix');
        $oeuvreCroix->setVisibleIndex(true);
        $oeuvreCroix->addCategorie($categorieSansVisible);

        $serieVide = $this->creerSerie('vide', 'Vide');
        $serieVide->setStatut(StatutPublication::Publie)->setVisibleIndex(true);

        $this->em()->flush();
        $this->em()->clear();
    }

    public function testIndexOeuvresNexposeQueLesOeuvresDeLIndex(): void
    {
        $this->chargerFixtures();
        $this->requete('GET', '/api/oeuvres');

        self::assertResponseStatusCodeSame(200);
        $contenu = $this->contenu();
        self::assertSame(['ligne-horizontale', 'cercle'], array_column($contenu['items'], 'slug'));
        self::assertSame(['page' => 1, 'limit' => 20, 'total' => 2, 'pages' => 1], $contenu['pagination']);
    }

    public function testDetailOeuvrePublique(): void
    {
        $this->chargerFixtures();
        $this->requete('GET', '/api/oeuvres/ligne-horizontale');

        self::assertResponseStatusCodeSame(200);
        $oeuvre = $this->contenu();
        self::assertSame('ligne-horizontale', $oeuvre['slug']);
        self::assertSame('Ligne horizontale', $oeuvre['titre']);
        self::assertSame(2020, $oeuvre['annee']);
        self::assertSame(['slug' => 'lignes', 'titre' => 'Lignes'], $oeuvre['serie']);
        self::assertSame([['id' => $this->categorieVisibleId, 'nom' => 'Paysage'], ['id' => $this->categorieMasqueeId, 'nom' => 'Cachée']], $oeuvre['categories']);
        // URL opaque : préfixe, identifiant du média, nom lisible ; aucun
        // fragment du chemin de stockage interne.
        self::assertMatchesRegularExpression('#^/medias/\d+/test\.jpg$#', $oeuvre['media']['url']);
        self::assertStringNotContainsString('supports/', $oeuvre['media']['url']);
        self::assertSame('Photographie d’une ligne', $oeuvre['media']['alt']);
        self::assertSame(['procede' => null, 'iterations' => null, 'tirage' => null, 'format' => null, 'edition' => null], $oeuvre['ficheTechnique']);
        self::assertTrue($oeuvre['prixSurDemande']);
        self::assertNull($oeuvre['prix']);
        self::assertSame(3, $oeuvre['nombreRestant']);
        self::assertNull($oeuvre['seo']);
    }

    public function testDetailRefuseBrouillonEtCorbeilleMaisAccepteMasqueeDeLIndex(): void
    {
        $this->chargerFixtures();

        $this->requete('GET', '/api/oeuvres/croix');
        self::assertResponseStatusCodeSame(404);
        self::assertSame('NOT_FOUND', $this->contenu()['error']['code']);

        $this->requete('GET', '/api/oeuvres/ligne-courbe');
        self::assertResponseStatusCodeSame(200);

        $this->requete('GET', '/api/oeuvres/inconnu');
        self::assertResponseStatusCodeSame(404);
    }

    public function testFiltresDeLIndex(): void
    {
        $this->chargerFixtures();

        $this->requete('GET', '/api/oeuvres?serie=lignes');
        self::assertSame(['ligne-horizontale'], array_column($this->contenu()['items'], 'slug'));

        $this->requete('GET', '/api/oeuvres?serie=formes');
        self::assertSame(['cercle'], array_column($this->contenu()['items'], 'slug'));

        $this->requete('GET', '/api/oeuvres?serie=inconnue');
        self::assertSame([], $this->contenu()['items']);

        $this->requete('GET', '/api/oeuvres?categorie=' . $this->categorieVisibleId);
        self::assertSame(['ligne-horizontale'], array_column($this->contenu()['items'], 'slug'));

        $this->requete('GET', '/api/oeuvres?annee=2019');
        self::assertSame(['cercle'], array_column($this->contenu()['items'], 'slug'));

        $this->requete('GET', '/api/oeuvres?q=igne');
        self::assertSame(['ligne-horizontale'], array_column($this->contenu()['items'], 'slug'));
    }

    public function testFiltresInvalidesSontRefuses(): void
    {
        $this->chargerFixtures();

        $this->requete('GET', '/api/oeuvres?annee=mille-neuf-cent');
        self::assertResponseStatusCodeSame(400);

        $this->requete('GET', '/api/oeuvres?categorie=abc');
        self::assertResponseStatusCodeSame(400);
    }

    public function testIndexSeries(): void
    {
        $this->chargerFixtures();
        $this->requete('GET', '/api/series');

        self::assertResponseStatusCodeSame(200);
        $contenu = $this->contenu();
        self::assertSame(['lignes'], array_column($contenu['items'], 'slug'));
        $serie = $contenu['items'][0];
        self::assertSame('Lignes', $serie['titre']);
        self::assertSame(['debut' => 2020, 'fin' => 2021], $serie['periode']);
        self::assertSame(2, $serie['nombreOeuvres']);
        self::assertSame('ligne-horizontale', $serie['pieceMaitresse']);
        self::assertSame('Tirage argentique', $serie['reperes']['procede']);
    }

    public function testDetailSeriePubliqueAvecSesOeuvresPubliques(): void
    {
        $this->chargerFixtures();

        $this->requete('GET', '/api/series/lignes');
        self::assertResponseStatusCodeSame(200);
        $serie = $this->contenu();
        self::assertSame(['ligne-courbe', 'ligne-horizontale'], array_column($serie['oeuvres'], 'slug'));
        self::assertSame(['debut' => 2020, 'fin' => 2021], $serie['periode']);
        self::assertSame(2, $serie['nombreOeuvres']);

        $this->requete('GET', '/api/series/formes');
        self::assertResponseStatusCodeSame(404);

        $this->requete('GET', '/api/series/vide');
        self::assertResponseStatusCodeSame(404);
    }

    public function testCategoriesFiltreesEtCompteurs(): void
    {
        $this->chargerFixtures();
        $this->requete('GET', '/api/categories');

        self::assertResponseStatusCodeSame(200);
        $contenu = $this->contenu();
        self::assertSame([['id' => $this->categorieVisibleId, 'nom' => 'Paysage', 'nombreOeuvres' => 1]], $contenu['items']);
        self::assertSame(1, $contenu['pagination']['total']);
    }

    public function testPaginationInvalideOuHorsPlage(): void
    {
        $this->chargerFixtures();

        $this->requete('GET', '/api/oeuvres?page=0');
        self::assertResponseStatusCodeSame(400);

        $this->requete('GET', '/api/oeuvres?limit=101');
        self::assertResponseStatusCodeSame(400);

        $this->requete('GET', '/api/oeuvres?limit=abc');
        self::assertResponseStatusCodeSame(400);

        $this->requete('GET', '/api/oeuvres?page=5');
        self::assertResponseStatusCodeSame(200);
        $contenu = $this->contenu();
        self::assertSame([], $contenu['items']);
        self::assertSame(['page' => 5, 'limit' => 20, 'total' => 2, 'pages' => 1], $contenu['pagination']);
    }
}
