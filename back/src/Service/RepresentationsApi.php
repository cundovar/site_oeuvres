<?php

declare(strict_types=1);

namespace App\Service;

use App\Entity\Categorie;
use App\Entity\Media;
use App\Entity\Oeuvre;
use App\Entity\Serie;
use App\Enum\StatutPublication;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

/**
 * Construit les représentations JSON du contrat, publiques et d'administration.
 * Aucun chemin de stockage interne n'est jamais exposé.
 */
final class RepresentationsApi
{
    public function __construct(
        private readonly EntityManagerInterface $entityManager,
        private readonly StockageMedias $stockage,
        #[Autowire('%app.media_url_prefix%')] private readonly string $prefixeMediaUrl,
    ) {
    }

    /**
     * Représentations publiques d'une liste d'œuvres ; précharge les
     * catégories en une requête.
     *
     * @param list<Oeuvre> $oeuvres
     *
     * @return list<array<string, mixed>>
     */
    public function oeuvresPubliques(array $oeuvres): array
    {
        if ($oeuvres === []) {
            return [];
        }

        $ids = array_map(static fn (Oeuvre $oeuvre): ?int => $oeuvre->getId(), $oeuvres);
        $this->entityManager->createQueryBuilder()
            ->select('PARTIAL o.{id}', 'c')
            ->from(Oeuvre::class, 'o')
            ->join('o.categories', 'c')
            ->where('o.id IN (:ids)')
            ->setParameter('ids', $ids)
            ->getQuery()
            ->getResult();

        return array_map($this->oeuvrePublique(...), $oeuvres);
    }

    /**
     * @return array<string, mixed>
     */
    public function oeuvrePublique(Oeuvre $oeuvre): array
    {
        $serie = $oeuvre->getSerie();
        $serieVisible = $serie !== null && $serie->getStatut() === StatutPublication::Publie
            ? ['slug' => $serie->getSlug(), 'titre' => $serie->getTitreFr()]
            : null;

        $media = $oeuvre->getMedia();
        $categories = $oeuvre->getCategories()->toArray();
        usort($categories, static fn (Categorie $a, Categorie $b) => $a->getId() <=> $b->getId());

        $seoTitre = $oeuvre->getSeoTitreFr();
        $seoDescription = $oeuvre->getSeoDescriptionFr();

        return [
            'slug' => $oeuvre->getSlug(),
            'titre' => $oeuvre->getTitreFr(),
            'presentation' => $oeuvre->getPresentationFr(),
            'annee' => $oeuvre->getAnnee(),
            'serie' => $serieVisible,
            'categories' => array_map(
                static fn (Categorie $categorie): array => ['id' => $categorie->getId(), 'nom' => $categorie->getNomFr()],
                $categories,
            ),
            'media' => $media === null
                ? null
                : ['url' => $this->urlMedia($media), 'alt' => $media->getAltFr()],
            'ficheTechnique' => [
                'procede' => $oeuvre->getProcedeFr(),
                'iterations' => $oeuvre->getIterations(),
                'tirage' => $oeuvre->getTirageFr(),
                'format' => $oeuvre->getFormat(),
                'edition' => $oeuvre->getEdition(),
            ],
            'prixSurDemande' => $oeuvre->isPrixSurDemande(),
            'prix' => $oeuvre->getPrix(),
            'nombreRestant' => $oeuvre->getNombreRestant(),
            'seo' => $seoTitre === null && $seoDescription === null
                ? null
                : ['titre' => $seoTitre, 'description' => $seoDescription],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function seriePublique(Serie $serie, ?int $debut, ?int $fin, int $nombre): array
    {
        return [
            'slug' => $serie->getSlug(),
            'titre' => $serie->getTitreFr(),
            'introduction' => $serie->getIntroductionFr(),
            'periode' => $debut === null && $fin === null
                ? null
                : ['debut' => $debut, 'fin' => $fin],
            'nombreOeuvres' => $nombre,
            'pieceMaitresse' => $this->slugPieceMaitressePublique($serie),
            'reperes' => [
                'procede' => $serie->getProcedeFr(),
                'tirage' => $serie->getTirageFr(),
                'exposition' => $serie->getExpositionFr(),
            ],
        ];
    }

    /**
     * @param list<Oeuvre> $oeuvresPubliques
     *
     * @return array<string, mixed>
     */
    public function seriePubliqueDetail(Serie $serie, array $oeuvresPubliques): array
    {
        $annees = array_filter(
            array_map(static fn (Oeuvre $oeuvre): ?int => $oeuvre->getAnnee(), $oeuvresPubliques),
            static fn (?int $annee): bool => $annee !== null,
        );

        $representation = $this->seriePublique(
            $serie,
            $annees === [] ? null : min($annees),
            $annees === [] ? null : max($annees),
            count($oeuvresPubliques),
        );
        $representation['oeuvres'] = array_map($this->oeuvrePublique(...), $oeuvresPubliques);

        return $representation;
    }

    /**
     * @return array<string, mixed>
     */
    public function categoriePublique(Categorie $categorie, int $nombreOeuvres): array
    {
        return [
            'id' => $categorie->getId(),
            'nom' => $categorie->getNomFr(),
            'nombreOeuvres' => $nombreOeuvres,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function oeuvreAdmin(Oeuvre $oeuvre): array
    {
        $categorieIds = array_map(
            static fn (Categorie $categorie): ?int => $categorie->getId(),
            $oeuvre->getCategories()->toArray(),
        );
        sort($categorieIds);

        $media = $oeuvre->getMedia();

        return [
            'id' => $oeuvre->getId(),
            'slug' => $oeuvre->getSlug(),
            'statut' => $oeuvre->getStatut()->value,
            'titreFr' => $oeuvre->getTitreFr(),
            'titreEn' => $oeuvre->getTitreEn(),
            'presentationFr' => $oeuvre->getPresentationFr(),
            'presentationEn' => $oeuvre->getPresentationEn(),
            'annee' => $oeuvre->getAnnee(),
            'serieId' => $oeuvre->getSerie()?->getId(),
            'categorieIds' => $categorieIds,
            'mediaId' => $media?->getId(),
            'media' => $media === null ? null : $this->mediaAdmin($media),
            'visibleIndex' => $oeuvre->isVisibleIndex(),
            'miseEnAvant' => $oeuvre->isMiseEnAvant(),
            'ordreIndex' => $oeuvre->getOrdreIndex(),
            'ordreSerie' => $oeuvre->getOrdreSerie(),
            'procedeFr' => $oeuvre->getProcedeFr(),
            'procedeEn' => $oeuvre->getProcedeEn(),
            'iterations' => $oeuvre->getIterations(),
            'tirageFr' => $oeuvre->getTirageFr(),
            'tirageEn' => $oeuvre->getTirageEn(),
            'format' => $oeuvre->getFormat(),
            'edition' => $oeuvre->getEdition(),
            'prixSurDemande' => $oeuvre->isPrixSurDemande(),
            'prix' => $oeuvre->getPrix(),
            'nombreTotal' => $oeuvre->getNombreTotal(),
            'nombreRestant' => $oeuvre->getNombreRestant(),
            'seoTitreFr' => $oeuvre->getSeoTitreFr(),
            'seoTitreEn' => $oeuvre->getSeoTitreEn(),
            'seoDescriptionFr' => $oeuvre->getSeoDescriptionFr(),
            'seoDescriptionEn' => $oeuvre->getSeoDescriptionEn(),
            'createdAt' => $this->date($oeuvre->getCreatedAt()),
            'updatedAt' => $this->date($oeuvre->getUpdatedAt()),
            'deletedAt' => $this->date($oeuvre->getDeletedAt()),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function serieAdmin(Serie $serie): array
    {
        return [
            'id' => $serie->getId(),
            'slug' => $serie->getSlug(),
            'statut' => $serie->getStatut()->value,
            'titreFr' => $serie->getTitreFr(),
            'titreEn' => $serie->getTitreEn(),
            'introductionFr' => $serie->getIntroductionFr(),
            'introductionEn' => $serie->getIntroductionEn(),
            'visibleIndex' => $serie->isVisibleIndex(),
            'ordreIndex' => $serie->getOrdreIndex(),
            'pieceMaitresseId' => $serie->getPieceMaitresse()?->getId(),
            'procedeFr' => $serie->getProcedeFr(),
            'procedeEn' => $serie->getProcedeEn(),
            'tirageFr' => $serie->getTirageFr(),
            'tirageEn' => $serie->getTirageEn(),
            'expositionFr' => $serie->getExpositionFr(),
            'expositionEn' => $serie->getExpositionEn(),
            'createdAt' => $this->date($serie->getCreatedAt()),
            'updatedAt' => $this->date($serie->getUpdatedAt()),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function categorieAdmin(Categorie $categorie): array
    {
        return [
            'id' => $categorie->getId(),
            'nomFr' => $categorie->getNomFr(),
            'nomEn' => $categorie->getNomEn(),
            'dansFiltres' => $categorie->isDansFiltres(),
            'createdAt' => $this->date($categorie->getCreatedAt()),
            'updatedAt' => $this->date($categorie->getUpdatedAt()),
        ];
    }

    /**
     * Fiche d'administration d'un média. `url` désigne l'aperçu réservé à
     * l'administration, qui fonctionne quel que soit l'état des œuvres ;
     * `urlPublique` est l'adresse servie aux visiteurs, qui ne répond que si le
     * média illustre une œuvre publique.
     *
     * @return array<string, mixed>
     */
    public function mediaAdmin(Media $media): array
    {
        return [
            'id' => $media->getId(),
            'type' => $media->getType()->value,
            'nomOriginal' => $media->getNomOriginal(),
            'mimeType' => $media->getMimeType(),
            'taille' => (int) $media->getTaille(),
            'largeur' => $media->getLargeur(),
            'hauteur' => $media->getHauteur(),
            'altFr' => $media->getAltFr(),
            'altEn' => $media->getAltEn(),
            'url' => sprintf('/api/admin/medias/%d/fichier', $media->getId()),
            'urlPublique' => $this->urlMedia($media),
            'createdAt' => $this->date($media->getCreatedAt()),
            'updatedAt' => $this->date($media->getUpdatedAt()),
        ];
    }

    private function slugPieceMaitressePublique(Serie $serie): ?string
    {
        $pieceMaitresse = $serie->getPieceMaitresse();
        if ($pieceMaitresse === null) {
            return null;
        }

        return $pieceMaitresse->getStatut() === StatutPublication::Publie
            && $pieceMaitresse->getDeletedAt() === null
            ? $pieceMaitresse->getSlug()
            : null;
    }

    /**
     * URL publique opaque : préfixe, identifiant du média puis nom lisible. Le
     * chemin de stockage interne n'y apparaît pas et peut être réorganisé sans
     * invalider les adresses déjà diffusées.
     */
    private function urlMedia(Media $media): string
    {
        return sprintf(
            '%s/%d/%s',
            rtrim($this->prefixeMediaUrl, '/'),
            $media->getId(),
            $this->stockage->nomPublic($media),
        );
    }

    private function date(?\DateTimeImmutable $date): ?string
    {
        return $date?->setTimezone(new \DateTimeZone('UTC'))->format(DATE_ATOM);
    }
}
