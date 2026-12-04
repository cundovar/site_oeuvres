<?php

declare(strict_types=1);

namespace App\Entity;

use App\Enum\Langue;
use App\Enum\StatutPublication;
use App\Enum\TypeMedia;
use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\Common\Collections\Collection;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;

/**
 * Film de la rubrique Films. Décisions du 4 décembre 2026 : le fichier vidéo
 * est hébergé par le site et servi tel quel, sans transcodage ; les sous-titres
 * sont des fichiers WebVTT, un par langue ; le film suivant est déduit de
 * l'ordre d'affichage et n'est donc pas stocké.
 */
#[ORM\Entity]
#[ORM\HasLifecycleCallbacks]
#[ORM\Table(name: 'film')]
class Film
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\Column(length: 180, unique: true)]
    private string $slug;

    #[ORM\Column(length: 200)]
    private string $titreFr;

    #[ORM\Column(length: 200, nullable: true)]
    private ?string $titreEn = null;

    #[ORM\Column(type: Types::TEXT, nullable: true)]
    private ?string $synopsisFr = null;

    #[ORM\Column(type: Types::TEXT, nullable: true)]
    private ?string $synopsisEn = null;

    #[ORM\Column(nullable: true)]
    private ?int $annee = null;

    /** Durée en secondes, saisie à la main : aucun outil ne lit le fichier. */
    #[ORM\Column(nullable: true)]
    private ?int $dureeSecondes = null;

    #[ORM\Column(type: Types::TEXT, nullable: true)]
    private ?string $creditsFr = null;

    #[ORM\Column(type: Types::TEXT, nullable: true)]
    private ?string $creditsEn = null;

    /** Image d'affiche ; requise pour publier, avec un texte alternatif français. */
    #[ORM\ManyToOne]
    #[ORM\JoinColumn(onDelete: 'SET NULL')]
    private ?Media $affiche = null;

    /** Fichier vidéo ; requis pour publier. */
    #[ORM\ManyToOne]
    #[ORM\JoinColumn(onDelete: 'SET NULL')]
    private ?Media $video = null;

    /**
     * Sous-titres du film, au plus un par langue. Supprimer le film supprime
     * ses sous-titres.
     *
     * @var Collection<int, SousTitre>
     */
    #[ORM\OneToMany(targetEntity: SousTitre::class, mappedBy: 'film', cascade: ['persist', 'remove'], orphanRemoval: true)]
    private Collection $sousTitres;

    #[ORM\Column(type: Types::STRING, enumType: StatutPublication::class, length: 20)]
    private StatutPublication $statut = StatutPublication::Brouillon;

    #[ORM\Column]
    private bool $visibleIndex = false;

    /**
     * Un seul film à la une : la colonne vaut true ou NULL, et l'unicité est
     * garantie en base, plusieurs NULL étant permis.
     */
    #[ORM\Column(nullable: true, unique: true)]
    private ?bool $miseEnAvant = null;

    #[ORM\Column]
    private int $ordreIndex = 0;

    #[ORM\Column(type: Types::DATETIME_IMMUTABLE)]
    private \DateTimeImmutable $createdAt;

    #[ORM\Column(type: Types::DATETIME_IMMUTABLE)]
    private \DateTimeImmutable $updatedAt;

    public function __construct(string $slug, string $titreFr)
    {
        $this->slug = $slug;
        $this->titreFr = $titreFr;
        $this->sousTitres = new ArrayCollection();
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getSlug(): string
    {
        return $this->slug;
    }

    public function setSlug(string $slug): static
    {
        $this->slug = $slug;

        return $this;
    }

    public function getTitreFr(): string
    {
        return $this->titreFr;
    }

    public function setTitreFr(string $titreFr): static
    {
        $this->titreFr = $titreFr;

        return $this;
    }

    public function getTitreEn(): ?string
    {
        return $this->titreEn;
    }

    public function setTitreEn(?string $titreEn): static
    {
        $this->titreEn = $titreEn;

        return $this;
    }

    public function getSynopsisFr(): ?string
    {
        return $this->synopsisFr;
    }

    public function setSynopsisFr(?string $synopsisFr): static
    {
        $this->synopsisFr = $synopsisFr;

        return $this;
    }

    public function getSynopsisEn(): ?string
    {
        return $this->synopsisEn;
    }

    public function setSynopsisEn(?string $synopsisEn): static
    {
        $this->synopsisEn = $synopsisEn;

        return $this;
    }

    public function getAnnee(): ?int
    {
        return $this->annee;
    }

    public function setAnnee(?int $annee): static
    {
        $this->annee = $annee;

        return $this;
    }

    public function getDureeSecondes(): ?int
    {
        return $this->dureeSecondes;
    }

    public function setDureeSecondes(?int $dureeSecondes): static
    {
        $this->dureeSecondes = $dureeSecondes;

        return $this;
    }

    public function getCreditsFr(): ?string
    {
        return $this->creditsFr;
    }

    public function setCreditsFr(?string $creditsFr): static
    {
        $this->creditsFr = $creditsFr;

        return $this;
    }

    public function getCreditsEn(): ?string
    {
        return $this->creditsEn;
    }

    public function setCreditsEn(?string $creditsEn): static
    {
        $this->creditsEn = $creditsEn;

        return $this;
    }

    public function getAffiche(): ?Media
    {
        return $this->affiche;
    }

    /**
     * @throws \InvalidArgumentException si le média n'est pas une image
     */
    public function setAffiche(?Media $affiche): static
    {
        if ($affiche !== null && $affiche->getType() !== TypeMedia::Image) {
            throw new \InvalidArgumentException('L’affiche d’un film doit être une image.');
        }

        $this->affiche = $affiche;

        return $this;
    }

    public function getVideo(): ?Media
    {
        return $this->video;
    }

    /**
     * @throws \InvalidArgumentException si le média n'est pas une vidéo
     */
    public function setVideo(?Media $video): static
    {
        if ($video !== null && $video->getType() !== TypeMedia::Video) {
            throw new \InvalidArgumentException('La vidéo d’un film doit être un média de type vidéo.');
        }

        $this->video = $video;

        return $this;
    }

    /**
     * @return Collection<int, SousTitre>
     */
    public function getSousTitres(): Collection
    {
        return $this->sousTitres;
    }

    public function getSousTitre(Langue $langue): ?SousTitre
    {
        foreach ($this->sousTitres as $sousTitre) {
            if ($sousTitre->getLangue() === $langue) {
                return $sousTitre;
            }
        }

        return null;
    }

    public function addSousTitre(SousTitre $sousTitre): static
    {
        if (!$this->sousTitres->contains($sousTitre)) {
            $this->sousTitres->add($sousTitre);
            $sousTitre->setFilm($this);
        }

        return $this;
    }

    public function removeSousTitre(SousTitre $sousTitre): static
    {
        $this->sousTitres->removeElement($sousTitre);

        return $this;
    }

    public function getStatut(): StatutPublication
    {
        return $this->statut;
    }

    public function setStatut(StatutPublication $statut): static
    {
        $this->statut = $statut;

        return $this;
    }

    public function isVisibleIndex(): bool
    {
        return $this->visibleIndex;
    }

    public function setVisibleIndex(bool $visibleIndex): static
    {
        $this->visibleIndex = $visibleIndex;

        return $this;
    }

    public function isMiseEnAvant(): bool
    {
        return $this->miseEnAvant === true;
    }

    public function setMiseEnAvant(bool $miseEnAvant): static
    {
        $this->miseEnAvant = $miseEnAvant ? true : null;

        return $this;
    }

    public function getOrdreIndex(): int
    {
        return $this->ordreIndex;
    }

    public function setOrdreIndex(int $ordreIndex): static
    {
        $this->ordreIndex = $ordreIndex;

        return $this;
    }

    public function getCreatedAt(): \DateTimeImmutable
    {
        return $this->createdAt;
    }

    public function getUpdatedAt(): \DateTimeImmutable
    {
        return $this->updatedAt;
    }

    #[ORM\PrePersist]
    public function horodaterCreation(): void
    {
        $this->createdAt = new \DateTimeImmutable();
        $this->updatedAt = new \DateTimeImmutable();
    }

    #[ORM\PreUpdate]
    public function horodaterModification(): void
    {
        $this->updatedAt = new \DateTimeImmutable();
    }
}
