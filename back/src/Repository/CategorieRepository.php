<?php

declare(strict_types=1);

namespace App\Repository;

use App\Api\Pagination;
use App\Entity\Categorie;
use App\Enum\StatutPublication;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<Categorie>
 */
final class CategorieRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registre)
    {
        parent::__construct($registre, Categorie::class);
    }

    /**
     * Catégories visibles dans les filtres publics : dansFiltres et associées
     * à au moins une œuvre visible dans l'index. Ordre stable : nom français
     * croissant puis identifiant croissant.
     *
     * @return array{0: list<Categorie>, 1: int}
     */
    public function pagePublique(Pagination $pagination): array
    {
        $qb = $this->createQueryBuilder('c')
            ->join('c.oeuvres', 'o')
            ->where('c.dansFiltres = true')
            ->andWhere('o.statut = :statutPublie')
            ->setParameter('statutPublie', StatutPublication::Publie->value)
            ->andWhere('o.deletedAt IS NULL')
            ->andWhere('o.visibleIndex = true')
            ->groupBy('c.id')
            ->orderBy('c.nomFr', 'ASC')
            ->addOrderBy('c.id', 'ASC')
            ->setFirstResult($pagination->premierResultat())
            ->setMaxResults($pagination->limite);
        $items = $qb->getQuery()->getResult();

        $total = (int) $this->createQueryBuilder('c')
            ->join('c.oeuvres', 'o')
            ->select('COUNT(DISTINCT c.id)')
            ->where('c.dansFiltres = true')
            ->andWhere('o.statut = :statutPublie')
            ->setParameter('statutPublie', StatutPublication::Publie->value)
            ->andWhere('o.deletedAt IS NULL')
            ->andWhere('o.visibleIndex = true')
            ->getQuery()
            ->getSingleScalarResult();

        return [$items, $total];
    }

    /**
     * Liste d'administration, ordre stable : nom français croissant puis
     * identifiant croissant.
     *
     * @return array{0: list<Categorie>, 1: int}
     */
    public function pageAdmin(Pagination $pagination): array
    {
        $items = $this->createQueryBuilder('c')
            ->orderBy('c.nomFr', 'ASC')
            ->addOrderBy('c.id', 'ASC')
            ->setFirstResult($pagination->premierResultat())
            ->setMaxResults($pagination->limite)
            ->getQuery()
            ->getResult();

        $total = (int) $this->createQueryBuilder('c')
            ->select('COUNT(c.id)')
            ->getQuery()
            ->getSingleScalarResult();

        return [$items, $total];
    }
}
