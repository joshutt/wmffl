<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Possible draft positions per team for the upcoming draft, before the
 * final order is known. Replaces the hand-edited legacy
 * {year}Season/seasonposition.php pages; maintained at
 * /admin/draftpositions, shown at /transactions/draftpositions.
 */
final class Version20261215000000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Add draft_position_option (possible draft positions per team)';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('CREATE TABLE draft_position_option (
            id INT AUTO_INCREMENT NOT NULL,
            season INT NOT NULL,
            teamid INT NOT NULL,
            position SMALLINT NOT NULL,
            UNIQUE INDEX uniq_season_team_position (season, teamid, position),
            PRIMARY KEY (id)
        ) DEFAULT CHARACTER SET utf8mb4 COLLATE `utf8mb4_unicode_ci` ENGINE = InnoDB');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('DROP TABLE draft_position_option');
    }
}
