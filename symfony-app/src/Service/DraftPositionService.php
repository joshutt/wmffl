<?php

namespace App\Service;

use Doctrine\DBAL\Connection;

/**
 * Possible draft positions for the upcoming draft (draft_position_option),
 * replacing the hand-edited legacy {year}Season/seasonposition.php pages.
 * Only the upcoming draft matters: once the order is final the board is
 * just the draft order, so nothing here looks at past seasons.
 */
class DraftPositionService
{
    public function __construct(
        private Connection $connection,
        private SeasonWeekService $seasonWeek
    ) {
    }

    /**
     * The season whose draft order is still being settled: the current
     * season until its draft has selections, then the next one (the
     * league season only rolls over in late December, months after the
     * order starts taking shape).
     */
    public function getDraftSeason(): int
    {
        $season = $this->seasonWeek->getCurrentSeason();
        $drafted = $this->connection->fetchOne(
            'SELECT 1 FROM draftpicks WHERE Season = :season AND playerid IS NOT NULL LIMIT 1',
            ['season' => $season]
        );

        return $drafted ? $season + 1 : $season;
    }

    /**
     * Active teams with the season's name where teamnames has one yet.
     *
     * @return array<int, string> teamid => name, by name
     */
    public function getTeams(int $season): array
    {
        $rows = $this->connection->fetchAllAssociative(
            'SELECT t.TeamID AS teamid, COALESCE(tn.name, t.Name) AS name
             FROM team t
             LEFT JOIN teamnames tn ON tn.teamid = t.TeamID AND tn.season = :season
             WHERE t.active = 1
             ORDER BY name',
            ['season' => $season]
        );

        $teams = [];
        foreach ($rows as $row) {
            $teams[(int) $row['teamid']] = $row['name'];
        }

        return $teams;
    }

    /**
     * Every active team with its possible positions, ordered by earliest
     * possible pick (then name); teams with no options yet come last.
     *
     * @return array<array{teamid: int, name: string, positions: int[], label: string}>
     */
    public function getBoard(int $season): array
    {
        $options = [];
        foreach ($this->connection->fetchAllAssociative(
            'SELECT teamid, position FROM draft_position_option WHERE season = :season ORDER BY position',
            ['season' => $season]
        ) as $row) {
            $options[(int) $row['teamid']][] = (int) $row['position'];
        }

        $board = [];
        foreach ($this->getTeams($season) as $teamId => $name) {
            $positions = $options[$teamId] ?? [];
            $board[] = [
                'teamid' => $teamId,
                'name' => $name,
                'positions' => $positions,
                'label' => self::formatPositions($positions),
            ];
        }

        usort($board, fn (array $a, array $b) => [$a['positions'] === [] ? 1 : 0, $a['positions'][0] ?? 0, $a['name']]
            <=> [$b['positions'] === [] ? 1 : 0, $b['positions'][0] ?? 0, $b['name']]);

        return $board;
    }

    public function hasOptions(int $season): bool
    {
        return (bool) $this->connection->fetchOne(
            'SELECT 1 FROM draft_position_option WHERE season = :season LIMIT 1',
            ['season' => $season]
        );
    }

    /**
     * Positions (1..team count) no team holds as an option yet — a gap
     * the commissioner probably still needs to fill.
     *
     * @return int[]
     */
    public function getUncoveredPositions(array $board): array
    {
        $covered = array_merge(...array_column($board, 'positions') ?: [[]]);

        return array_values(array_diff(range(1, max(1, count($board))), $covered));
    }

    /**
     * @throws \InvalidArgumentException for an inactive team or a
     *     position outside 1..number of active teams
     * @return bool false if the team already had that option
     */
    public function addOption(int $season, int $teamId, int $position): bool
    {
        $teams = $this->getTeams($season);
        if (!isset($teams[$teamId])) {
            throw new \InvalidArgumentException('Unknown or inactive team');
        }
        if ($position < 1 || $position > count($teams)) {
            throw new \InvalidArgumentException(sprintf('Position must be between 1 and %d', count($teams)));
        }

        return $this->connection->executeStatement(
            'INSERT IGNORE INTO draft_position_option (season, teamid, position) VALUES (:season, :teamid, :position)',
            ['season' => $season, 'teamid' => $teamId, 'position' => $position]
        ) > 0;
    }

    public function removeOption(int $season, int $teamId, int $position): bool
    {
        return $this->connection->executeStatement(
            'DELETE FROM draft_position_option WHERE season = :season AND teamid = :teamid AND position = :position',
            ['season' => $season, 'teamid' => $teamId, 'position' => $position]
        ) > 0;
    }

    public function clearSeason(int $season): int
    {
        return (int) $this->connection->executeStatement(
            'DELETE FROM draft_position_option WHERE season = :season',
            ['season' => $season]
        );
    }

    /** 1 → 1st, 12 → 12th, 22 → 22nd */
    public static function ordinal(int $n): string
    {
        $suffix = match (true) {
            in_array($n % 100, [11, 12, 13], true) => 'th',
            $n % 10 === 1 => 'st',
            $n % 10 === 2 => 'nd',
            $n % 10 === 3 => 'rd',
            default => 'th',
        };

        return $n . $suffix;
    }

    /** [9, 10, 12] → "9th, 10th or 12th", as the legacy pages wrote them */
    public static function formatPositions(array $positions): string
    {
        $labels = array_map(self::ordinal(...), $positions);
        if (count($labels) <= 1) {
            return $labels[0] ?? '';
        }
        $last = array_pop($labels);

        return implode(', ', $labels) . ' or ' . $last;
    }
}
