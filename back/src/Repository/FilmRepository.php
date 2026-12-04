<?php

declare(strict_types=1);

namespace App\Repository;

use App\Api\Pagination;
use App\Entity\Film;
use App\Entity\Media;
use App\Enum\StatutPublication;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\ORM\QueryBuilder;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<Film>
 */
final class FilmRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registre)
    {
        parent::__construct($registre, Film::class);
    }

    public function trouverParSlugPublique(string $slug): ?Film
    {
        $qb = $this->createQueryBuilder('f')
            ->where('f.slug = :slug')
            ->setParameter('slug', $slug)
            ->andWhere('f.statut = :statutPublie')
            ->setParameter('statutPublie', StatutPublication::Publie->value);

        return $qb->getQuery()->getOneOrNullResult();
    }

    public function slugPris(string $slug, ?int $idIgnore): bool
    {
        $qb = $this->createQueryBuilder('f')
            ->select('COUNT(f.id)')
            ->where('f.slug = :slug')
            ->setParameter('slug', $slug);
        if ($idIgnore !== null) {
            $qb->andWhere('f.id != :idIgnore')->setParameter('idIgnore', $idIgnore);
        }

        return ((int) $qb->getQuery()->getSingleScalarResult()) > 0;
    }

    /**
     * Films de l'index public : publiés et visibles dans l'index. Ordre stable :
     * ordreIndex croissant puis identifiant croissant.
     *
     * @return array{0: list<Film>, 1: int}
     */
    public function pagePublique(Pagination $pagination): array
    {
        $items = $this->requeteIndexPublic()
            ->setFirstResult($pagination->premierResultat())
            ->setMaxResults($pagination->limite)
            ->getQuery()
            ->getResult();

        $total = (int) $this->requeteIndexPublic()
            ->select('COUNT(f.id)')
            ->resetDQLPart('orderBy')
            ->getQuery()
            ->getSingleScalarResult();

        return [$items, $total];
    }

    /**
     * Film suivant dans l'ordre d'affichage public, en revenant au premier
     * après le dernier. Renvoie null si le film donné est le seul public.
     * L'ordre de référence est celui de l'index public.
     */
    public function suivantDansLIndex(Film $film): ?Film
    {
        /** @var list<Film> $films */
        $films = $this->requeteIndexPublic()->getQuery()->getResult();
        if (count($films) < 2) {
            return null;
        }

        foreach ($films as $position => $candidat) {
            if ($candidat->getId() === $film->getId()) {
                return $films[($position + 1) % count($films)];
            }
        }

        // Le film n'est pas dans l'index (publié mais masqué) : proposer le premier.
        return $films[0];
    }

    /**
     * Liste d'administration. Ordre stable : ordreIndex croissant puis
     * identifiant croissant.
     *
     * @return array{0: list<Film>, 1: int}
     */
    public function pageAdmin(Pagination $pagination, ?StatutPublication $statut = null, ?string $q = null): array
    {
        $items = $this->requeteAdmin($statut, $q)
            ->orderBy('f.ordreIndex', 'ASC')
            ->addOrderBy('f.id', 'ASC')
            ->setFirstResult($pagination->premierResultat())
            ->setMaxResults($pagination->limite)
            ->getQuery()
            ->getResult();

        $total = (int) $this->requeteAdmin($statut, $q)
            ->select('COUNT(f.id)')
            ->getQuery()
            ->getSingleScalarResult();

        return [$items, $total];
    }

    /**
     * Slugs des films qui utilisent ce média, comme affiche ou comme vidéo.
     *
     * @return list<string>
     */
    public function slugsUtilisantLeMedia(Media $media, int $limite = 20): array
    {
        return array_column(
            $this->createQueryBuilder('f')
                ->select('f.slug')
                ->where('f.affiche = :media OR f.video = :media')
                ->setParameter('media', $media->getId())
                ->orderBy('f.id', 'ASC')
                ->setMaxResults($limite)
                ->getQuery()
                ->getScalarResult(),
            'slug',
        );
    }

    /**
     * Un média est servi publiquement s'il est l'affiche ou la vidéo d'un film
     * publié.
     */
    public function mediaAppartientAUnFilmPublie(Media $media): bool
    {
        return ((int) $this->createQueryBuilder('f')
            ->select('COUNT(f.id)')
            ->where('f.affiche = :media OR f.video = :media')
            ->setParameter('media', $media->getId())
            ->andWhere('f.statut = :statutPublie')
            ->setParameter('statutPublie', StatutPublication::Publie->value)
            ->getQuery()
            ->getSingleScalarResult()) > 0;
    }

    private function requeteIndexPublic(): QueryBuilder
    {
        return $this->createQueryBuilder('f')
            ->where('f.statut = :statutPublie')
            ->setParameter('statutPublie', StatutPublication::Publie->value)
            ->andWhere('f.visibleIndex = true')
            ->orderBy('f.ordreIndex', 'ASC')
            ->addOrderBy('f.id', 'ASC');
    }

    private function requeteAdmin(?StatutPublication $statut, ?string $q): QueryBuilder
    {
        $qb = $this->createQueryBuilder('f');

        if ($statut !== null) {
            $qb->andWhere('f.statut = :statut')->setParameter('statut', $statut->value);
        }
        if ($q !== null && $q !== '') {
            $qb->andWhere('f.titreFr LIKE :q')->setParameter('q', '%' . addcslashes($q, '\%_') . '%');
        }

        return $qb;
    }
}
