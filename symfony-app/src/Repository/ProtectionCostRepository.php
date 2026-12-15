<?php

namespace App\Repository;

use Doctrine\DBAL\Connection;

/**
 * Queries behind the per-season protection-cost page, ported from
 * football/history/{year}Season/protectioncost*.php.
 *
 * Legacy hardcoded each season's base costs and extra-cost formula and
 * joined the *current* roster (dateoff IS NULL), so every past season
 * showed today's owners (by now nearly everyone as "Not on a Roster").
 * Here costs come from positioncost's season windows and owners from
 * the roster as it stood at that season's protection cut.
 */
class ProtectionCostRepository
{
    /**
     * The protection cut releases every unprotected player on one day,
     * so it is by far the busiest dateoff day of the summer; an ordinary
     * summer day never comes near this many drops.
     */
    public const CUT_MIN_RELEASES = 50;

    public function __construct(
        private Connection $connection
    ) {
    }

    /** @return int[] seasons with at least one costed player, ascending */
    public function getSeasonsWithCosts(): array
    {
        return array_map('intval', $this->connection->fetchFirstColumn(
            'SELECT DISTINCT season FROM protectioncost WHERE years > 0 ORDER BY season'
        ));
    }

    /**
     * The positioncost rows in force for a season: per position, the
     * cost once a player has been protected at least `years` years
     * (years = 0 is the position's base cost).
     *
     * @return array<array{position: string, years: int, cost: int}>
     */
    public function getPositionCosts(int $season): array
    {
        return $this->connection->fetchAllAssociative(
            'SELECT position, years, cost
             FROM positioncost
             WHERE startSeason <= :season AND (endSeason IS NULL OR endSeason >= :season)
             ORDER BY position, years',
            ['season' => $season]
        );
    }

    /**
     * Date of the season's protection cut (the mass release before the
     * draft), or null if it hasn't happened yet.
     */
    public function getProtectionCutDate(int $season): ?string
    {
        $date = $this->connection->fetchOne(
            'SELECT DATE(DateOff) AS cut
             FROM roster
             WHERE DateOff >= :from AND DateOff < :to
             GROUP BY DATE(DateOff)
             HAVING COUNT(*) >= :min
             ORDER BY COUNT(*) DESC
             LIMIT 1',
            [
                'from' => "{$season}-06-01",
                'to' => "{$season}-10-01",
                'min' => self::CUT_MIN_RELEASES,
            ]
        );

        return $date ?: null;
    }

    /**
     * Every player with protection years for the season, with the team
     * holding him at the cut (or the current roster when $cutDate is
     * null). Team name is the season's name, falling back to today's
     * for a season teamnames doesn't cover yet. Unrostered players have
     * a null teamid/name.
     *
     * @return array<array{playerid: int, firstname: string, lastname: string, pos: string, years: int, teamid: ?int, name: ?string}>
     */
    public function getCostedPlayers(int $season, ?string $cutDate): array
    {
        $rosterCond = $cutDate === null
            ? 'r.DateOff IS NULL'
            : 'r.DateOn < :cut AND (r.DateOff IS NULL OR r.DateOff >= :cut)';

        $params = ['season' => $season];
        if ($cutDate !== null) {
            $params['cut'] = $cutDate;
        }

        return $this->connection->fetchAllAssociative(
            "SELECT p.playerid, p.firstname, p.lastname, p.pos, pc.years,
                    r.TeamID AS teamid, COALESCE(tn.name, t.name) AS name
             FROM protectioncost pc
             JOIN players p ON p.playerid = pc.playerid
             LEFT JOIN roster r ON r.PlayerID = p.playerid AND {$rosterCond}
             LEFT JOIN teamnames tn ON tn.teamid = r.TeamID AND tn.season = :season
             LEFT JOIN team t ON t.teamid = r.TeamID
             WHERE pc.season = :season AND pc.years > 0",
            $params
        );
    }
}
