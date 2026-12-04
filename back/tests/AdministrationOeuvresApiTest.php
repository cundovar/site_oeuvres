<?php

declare(strict_types=1);

namespace App\Tests;

use App\Enum\StatutPublication;

final class AdministrationOeuvresApiTest extends ContratApiTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->connecterAdmin();
    }

    public function testMutationSansJetonCsrfEstRefusee(): void
    {
        $this->requete('POST', '/api/admin/oeuvres', ['slug' => 'essai', 'titreFr' => 'Essai']);

        self::assertResponseStatusCodeSame(403);
    }

    public function testCreationEtLecture(): void
    {
        $this->requete('POST', '/api/admin/oeuvres', ['slug' => 'maree-basse', 'titreFr' => 'Marée basse'], $this->jetonCsrf());

        self::assertResponseStatusCodeSame(201);
        $reponse = $this->client()->getResponse();
        $oeuvre = $this->contenu();
        self::assertSame('maree-basse', $oeuvre['slug']);
        self::assertSame('Marée basse', $oeuvre['titreFr']);
        self::assertSame('brouillon', $oeuvre['statut']);
        self::assertFalse($oeuvre['visibleIndex']);
        self::assertFalse($oeuvre['miseEnAvant']);
        self::assertNull($oeuvre['deletedAt']);
        self::assertNotNull($oeuvre['createdAt']);
        self::assertSame('/api/admin/oeuvres/' . $oeuvre['id'], $reponse->headers->get('Location'));

        $this->requete('GET', $reponse->headers->get('Location'));
        self::assertResponseStatusCodeSame(200);
        self::assertSame($oeuvre['id'], $this->contenu()['id']);
    }

    public function testCreationSansChampsRequisEstRefusee(): void
    {
        $this->requete('POST', '/api/admin/oeuvres', ['titreEn' => 'Nope'], $this->jetonCsrf());

        self::assertResponseStatusCodeSame(422);
        $erreur = $this->contenu()['error'];
        self::assertSame('VALIDATION_FAILED', $erreur['code']);
        self::assertSame(['slug', 'titreFr'], array_keys($erreur['fields']));
    }

    public function testSlugNonConformeEstRefuse(): void
    {
        foreach (['Maree-Basse', 'marée-basse', 'maree basse', '-maree', 'maree--basse'] as $slug) {
            $this->requete('POST', '/api/admin/oeuvres', ['slug' => $slug, 'titreFr' => 'Marée basse'], $this->jetonCsrf());
            self::assertResponseStatusCodeSame(422);
            self::assertArrayHasKey('slug', $this->contenu()['error']['fields']);
        }
    }

    public function testCorpsNonJsonEstRefuse(): void
    {
        $this->requeteBrute('POST', '/api/admin/oeuvres', 'pas du json', $this->jetonCsrf());

        self::assertResponseStatusCodeSame(400);
        self::assertSame('INVALID_REQUEST', $this->contenu()['error']['code']);
    }

    public function testModificationPartielle(): void
    {
        $id = $this->creerViaApi('composition', 'Composition')['id'];

        $this->requete('PATCH', '/api/admin/oeuvres/' . $id, [
            'titreEn' => 'Composition',
            'presentationFr' => 'Une composition.',
            'annee' => 2024,
            'ordreIndex' => 2,
            'prix' => '1200.50',
            'nombreRestant' => 4,
        ], $this->jetonCsrf());

        self::assertResponseStatusCodeSame(200);
        $oeuvre = $this->contenu();
        self::assertSame('Composition', $oeuvre['titreEn']);
        self::assertSame('Une composition.', $oeuvre['presentationFr']);
        self::assertSame(2024, $oeuvre['annee']);
        self::assertSame(2, $oeuvre['ordreIndex']);
        self::assertSame('1200.50', $oeuvre['prix']);
        self::assertSame(4, $oeuvre['nombreRestant']);

        $this->requete('PATCH', '/api/admin/oeuvres/' . $id, ['presentationFr' => null], $this->jetonCsrf());
        self::assertResponseStatusCodeSame(200);
        $oeuvre = $this->contenu();
        self::assertNull($oeuvre['presentationFr']);
        self::assertSame('Composition', $oeuvre['titreEn']);
        self::assertSame(2024, $oeuvre['annee']);
    }

    public function testRelationsEtValeursInvalidesSontRefusees(): void
    {
        $id = $this->creerViaApi('relation', 'Relation')['id'];

        $this->requete('PATCH', '/api/admin/oeuvres/' . $id, ['serieId' => 99999], $this->jetonCsrf());
        self::assertResponseStatusCodeSame(422);
        self::assertArrayHasKey('serieId', $this->contenu()['error']['fields']);

        $this->requete('PATCH', '/api/admin/oeuvres/' . $id, ['categorieIds' => [99999]], $this->jetonCsrf());
        self::assertResponseStatusCodeSame(422);
        self::assertArrayHasKey('categorieIds', $this->contenu()['error']['fields']);

        $this->requete('PATCH', '/api/admin/oeuvres/' . $id, ['mediaId' => 99999], $this->jetonCsrf());
        self::assertResponseStatusCodeSame(422);
        self::assertArrayHasKey('mediaId', $this->contenu()['error']['fields']);

        $this->requete('PATCH', '/api/admin/oeuvres/' . $id, ['prix' => 'beaucoup'], $this->jetonCsrf());
        self::assertResponseStatusCodeSame(422);
        self::assertArrayHasKey('prix', $this->contenu()['error']['fields']);

        $this->requete('PATCH', '/api/admin/oeuvres/' . $id, ['annee' => 'récemment'], $this->jetonCsrf());
        self::assertResponseStatusCodeSame(422);
        self::assertArrayHasKey('annee', $this->contenu()['error']['fields']);
    }

    public function testUneValeurRefuseeNestPasEcriteSurLOeuvre(): void
    {
        $id = $this->creerViaApi('intacte', 'Intacte')['id'];
        $this->requete('PATCH', '/api/admin/oeuvres/' . $id, ['presentationFr' => 'Texte conservé.'], $this->jetonCsrf());
        self::assertResponseStatusCodeSame(200);

        $this->requete('PATCH', '/api/admin/oeuvres/' . $id, [
            'presentationFr' => 42,
            'titreEn' => str_repeat('a', 201),
        ], $this->jetonCsrf());
        self::assertResponseStatusCodeSame(422);
        self::assertSame(['titreEn', 'presentationFr'], array_keys($this->contenu()['error']['fields']));

        $this->requete('GET', '/api/admin/oeuvres/' . $id);
        $oeuvre = $this->contenu();
        self::assertSame('Texte conservé.', $oeuvre['presentationFr']);
        self::assertNull($oeuvre['titreEn']);
    }

    public function testConflitDeSlug(): void
    {
        $this->creerViaApi('deja-pris', 'Déjà pris');
        $autre = $this->creerViaApi('autre', 'Autre');

        $this->requete('PATCH', '/api/admin/oeuvres/' . $autre['id'], ['slug' => 'deja-pris'], $this->jetonCsrf());

        self::assertResponseStatusCodeSame(409);
        self::assertSame('CONFLICT', $this->contenu()['error']['code']);
    }

    public function testPublicationRequiertImageAvecAltFrancais(): void
    {
        $id = $this->creerViaApi('a-publier', 'À publier')['id'];

        $this->requete('POST', '/api/admin/oeuvres/' . $id . '/publier', null, $this->jetonCsrf());
        self::assertResponseStatusCodeSame(422);
        self::assertArrayHasKey('mediaId', $this->contenu()['error']['fields']);

        $media = $this->creerMedia('Une lumière rasante');
        $this->requete('PATCH', '/api/admin/oeuvres/' . $id, ['mediaId' => $media->getId(), 'visibleIndex' => true], $this->jetonCsrf());
        self::assertResponseStatusCodeSame(200);

        $this->requete('POST', '/api/admin/oeuvres/' . $id . '/publier', null, $this->jetonCsrf());
        self::assertResponseStatusCodeSame(200);
        self::assertSame('publie', $this->contenu()['statut']);

        $this->requete('GET', '/api/oeuvres/a-publier');
        self::assertResponseStatusCodeSame(200);
    }

    public function testDepublicationRendLOeuvreInaccessiblePubliquement(): void
    {
        $id = $this->creerViaApi('temporaire', 'Temporaire')['id'];
        $media = $this->creerMedia('Une œuvre temporaire');
        $this->requete('PATCH', '/api/admin/oeuvres/' . $id, ['mediaId' => $media->getId()], $this->jetonCsrf());
        $this->requete('POST', '/api/admin/oeuvres/' . $id . '/publier', null, $this->jetonCsrf());
        self::assertResponseStatusCodeSame(200);

        $this->requete('POST', '/api/admin/oeuvres/' . $id . '/depublier', null, $this->jetonCsrf());
        self::assertResponseStatusCodeSame(200);
        self::assertSame('brouillon', $this->contenu()['statut']);

        $this->requete('GET', '/api/oeuvres/temporaire');
        self::assertResponseStatusCodeSame(404);
    }

    public function testCorbeilleRestaurationEtListes(): void
    {
        $id = $this->creerViaApi('mise-au-rebut', 'Mise au rebut')['id'];
        $media = $this->creerMedia('Une œuvre au rebut');
        $this->requete('PATCH', '/api/admin/oeuvres/' . $id, ['mediaId' => $media->getId(), 'visibleIndex' => true], $this->jetonCsrf());
        $this->requete('POST', '/api/admin/oeuvres/' . $id . '/publier', null, $this->jetonCsrf());

        $this->requete('DELETE', '/api/admin/oeuvres/' . $id, null, $this->jetonCsrf());
        self::assertResponseStatusCodeSame(204);

        $this->requete('GET', '/api/admin/oeuvres/' . $id);
        self::assertResponseStatusCodeSame(200);
        self::assertNotNull($this->contenu()['deletedAt']);

        $this->requete('GET', '/api/oeuvres/mise-au-rebut');
        self::assertResponseStatusCodeSame(404);

        $this->requete('GET', '/api/admin/oeuvres?corbeille=true');
        self::assertSame(['mise-au-rebut'], array_column($this->contenu()['items'], 'slug'));

        $this->requete('POST', '/api/admin/oeuvres/' . $id . '/publier', null, $this->jetonCsrf());
        self::assertResponseStatusCodeSame(422);
        self::assertArrayHasKey('corbeille', $this->contenu()['error']['fields']);

        $this->requete('POST', '/api/admin/oeuvres/' . $id . '/restaurer', null, $this->jetonCsrf());
        self::assertResponseStatusCodeSame(204);

        $this->requete('GET', '/api/admin/oeuvres/' . $id);
        self::assertNull($this->contenu()['deletedAt']);
    }

    public function testMiseEnAvantRemplaceLaPrecedente(): void
    {
        $premiere = $this->creerViaApi('premiere', 'Première');
        $seconde = $this->creerViaApi('seconde', 'Seconde');

        $this->requete('PATCH', '/api/admin/oeuvres/' . $premiere['id'], ['miseEnAvant' => true], $this->jetonCsrf());
        self::assertResponseStatusCodeSame(200);
        self::assertTrue($this->contenu()['miseEnAvant']);

        $this->requete('PATCH', '/api/admin/oeuvres/' . $seconde['id'], ['miseEnAvant' => true], $this->jetonCsrf());
        self::assertResponseStatusCodeSame(200);

        $this->requete('GET', '/api/admin/oeuvres/' . $premiere['id']);
        self::assertFalse($this->contenu()['miseEnAvant']);
    }

    public function testListeFiltresDAdministration(): void
    {
        $serie = $this->creerSerie('collection', 'Collection');
        $alpha = $this->creerOeuvre('alpha', 'Alpha');
        $alpha->setSerie($serie);
        $beta = $this->creerOeuvre('beta', 'Beta');
        $beta->setStatut(StatutPublication::Publie)->setAnnee(2021);
        $gamma = $this->creerOeuvre('gamma', 'Gamma');
        $gamma->mettreALaCorbeille();
        $this->em()->flush();
        $this->em()->clear();

        $this->requete('GET', '/api/admin/oeuvres');
        self::assertResponseStatusCodeSame(200);
        self::assertSame(['alpha', 'beta'], array_column($this->contenu()['items'], 'slug'));

        $this->requete('GET', '/api/admin/oeuvres?statut=brouillon');
        self::assertSame(['alpha'], array_column($this->contenu()['items'], 'slug'));

        $this->requete('GET', '/api/admin/oeuvres?statut=inconnu');
        self::assertResponseStatusCodeSame(400);

        $this->requete('GET', '/api/admin/oeuvres?q=alp');
        self::assertSame(['alpha'], array_column($this->contenu()['items'], 'slug'));

        $this->requete('GET', '/api/admin/oeuvres?annee=2021');
        self::assertSame(['beta'], array_column($this->contenu()['items'], 'slug'));

        $this->requete('GET', '/api/admin/oeuvres?serieId=' . $serie->getId());
        self::assertSame(['alpha'], array_column($this->contenu()['items'], 'slug'));

        $this->requete('GET', '/api/admin/oeuvres?corbeille=true');
        self::assertSame(['gamma'], array_column($this->contenu()['items'], 'slug'));

        $this->requete('GET', '/api/admin/oeuvres?page=abc');
        self::assertResponseStatusCodeSame(400);
    }

    /**
     * @return array<string, mixed>
     */
    private function creerViaApi(string $slug, string $titreFr): array
    {
        $this->requete('POST', '/api/admin/oeuvres', ['slug' => $slug, 'titreFr' => $titreFr], $this->jetonCsrf());
        self::assertResponseStatusCodeSame(201);

        return $this->contenu();
    }
}
