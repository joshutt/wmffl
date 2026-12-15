<?php

namespace App\Service;

use App\Repository\ProtectionCostRepository;

/**
 * Builds the per-season protection-cost page (history/{year}Season/
 * protectioncost), replacing the per-season legacy copies.
 *
 * A player's cost is the highest positioncost row for his position
 * whose `years` threshold he has reached; the "extra" is that minus the
 * position's base (years = 0) cost. This reproduces every legacy
 * formula — 2012+'s CEILING(years or years/2) and 2003–2011's
 * MAX(cost) - MIN(cost) — from data instead of per-file constants.
 */
class ProtectionCostService
{
    /**
     * 2002, the first year of point protections, stays a frozen legacy
     * page: it was hand-typed, and the protectioncost table is missing
     * players it lists.
     */
    public const FIRST_SEASON = 2003;

    /** Positions shown in the base-cost table (HC is free). */
    public const POSITIONS = ['QB', 'RB', 'WR', 'TE', 'K', 'OL', 'DL', 'LB', 'DB'];

    public const UNROSTERED = 'Not on a Roster';

    /**
     * Rows a team's table costs beyond its players (team header,
     * column header, spacer) when balancing the two columns.
     */
    private const GROUP_OVERHEAD = 3;

    public function __construct(
        private ProtectionCostRepository $repository
    ) {
    }

    public function isAvailable(int $season): bool
    {
        return $season >= self::FIRST_SEASON
            && in_array($season, $this->repository->getSeasonsWithCosts(), true);
    }

    /**
     * @return array{
     *     season: int,
     *     baseCosts: array<string, ?int>,
     *     columns: array{0: array, 1: array},
     *     asOf: ?string,
     *     prevSeason: ?int,
     *     nextSeason: ?int
     * }
     */
    public function getPage(int $season): array
    {
        $schedule = $this->buildSchedule($this->repository->getPositionCosts($season));
        $cutDate = $this->repository->getProtectionCutDate($season);

        $players = [];
        foreach ($this->repository->getCostedPlayers($season, $cutDate) as $row) {
            $players[] = $this->pricePlayer($row, $schedule);
        }

        $baseCosts = [];
        foreach (self::POSITIONS as $pos) {
            $baseCosts[$pos] = $schedule[$pos][0] ?? null;
        }

        $seasons = array_values(array_filter(
            $this->repository->getSeasonsWithCosts(),
            fn (int $s) => $s >= self::FIRST_SEASON
        ));
        $idx = array_search($season, $seasons, true);

        return [
            'season' => $season,
            'baseCosts' => $baseCosts,
            'columns' => $this->splitColumns($this->groupByTeam($players)),
            'asOf' => $cutDate,
            'prevSeason' => $idx !== false && $idx > 0 ? $seasons[$idx - 1] : null,
            'nextSeason' => $idx !== false && $idx < count($seasons) - 1 ? $seasons[$idx + 1] : null,
        ];
    }

    /**
     * position => [years threshold => cost], thresholds ascending.
     *
     * @return array<string, array<int, int>>
     */
    public function buildSchedule(array $positionCosts): array
    {
        $schedule = [];
        foreach ($positionCosts as $row) {
            $schedule[$row['position']][(int) $row['years']] = (int) $row['cost'];
        }
        foreach ($schedule as &$tiers) {
            ksort($tiers);
        }

        return $schedule;
    }

    /**
     * @return array{name: string, lastname: string, pos: string, years: int, extra: int, total: int, team: ?string}
     */
    public function pricePlayer(array $row, array $schedule): array
    {
        $years = (int) $row['years'];
        $tiers = $schedule[$row['pos']] ?? [];
        $base = $tiers[0] ?? 0;

        $total = $base;
        foreach ($tiers as $threshold => $cost) {
            if ($threshold <= $years) {
                $total = max($total, $cost);
            }
        }

        return [
            'name' => trim($row['firstname'] . ' ' . $row['lastname']),
            'lastname' => (string) $row['lastname'],
            'pos' => $row['pos'],
            'years' => $years,
            'extra' => $total - $base,
            'total' => $total,
            'team' => $row['name'] ?? null,
        ];
    }

    /**
     * Teams alphabetically, then the unrostered group last; within a
     * team, most expensive extra first (as legacy), then years, then name.
     *
     * @return array<string, array> group name => players
     */
    public function groupByTeam(array $players): array
    {
        usort($players, fn (array $a, array $b) => [$b['extra'], $b['years'], $a['lastname'], $a['name']]
            <=> [$a['extra'], $a['years'], $b['lastname'], $b['name']]);

        $groups = [];
        $unrostered = [];
        foreach ($players as $player) {
            if ($player['team'] === null || $player['team'] === '') {
                $unrostered[] = $player;
            } else {
                $groups[$player['team']][] = $player;
            }
        }
        ksort($groups, SORT_STRING | SORT_FLAG_CASE);

        if ($unrostered !== []) {
            $groups[self::UNROSTERED] = $unrostered;
        }

        return $groups;
    }

    /**
     * Fill the left column with teams, in order, while each one brings
     * it closer to half the rows; the rest go right, and the unrostered
     * group always closes the right column, as on the legacy page.
     *
     * @return array{0: array<string, array>, 1: array<string, array>}
     */
    public function splitColumns(array $groups): array
    {
        $weight = fn (array $players) => count($players) + self::GROUP_OVERHEAD;
        $half = array_sum(array_map($weight, $groups)) / 2;

        $left = [];
        $right = [];
        $leftRows = 0;
        foreach ($groups as $name => $players) {
            // take the team left only if that lands nearer the halfway mark
            if ($name !== self::UNROSTERED && $right === [] && ($left === [] || $leftRows + $weight($players) / 2 <= $half)) {
                $left[$name] = $players;
                $leftRows += $weight($players);
            } else {
                $right[$name] = $players;
            }
        }

        return [$left, $right];
    }
}
