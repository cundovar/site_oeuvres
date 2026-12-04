<?php

declare(strict_types=1);

namespace App\Repository;

use App\Api\Pagination;
use App\Entity\Oeuvre;
use App\Entity\Serie;
use App\Enum\StatutPublication;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<Serie>
 */
final class SerieRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registre)
    {
        parent::__construct($registre, Serie::class);
    }

    /**
     * Série accessible publiquement par son slug : publiée et contenant au
     * moins une œuvre publique.
     */
    public function trouverParSlugPublique(string $slug): ?Serie
    {
        $qb = $this->createQueryBuilder('s')
            ->where('s.slug = :slug')
            ->setParameter('slug', $slug)
            ->andWhere('s.statut = :statutPublie')
            ->setParameter('statutPublie', StatutPublication::Publie->value)
            ->andWhere($this->conditionOeuvrePubliqueExiste());

        return $qb->getQuery()->getOneOrNullResult();
    }

    /**
     * Séries de l'index public : publiées, visibleIndex et contenant au moins
     * une œuvre publique. Ordre stable : ordreIndex croissant puis
     * identifiant croissant.
     *
     * @return array{0: list<Serie>, 1: int}
     */
    public function pagePublique(Pagination $pagination): array
    {
        $qb = $this->createQueryBuilder('s')
            ->join('s.oeuvres', 'o')
            ->where('s.statut = :statutPublie')
            ->setParameter('statutPublie', StatutPublication::Publie->value)
            ->andWhere('s.visibleIndex = true')
            ->andWhere('o.statut = :statutPublie')
            ->andWhere('o.deletedAt IS NULL')
            ->groupBy('s.id')
            ->orderBy('s.ordreIndex', 'ASC')
            ->addOrderBy('s.id', 'ASC')
            ->setFirstResult($pagination->premierResultat())
            ->setMaxResults($pagination->limite);
        $items = $qb->getQuery()->getResult();

        $total = (int) $this->createQueryBuilder('s')
            ->join('s.oeuvres', 'o')
            ->select('COUNT(DISTINCT s.id)')
            ->where('s.statut = :statutPublie')
            ->setParameter('statutPublie', StatutPublication::Publie->value)
            ->andWhere('s.visibleIndex = true')
            ->andWhere('o.statut = :statutPublie')
            ->andWhere('o.deletedAt IS NULL')
            ->getQuery()
            ->getSingleScalarResult();

        return [$items, $total];
    }

    /**
     * Liste d'administration, ordre stable : ordreIndex croissant puis
     * identifiant croissant.
     *
     * @return array{0: list<Serie>, 1: int}
     */
    public function pageAdmin(Pagination $pagination): array
    {
        $items = $this->createQueryBuilder('s')
            ->orderBy('s.ordreIndex', 'ASC')
            ->addOrderBy('s.id', 'ASC')
            ->setFirstResult($pagination->premierResultat())
            ->setMaxResults($pagination->limite)
            ->getQuery()
            ->getResult();

        $total = (int) $this->createQueryBuilder('s')
            ->select('COUNT(s.id)')
            ->getQuery()
            ->getSingleScalarResult();

        return [$items, $total];
    }

    public function slugPris(string $slug, ?int $idIgnore): bool
    {
        $qb = $this->createQueryBuilder('s')
            ->select('COUNT(s.id)')
            ->where('s.slug = :slug')
            ->setParameter('slug', $slug);
        if ($idIgnore !== null) {
            $qb->andWhere('s.id != :idIgnore')->setParameter('idIgnore', $idIgnore);
        }

        return ((int) $qb->getQuery()->getSingleScalarResult()) > 0;
    }

    private function conditionOeuvrePubliqueExiste(): string
    {
        $sousRequete = $this->getEntityManager()->createQueryBuilder()
            ->select('o.id')
            ->from(Oeuvre::class, 'o')
            ->where('o.serie = s.id')
            ->andWhere('o.statut = :statutPublie')
            ->andWhere('o.deletedAt IS NULL');

        return sprintf('EXISTS(%s)', $sousRequete->getDQL());
    }
}
