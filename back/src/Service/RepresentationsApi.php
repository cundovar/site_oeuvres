<?php

declare(strict_types=1);

namespace App\Service;

use App\Entity\Categorie;
use App\Entity\Film;
use App\Entity\Media;
use App\Entity\Oeuvre;
use App\Entity\Serie;
use App\Entity\SousTitre;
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
        #[Autowire('%app.sous_titre_url_prefix%')] private readonly string $prefixeSousTitreUrl,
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
     * Film public. Le film suivant est déduit de l'ordre d'affichage et fourni
     * par l'appelant ; il n'est pas stocké.
     *
     * @return array<string, mixed>
     */
    public function filmPublic(Film $film, ?Film $suivant): array
    {
        $affiche = $film->getAffiche();
        $video = $film->getVideo();

        return [
            'slug' => $film->getSlug(),
            'titre' => $film->getTitreFr(),
            'synopsis' => $film->getSynopsisFr(),
            'annee' => $film->getAnnee(),
            'dureeSecondes' => $film->getDureeSecondes(),
            'credits' => $film->getCreditsFr(),
            'affiche' => $affiche === null
                ? null
                : ['url' => $this->urlMedia($affiche), 'alt' => $affiche->getAltFr()],
            'video' => $video === null
                ? null
                : ['url' => $this->urlMedia($video), 'mimeType' => $video->getMimeType()],
            'sousTitres' => $this->sousTitresPublics($film),
            'suivant' => $suivant === null
                ? null
                : ['slug' => $suivant->getSlug(), 'titre' => $suivant->getTitreFr()],
        ];
    }

    /**
     * Entrée de la liste publique des films : sans vidéo ni sous-titres, qui
     * n'ont de sens que sur la fiche.
     *
     * @return array<string, mixed>
     */
    public function filmPublicResume(Film $film): array
    {
        $affiche = $film->getAffiche();

        return [
            'slug' => $film->getSlug(),
            'titre' => $film->getTitreFr(),
            'synopsis' => $film->getSynopsisFr(),
            'annee' => $film->getAnnee(),
            'dureeSecondes' => $film->getDureeSecondes(),
            'miseEnAvant' => $film->isMiseEnAvant(),
            'affiche' => $affiche === null
                ? null
                : ['url' => $this->urlMedia($affiche), 'alt' => $affiche->getAltFr()],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function filmAdmin(Film $film): array
    {
        $affiche = $film->getAffiche();
        $video = $film->getVideo();

        return [
            'id' => $film->getId(),
            'slug' => $film->getSlug(),
            'statut' => $film->getStatut()->value,
            'titreFr' => $film->getTitreFr(),
            'titreEn' => $film->getTitreEn(),
            'synopsisFr' => $film->getSynopsisFr(),
            'synopsisEn' => $film->getSynopsisEn(),
            'annee' => $film->getAnnee(),
            'dureeSecondes' => $film->getDureeSecondes(),
            'creditsFr' => $film->getCreditsFr(),
            'creditsEn' => $film->getCreditsEn(),
            'afficheId' => $affiche?->getId(),
            'affiche' => $affiche === null ? null : $this->mediaAdmin($affiche),
            'videoId' => $video?->getId(),
            'video' => $video === null ? null : $this->mediaAdmin($video),
            'sousTitres' => $this->sousTitresAdmin($film),
            'visibleIndex' => $film->isVisibleIndex(),
            'miseEnAvant' => $film->isMiseEnAvant(),
            'ordreIndex' => $film->getOrdreIndex(),
            'createdAt' => $this->date($film->getCreatedAt()),
            'updatedAt' => $this->date($film->getUpdatedAt()),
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

    /**
     * @return list<array<string, mixed>>
     */
    private function sousTitresPublics(Film $film): array
    {
        return array_map(
            fn (SousTitre $sousTitre): array => [
                'langue' => $sousTitre->getLangue()->value,
                'url' => $this->urlSousTitre($sousTitre),
            ],
            $this->sousTitresOrdonnes($film),
        );
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function sousTitresAdmin(Film $film): array
    {
        return array_map(
            fn (SousTitre $sousTitre): array => [
                'id' => $sousTitre->getId(),
                'langue' => $sousTitre->getLangue()->value,
                'nomOriginal' => $sousTitre->getNomOriginal(),
                'taille' => (int) $sousTitre->getTaille(),
                'url' => $this->urlSousTitre($sousTitre),
                'createdAt' => $this->date($sousTitre->getCreatedAt()),
                'updatedAt' => $this->date($sousTitre->getUpdatedAt()),
            ],
            $this->sousTitresOrdonnes($film),
        );
    }

    /**
     * @return list<SousTitre>
     */
    private function sousTitresOrdonnes(Film $film): array
    {
        $sousTitres = $film->getSousTitres()->toArray();
        usort(
            $sousTitres,
            static fn (SousTitre $a, SousTitre $b): int => $a->getLangue()->value <=> $b->getLangue()->value,
        );

        return array_values($sousTitres);
    }

    private function urlSousTitre(SousTitre $sousTitre): string
    {
        return sprintf('%s/%d/%s.vtt', rtrim($this->prefixeSousTitreUrl, '/'), $sousTitre->getId(), $sousTitre->getLangue()->value);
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
