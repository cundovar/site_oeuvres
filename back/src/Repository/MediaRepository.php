<?php

declare(strict_types=1);

namespace App\Repository;

use App\Api\Pagination;
use App\Entity\Media;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<Media>
 */
final class MediaRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registre)
    {
        parent::__construct($registre, Media::class);
    }

    /**
     * Liste d'administration, du plus récent au plus ancien. Ordre stable :
     * date de création décroissante puis identifiant décroissant.
     *
     * @return array{0: list<Media>, 1: int}
     */
    public function pageAdmin(Pagination $pagination): array
    {
        $items = $this->createQueryBuilder('m')
            ->orderBy('m.createdAt', 'DESC')
            ->addOrderBy('m.id', 'DESC')
            ->setFirstResult($pagination->premierResultat())
            ->setMaxResults($pagination->limite)
            ->getQuery()
            ->getResult();

        $total = (int) $this->createQueryBuilder('m')
            ->select('COUNT(m.id)')
            ->getQuery()
            ->getSingleScalarResult();

        return [$items, $total];
    }
}
