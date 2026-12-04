<?php

declare(strict_types=1);

namespace App\Tests;

/**
 * Refus d'accès aux routes d'administration sans session : la protection est
 * appliquée côté Symfony, indépendamment de l'interface.
 */
final class AccesAdministrationApiTest extends ContratApiTestCase
{
    /**
     * @return iterable<string, array{string, string}>
     */
    public static function routesProtegees(): iterable
    {
        yield 'liste des œuvres' => ['GET', '/api/admin/oeuvres'];
        yield 'création d’œuvre' => ['POST', '/api/admin/oeuvres'];
        yield 'fiche d’œuvre' => ['GET', '/api/admin/oeuvres/1'];
        yield 'modification d’œuvre' => ['PATCH', '/api/admin/oeuvres/1'];
        yield 'publication d’œuvre' => ['POST', '/api/admin/oeuvres/1/publier'];
        yield 'dépublication d’œuvre' => ['POST', '/api/admin/oeuvres/1/depublier'];
        yield 'mise à la corbeille' => ['DELETE', '/api/admin/oeuvres/1'];
        yield 'restauration' => ['POST', '/api/admin/oeuvres/1/restaurer'];
        yield 'liste des séries' => ['GET', '/api/admin/series'];
        yield 'création de série' => ['POST', '/api/admin/series'];
        yield 'modification de série' => ['PATCH', '/api/admin/series/1'];
        yield 'suppression de série' => ['DELETE', '/api/admin/series/1'];
        yield 'liste des catégories' => ['GET', '/api/admin/categories'];
        yield 'création de catégorie' => ['POST', '/api/admin/categories'];
        yield 'modification de catégorie' => ['PATCH', '/api/admin/categories/1'];
        yield 'suppression de catégorie' => ['DELETE', '/api/admin/categories/1'];
        yield 'liste des médias' => ['GET', '/api/admin/medias'];
        yield 'dépôt de média' => ['POST', '/api/admin/medias'];
        yield 'fiche de média' => ['GET', '/api/admin/medias/1'];
        yield 'modification de média' => ['PATCH', '/api/admin/medias/1'];
        yield 'suppression de média' => ['DELETE', '/api/admin/medias/1'];
        yield 'aperçu du fichier' => ['GET', '/api/admin/medias/1/fichier'];
        yield 'liste des films' => ['GET', '/api/admin/films'];
        yield 'création de film' => ['POST', '/api/admin/films'];
        yield 'fiche de film' => ['GET', '/api/admin/films/1'];
        yield 'modification de film' => ['PATCH', '/api/admin/films/1'];
        yield 'publication de film' => ['POST', '/api/admin/films/1/publier'];
        yield 'dépublication de film' => ['POST', '/api/admin/films/1/depublier'];
        yield 'suppression de film' => ['DELETE', '/api/admin/films/1'];
        yield 'dépôt de sous-titre' => ['POST', '/api/admin/films/1/sous-titres/fr'];
        yield 'suppression de sous-titre' => ['DELETE', '/api/admin/films/1/sous-titres/fr'];
    }

    #[\PHPUnit\Framework\Attributes\DataProvider('routesProtegees')]
    public function testSansSessionLesRoutesDAdministrationSontRefusees(string $methode, string $uri): void
    {
        $this->requete($methode, $uri, $methode === 'GET' || $methode === 'DELETE' ? null : []);

        self::assertResponseStatusCodeSame(401);
        self::assertSame('Session requise.', $this->contenu()['message']);
    }

    public function testLesRoutesPubliquesRestentAnonymes(): void
    {
        foreach (['/api/oeuvres', '/api/series', '/api/categories', '/api/films'] as $uri) {
            $this->requete('GET', $uri);
            self::assertResponseStatusCodeSame(200);
        }
    }

    /**
     * La route de fichier est anonyme par construction : elle ne demande pas de
     * session, mais ne sert que les médias d'une œuvre publique.
     */
    public function testLesRoutesDeFichiersSontAnonymesEtRepondent404SansContenuPublie(): void
    {
        foreach (['/medias/1/quelconque.jpg', '/sous-titres/1/fr.vtt'] as $uri) {
            $this->requete('GET', $uri);
            self::assertResponseStatusCodeSame(404);
            self::assertSame('NOT_FOUND', $this->contenu()['error']['code']);
        }
    }
}
