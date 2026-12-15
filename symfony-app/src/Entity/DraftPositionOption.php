<?php

namespace App\Entity;

use Doctrine\ORM\Mapping as ORM;

/**
 * One draft slot a team could still end up with for a season, before
 * the final order is known (replaces the hand-edited legacy
 * football/history/{year}Season/seasonposition.php pages). A team with
 * a single row has a settled position. Read and written through
 * App\Service\DraftPositionService.
 */
#[ORM\Entity]
#[ORM\Table(name: 'draft_position_option')]
#[ORM\UniqueConstraint(name: 'uniq_season_team_position', columns: ['season', 'teamid', 'position'])]
class DraftPositionOption
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column(type: 'integer')]
    private ?int $id = null;

    #[ORM\Column(type: 'integer')]
    private int $season;

    #[ORM\Column(name: 'teamid', type: 'integer')]
    private int $teamId;

    #[ORM\Column(type: 'smallint')]
    private int $position;

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getSeason(): int
    {
        return $this->season;
    }

    public function setSeason(int $season): static
    {
        $this->season = $season;
        return $this;
    }

    public function getTeamId(): int
    {
        return $this->teamId;
    }

    public function setTeamId(int $teamId): static
    {
        $this->teamId = $teamId;
        return $this;
    }

    public function getPosition(): int
    {
        return $this->position;
    }

    public function setPosition(int $position): static
    {
        $this->position = $position;
        return $this;
    }
}
