<?php

declare(strict_types=1);

namespace App\Repository;

use App\Api\Pagination;
use App\Entity\Categorie;
use App\Entity\Media;
use App\Entity\Oeuvre;
use App\Entity\Serie;
use App\Enum\StatutPublication;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\ORM\QueryBuilder;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<Oeuvre>
 */
final class OeuvreRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registre)
    {
        parent::__construct($registre, Oeuvre::class);
    }

    public function trouverParSlugPublique(string $slug): ?Oeuvre
    {
        $qb = $this->createQueryBuilder('o')
            ->leftJoin('o.serie', 's')->addSelect('s')
            ->leftJoin('o.media', 'm')->addSelect('m')
            ->where('o.slug = :slug')
            ->setParameter('slug', $slug);
        $this->ajouterConditionsPubliques($qb, 'o');

        return $qb->getQuery()->getOneOrNullResult();
    }

    public function slugPris(string $slug, ?int $idIgnore): bool
    {
        $qb = $this->createQueryBuilder('o')
            ->select('COUNT(o.id)')
            ->where('o.slug = :slug')
            ->setParameter('slug', $slug);
        if ($idIgnore !== null) {
            $qb->andWhere('o.id != :idIgnore')->setParameter('idIgnore', $idIgnore);
        }

        return ((int) $qb->getQuery()->getSingleScalarResult()) > 0;
    }

    /**
     * Œuvres visibles dans l'index public : publiées, non supprimées et
     * visibleIndex, avec les filtres du contrat. Ordre stable : ordreIndex
     * croissant puis identifiant croissant.
     *
     * @return array{0: list<Oeuvre>, 1: int}
     */
    public function pagePublique(
        Pagination $pagination,
        ?string $serieSlug = null,
        ?int $categorieId = null,
        ?int $annee = null,
        ?string $q = null,
    ): array {
        $qb = $this->requetePubliqueFiltree($serieSlug, $categorieId, $annee, $q)
            ->addSelect('s')
            ->leftJoin('o.media', 'm')->addSelect('m')
            ->orderBy('o.ordreIndex', 'ASC')
            ->addOrderBy('o.id', 'ASC')
            ->setFirstResult($pagination->premierResultat())
            ->setMaxResults($pagination->limite);
        $items = $qb->getQuery()->getResult();

        $total = (int) $this->requetePubliqueFiltree($serieSlug, $categorieId, $annee, $q)
            ->select('COUNT(DISTINCT o.id)')
            ->getQuery()
            ->getSingleScalarResult();

        return [$items, $total];
    }

    /**
     * Liste d'administration, hors corbeille par défaut. Ordre stable :
     * ordreIndex croissant puis identifiant croissant.
     *
     * @return array{0: list<Oeuvre>, 1: int}
     */
    public function pageAdmin(
        Pagination $pagination,
        ?StatutPublication $statut = null,
        ?int $serieId = null,
        ?int $categorieId = null,
        ?int $annee = null,
        ?string $q = null,
        bool $corbeille = false,
    ): array {
        $qb = $this->createQueryBuilder('o')
            ->andWhere($corbeille ? 'o.deletedAt IS NOT NULL' : 'o.deletedAt IS NULL');

        if ($statut !== null) {
            $qb->andWhere('o.statut = :statut')->setParameter('statut', $statut->value);
        }
        if ($serieId !== null) {
            $qb->andWhere('o.serie = :serieId')->setParameter('serieId', $serieId);
        }
        if ($categorieId !== null) {
            $categorie = $this->getEntityManager()->find(Categorie::class, $categorieId);
            if ($categorie === null) {
                $qb->andWhere('1 = 0');
            } else {
                $qb->andWhere($qb->expr()->isMemberOf(':categorie', 'o.categories'))
                    ->setParameter('categorie', $categorie);
            }
        }
        if ($annee !== null) {
            $qb->andWhere('o.annee = :annee')->setParameter('annee', $annee);
        }
        if ($q !== null && $q !== '') {
            $qb->andWhere('o.titreFr LIKE :q')->setParameter('q', '%' . addcslashes($q, '\%_') . '%');
        }

        $qb->orderBy('o.ordreIndex', 'ASC')
            ->addOrderBy('o.id', 'ASC')
            ->setFirstResult($pagination->premierResultat())
            ->setMaxResults($pagination->limite);
        $items = $qb->select('o')->getQuery()->getResult();

        $qbTotal = $this->createQueryBuilder('o')
            ->andWhere($corbeille ? 'o.deletedAt IS NOT NULL' : 'o.deletedAt IS NULL');
        if ($statut !== null) {
            $qbTotal->andWhere('o.statut = :statut')->setParameter('statut', $statut->value);
        }
        if ($serieId !== null) {
            $qbTotal->andWhere('o.serie = :serieId')->setParameter('serieId', $serieId);
        }
        if ($categorieId !== null) {
            $categorie = $this->getEntityManager()->find(Categorie::class, $categorieId);
            if ($categorie === null) {
                $qbTotal->andWhere('1 = 0');
            } else {
                $qbTotal->andWhere($qbTotal->expr()->isMemberOf(':categorie', 'o.categories'))
                    ->setParameter('categorie', $categorie);
            }
        }
        if ($annee !== null) {
            $qbTotal->andWhere('o.annee = :annee')->setParameter('annee', $annee);
        }
        if ($q !== null && $q !== '') {
            $qbTotal->andWhere('o.titreFr LIKE :q')->setParameter('q', '%' . addcslashes($q, '\%_') . '%');
        }
        $total = (int) $qbTotal->select('COUNT(o.id)')->getQuery()->getSingleScalarResult();

        return [$items, $total];
    }

    /**
     * Œuvres publiques d'une série, ordonnées par ordreSerie puis identifiant.
     *
     * @return list<Oeuvre>
     */
    public function oeuvresPubliques(Serie $serie): array
    {
        $qb = $this->createQueryBuilder('o')
            ->where('o.serie = :serie')
            ->setParameter('serie', $serie->getId());
        $this->ajouterConditionsPubliques($qb, 'o');

        return $qb->orderBy('o.ordreSerie', 'ASC')
            ->addOrderBy('o.id', 'ASC')
            ->getQuery()
            ->getResult();
    }

    public function nombrePubliques(Serie $serie): int
    {
        $qb = $this->createQueryBuilder('o')
            ->select('COUNT(o.id)')
            ->where('o.serie = :serie')
            ->setParameter('serie', $serie->getId());
        $this->ajouterConditionsPubliques($qb, 'o');

        return (int) $qb->getQuery()->getSingleScalarResult();
    }

    /**
     * Période et nombre d'œuvres publiques par série, pour les représentations
     * publiques des listes.
     *
     * @param list<int> $serieIds
     *
     * @return array<int, array{debut: ?int, fin: ?int, nombre: int}>
     */
    public function agregatsParSerie(array $serieIds): array
    {
        if ($serieIds === []) {
            return [];
        }

        $qb = $this->createQueryBuilder('o')
            ->select('IDENTITY(o.serie) AS serieId', 'MIN(o.annee) AS debut', 'MAX(o.annee) AS fin', 'COUNT(o.id) AS nombre')
            ->where('o.serie IN (:ids)')
            ->setParameter('ids', $serieIds);
        $this->ajouterConditionsPubliques($qb, 'o');

        $agregats = [];
        foreach ($qb->getQuery()->getArrayResult() as $ligne) {
            $agregats[(int) $ligne['serieId']] = [
                'debut' => $ligne['debut'] === null ? null : (int) $ligne['debut'],
                'fin' => $ligne['fin'] === null ? null : (int) $ligne['fin'],
                'nombre' => (int) $ligne['nombre'],
            ];
        }

        return $agregats;
    }

    /**
     * Nombre d'œuvres visibles dans l'index par catégorie, base des filtres
     * publics et de leurs compteurs.
     *
     * @param list<int> $categorieIds
     *
     * @return array<int, int>
     */
    public function nombresParCategorie(array $categorieIds): array
    {
        if ($categorieIds === []) {
            return [];
        }

        $qb = $this->createQueryBuilder('o')
            ->join('o.categories', 'c')
            ->select('c.id AS categorieId', 'COUNT(DISTINCT o.id) AS nombre')
            ->where('c.id IN (:ids)')
            ->setParameter('ids', $categorieIds)
            ->andWhere('o.visibleIndex = true');
        $this->ajouterConditionsPubliques($qb, 'o');

        $nombres = [];
        foreach ($qb->getQuery()->getArrayResult() as $ligne) {
            $nombres[(int) $ligne['categorieId']] = (int) $ligne['nombre'];
        }

        return $nombres;
    }

    /**
     * Slugs des œuvres qui référencent ce média, corbeille comprise : base du
     * refus de suppression d'un média encore utilisé.
     *
     * @return list<string>
     */
    public function slugsUtilisantLeMedia(Media $media, int $limite = 20): array
    {
        return array_column(
            $this->createQueryBuilder('o')
                ->select('o.slug')
                ->where('o.media = :media')
                ->setParameter('media', $media->getId())
                ->orderBy('o.id', 'ASC')
                ->setMaxResults($limite)
                ->getQuery()
                ->getScalarResult(),
            'slug',
        );
    }

    public function nombreUtilisationsDuMedia(Media $media): int
    {
        return (int) $this->createQueryBuilder('o')
            ->select('COUNT(o.id)')
            ->where('o.media = :media')
            ->setParameter('media', $media->getId())
            ->getQuery()
            ->getSingleScalarResult();
    }

    /**
     * Un média n'est servi publiquement que s'il illustre au moins une œuvre
     * publique : publiée et hors corbeille.
     */
    public function mediaIllustreUneOeuvrePublique(Media $media): bool
    {
        $qb = $this->createQueryBuilder('o')
            ->select('COUNT(o.id)')
            ->where('o.media = :media')
            ->setParameter('media', $media->getId());
        $this->ajouterConditionsPubliques($qb, 'o');

        return ((int) $qb->getQuery()->getSingleScalarResult()) > 0;
    }

    private function requetePubliqueFiltree(?string $serieSlug, ?int $categorieId, ?int $annee, ?string $q): QueryBuilder
    {
        $qb = $this->createQueryBuilder('o')->leftJoin('o.serie', 's');
        $this->ajouterConditionsPubliques($qb, 'o');
        $qb->andWhere('o.visibleIndex = true');

        if ($serieSlug !== null) {
            $qb->andWhere('s.slug = :serieSlug')->setParameter('serieSlug', $serieSlug);
        }
        if ($categorieId !== null) {
            $categorie = $this->getEntityManager()->find(Categorie::class, $categorieId);
            if ($categorie === null) {
                $qb->andWhere('1 = 0');
            } else {
                $qb->andWhere($qb->expr()->isMemberOf(':categorie', 'o.categories'))
                    ->setParameter('categorie', $categorie);
            }
        }
        if ($annee !== null) {
            $qb->andWhere('o.annee = :annee')->setParameter('annee', $annee);
        }
        if ($q !== null && $q !== '') {
            $qb->andWhere('o.titreFr LIKE :q')->setParameter('q', '%' . addcslashes($q, '\%_') . '%');
        }

        return $qb;
    }

    private function ajouterConditionsPubliques(QueryBuilder $qb, string $alias): void
    {
        $qb->andWhere($alias . '.statut = :statutPublie')
            ->andWhere($alias . '.deletedAt IS NULL')
            ->setParameter('statutPublie', StatutPublication::Publie->value);
    }
}
