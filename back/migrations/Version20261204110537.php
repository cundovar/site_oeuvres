<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Films et sous-titres : fichier vidéo hébergé par le site, affiche, durée
 * saisie, crédits, mise à la une unique et une piste WebVTT par langue.
 */
final class Version20261204110537 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Ajoute les films et leurs sous-titres.';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('CREATE TABLE film (id INT AUTO_INCREMENT NOT NULL, slug VARCHAR(180) NOT NULL, titre_fr VARCHAR(200) NOT NULL, titre_en VARCHAR(200) DEFAULT NULL, synopsis_fr LONGTEXT DEFAULT NULL, synopsis_en LONGTEXT DEFAULT NULL, annee INT DEFAULT NULL, duree_secondes INT DEFAULT NULL, credits_fr LONGTEXT DEFAULT NULL, credits_en LONGTEXT DEFAULT NULL, statut VARCHAR(20) NOT NULL, visible_index TINYINT NOT NULL, mise_en_avant TINYINT DEFAULT NULL, ordre_index INT NOT NULL, created_at DATETIME NOT NULL, updated_at DATETIME NOT NULL, affiche_id INT DEFAULT NULL, video_id INT DEFAULT NULL, UNIQUE INDEX UNIQ_8244BE22989D9B62 (slug), UNIQUE INDEX UNIQ_8244BE22BFEA0FB9 (mise_en_avant), INDEX IDX_8244BE2248A60577 (affiche_id), INDEX IDX_8244BE2229C1004E (video_id), PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4');
        $this->addSql('CREATE TABLE sous_titre (id INT AUTO_INCREMENT NOT NULL, langue VARCHAR(5) NOT NULL, chemin_stockage VARCHAR(500) NOT NULL, nom_original VARCHAR(255) NOT NULL, taille BIGINT NOT NULL, created_at DATETIME NOT NULL, updated_at DATETIME NOT NULL, film_id INT NOT NULL, UNIQUE INDEX UNIQ_8093475178F7C0EB (chemin_stockage), UNIQUE INDEX uniq_sous_titre_film_langue (film_id, langue), INDEX IDX_80934751567F5183 (film_id), PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4');
        $this->addSql('ALTER TABLE film ADD CONSTRAINT FK_8244BE2248A60577 FOREIGN KEY (affiche_id) REFERENCES media (id) ON DELETE SET NULL');
        $this->addSql('ALTER TABLE film ADD CONSTRAINT FK_8244BE2229C1004E FOREIGN KEY (video_id) REFERENCES media (id) ON DELETE SET NULL');
        $this->addSql('ALTER TABLE sous_titre ADD CONSTRAINT FK_80934751567F5183 FOREIGN KEY (film_id) REFERENCES film (id) ON DELETE CASCADE');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE film DROP FOREIGN KEY FK_8244BE2248A60577');
        $this->addSql('ALTER TABLE film DROP FOREIGN KEY FK_8244BE2229C1004E');
        $this->addSql('ALTER TABLE sous_titre DROP FOREIGN KEY FK_80934751567F5183');
        $this->addSql('DROP TABLE film');
        $this->addSql('DROP TABLE sous_titre');
    }
}
