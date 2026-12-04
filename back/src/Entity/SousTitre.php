<?php

declare(strict_types=1);

namespace App\Entity;

use App\Enum\Langue;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;

/**
 * Piste de sous-titres WebVTT d'un film, une par langue. Le fichier est rangé
 * hors de public/ comme les médias ; son chemin de stockage reste interne.
 */
#[ORM\Entity]
#[ORM\HasLifecycleCallbacks]
#[ORM\Table(name: 'sous_titre')]
#[ORM\UniqueConstraint(name: 'uniq_sous_titre_film_langue', columns: ['film_id', 'langue'])]
class SousTitre
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\ManyToOne(inversedBy: 'sousTitres')]
    #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
    private ?Film $film = null;

    #[ORM\Column(type: Types::STRING, enumType: Langue::class, length: 5)]
    private Langue $langue;

    #[ORM\Column(length: 500, unique: true)]
    private string $cheminStockage;

    #[ORM\Column(length: 255)]
    private string $nomOriginal;

    #[ORM\Column(type: Types::BIGINT)]
    private string $taille;

    #[ORM\Column(type: Types::DATETIME_IMMUTABLE)]
    private \DateTimeImmutable $createdAt;

    #[ORM\Column(type: Types::DATETIME_IMMUTABLE)]
    private \DateTimeImmutable $updatedAt;

    public function __construct(Langue $langue, string $cheminStockage, string $nomOriginal, int $taille)
    {
        $this->langue = $langue;
        $this->cheminStockage = $cheminStockage;
        $this->nomOriginal = $nomOriginal;
        $this->taille = (string) $taille;
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getFilm(): ?Film
    {
        return $this->film;
    }

    public function setFilm(?Film $film): static
    {
        $this->film = $film;

        return $this;
    }

    public function getLangue(): Langue
    {
        return $this->langue;
    }

    public function getCheminStockage(): string
    {
        return $this->cheminStockage;
    }

    public function setCheminStockage(string $cheminStockage): static
    {
        $this->cheminStockage = $cheminStockage;

        return $this;
    }

    public function getNomOriginal(): string
    {
        return $this->nomOriginal;
    }

    public function setNomOriginal(string $nomOriginal): static
    {
        $this->nomOriginal = $nomOriginal;

        return $this;
    }

    public function getTaille(): string
    {
        return $this->taille;
    }

    public function setTaille(int $taille): static
    {
        $this->taille = (string) $taille;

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
