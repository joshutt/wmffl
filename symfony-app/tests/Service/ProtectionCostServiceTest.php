<?php

namespace App\Tests\Service;

use App\Repository\ProtectionCostRepository;
use App\Service\ProtectionCostService;
use PHPUnit\Framework\Attributes\AllowMockObjectsWithoutExpectations;
use PHPUnit\Framework\TestCase;

#[AllowMockObjectsWithoutExpectations]
class ProtectionCostServiceTest extends TestCase
{
    /** positioncost rows as they stand for 2026 (abridged) */
    private const COSTS_2026 = [
        ['position' => 'QB', 'years' => 0, 'cost' => 10],
        ['position' => 'QB', 'years' => 1, 'cost' => 11],
        ['position' => 'QB', 'years' => 2, 'cost' => 12],
        ['position' => 'QB', 'years' => 3, 'cost' => 13],
        ['position' => 'DL', 'years' => 0, 'cost' => 3],
        ['position' => 'DL', 'years' => 1, 'cost' => 4],
        ['position' => 'DL', 'years' => 3, 'cost' => 5],
        ['position' => 'DL', 'years' => 5, 'cost' => 6],
        ['position' => 'HC', 'years' => 0, 'cost' => 0],
    ];

    // ---- pricing ----

    public function testOffensiveCostClimbsOnePerYear(): void
    {
        $priced = $this->service()->pricePlayer($this->row('QB', 3), $this->schedule());

        $this->assertSame(3, $priced['extra']);
        $this->assertSame(13, $priced['total']);
    }

    public function testDefensiveCostClimbsEveryOtherYearMatchingLegacyCeiling(): void
    {
        // legacy: CEILING(years / 2) for non-offense
        $schedule = $this->schedule();
        foreach ([1 => 1, 2 => 1, 3 => 2, 4 => 2, 5 => 3, 6 => 3] as $years => $extra) {
            $priced = $this->service()->pricePlayer($this->row('DL', $years), $schedule);
            $this->assertSame($extra, $priced['extra'], "DL with {$years} years");
            $this->assertSame(3 + $extra, $priced['total']);
        }
    }

    public function testYearsBeyondTheTableStayAtTheTopTier(): void
    {
        $priced = $this->service()->pricePlayer($this->row('QB', 9), $this->schedule());

        $this->assertSame(13, $priced['total']);
    }

    public function testUnknownPositionCostsNothing(): void
    {
        $priced = $this->service()->pricePlayer($this->row('', 1), $this->schedule());

        $this->assertSame(0, $priced['extra']);
        $this->assertSame(0, $priced['total']);
    }

    public function testBuildScheduleSortsTiersByYears(): void
    {
        $schedule = $this->service()->buildSchedule([
            ['position' => 'QB', 'years' => '2', 'cost' => '12'],
            ['position' => 'QB', 'years' => '0', 'cost' => '10'],
        ]);

        $this->assertSame(['QB' => [0 => 10, 2 => 12]], $schedule);
    }

    // ---- grouping ----

    public function testGroupsTeamsAlphabeticallyWithUnrosteredLast(): void
    {
        $groups = $this->service()->groupByTeam([
            $this->priced('A', 'Zen', 1, 1),
            $this->priced('B', null, 1, 1),
            $this->priced('C', 'Amish', 1, 1),
        ]);

        $this->assertSame(['Amish', 'Zen', ProtectionCostService::UNROSTERED], array_keys($groups));
    }

    public function testNoUnrosteredGroupWhenEveryoneIsRostered(): void
    {
        $groups = $this->service()->groupByTeam([$this->priced('A', 'Zen', 1, 1)]);

        $this->assertArrayNotHasKey(ProtectionCostService::UNROSTERED, $groups);
    }

    public function testWithinATeamMostExpensiveExtraFirstThenYearsThenName(): void
    {
        $groups = $this->service()->groupByTeam([
            $this->priced('Cheap', 'Zen', 1, 1),
            $this->priced('Bravo', 'Zen', 4, 2),
            $this->priced('Alpha', 'Zen', 4, 2),
            $this->priced('Longer', 'Zen', 5, 2),
        ]);

        $this->assertSame(['Longer', 'Alpha', 'Bravo', 'Cheap'], array_column($groups['Zen'], 'lastname'));
    }

    // ---- column split ----

    public function testSplitBalancesRowsAndKeepsTeamOrder(): void
    {
        $groups = [
            'A' => array_fill(0, 5, []),
            'B' => array_fill(0, 5, []),
            'C' => array_fill(0, 5, []),
            'D' => array_fill(0, 5, []),
        ];

        [$left, $right] = $this->service()->splitColumns($groups);

        $this->assertSame(['A', 'B'], array_keys($left));
        $this->assertSame(['C', 'D'], array_keys($right));
    }

    public function testUnrosteredAlwaysClosesTheRightColumn(): void
    {
        $groups = [
            'A' => array_fill(0, 1, []),
            ProtectionCostService::UNROSTERED => array_fill(0, 30, []),
        ];

        [$left, $right] = $this->service()->splitColumns($groups);

        $this->assertSame(['A'], array_keys($left));
        $this->assertSame([ProtectionCostService::UNROSTERED], array_keys($right));
    }

    public function testALoneTeamStillGoesLeft(): void
    {
        [$left, $right] = $this->service()->splitColumns(['A' => array_fill(0, 3, [])]);

        $this->assertSame(['A'], array_keys($left));
        $this->assertSame([], $right);
    }

    // ---- availability ----

    public function testAvailableOnlyForSeasonsWithCosts(): void
    {
        $repo = $this->createStub(ProtectionCostRepository::class);
        $repo->method('getSeasonsWithCosts')->willReturn([2002, 2003, 2026, 2027]);
        $service = new ProtectionCostService($repo);

        $this->assertTrue($service->isAvailable(2003));
        $this->assertTrue($service->isAvailable(2027));
        $this->assertFalse($service->isAvailable(2028));
    }

    public function testFrozen2002PageIsNeverServedHereEvenWithData(): void
    {
        $repo = $this->createStub(ProtectionCostRepository::class);
        $repo->method('getSeasonsWithCosts')->willReturn([2002, 2003]);

        $this->assertFalse((new ProtectionCostService($repo))->isAvailable(2002));
    }

    // ---- page ----

    public function testGetPagePassesTheCutDateToThePlayerQuery(): void
    {
        $repo = $this->createMock(ProtectionCostRepository::class);
        $repo->method('getPositionCosts')->with(2026)->willReturn(self::COSTS_2026);
        $repo->method('getProtectionCutDate')->with(2026)->willReturn('2026-08-24');
        $repo->expects($this->once())->method('getCostedPlayers')->with(2026, '2026-08-24')->willReturn([
            ['firstname' => 'Joe', 'lastname' => 'Burrow', 'pos' => 'QB', 'years' => 2, 'name' => 'Norsemen'],
            ['firstname' => 'Free', 'lastname' => 'Agent', 'pos' => 'DL', 'years' => 3, 'name' => null],
        ]);
        $repo->method('getSeasonsWithCosts')->willReturn([2002, 2003, 2025, 2026, 2027]);

        $page = (new ProtectionCostService($repo))->getPage(2026);

        $this->assertSame('2026-08-24', $page['asOf']);
        $this->assertSame(10, $page['baseCosts']['QB']);
        $this->assertSame(3, $page['baseCosts']['DL']);
        $this->assertNull($page['baseCosts']['RB']);
        $this->assertArrayNotHasKey('HC', $page['baseCosts']);
        $this->assertSame(['Norsemen'], array_keys($page['columns'][0]));
        $this->assertSame([ProtectionCostService::UNROSTERED], array_keys($page['columns'][1]));
        $this->assertSame(12, $page['columns'][0]['Norsemen'][0]['total']);
        $this->assertSame(2025, $page['prevSeason']);
        $this->assertSame(2027, $page['nextSeason']);
    }

    public function testPrevSeasonStopsAtTheFirstServedSeason(): void
    {
        $repo = $this->createStub(ProtectionCostRepository::class);
        $repo->method('getPositionCosts')->willReturn([]);
        $repo->method('getCostedPlayers')->willReturn([]);
        $repo->method('getSeasonsWithCosts')->willReturn([2002, 2003, 2004]);

        $page = (new ProtectionCostService($repo))->getPage(2003);

        $this->assertNull($page['prevSeason']);
        $this->assertSame(2004, $page['nextSeason']);
        $this->assertNull($page['asOf']);
    }

    private function service(): ProtectionCostService
    {
        return new ProtectionCostService($this->createStub(ProtectionCostRepository::class));
    }

    private function schedule(): array
    {
        return $this->service()->buildSchedule(self::COSTS_2026);
    }

    private function row(string $pos, int $years): array
    {
        return ['firstname' => 'Test', 'lastname' => 'Player', 'pos' => $pos, 'years' => $years, 'name' => 'Zen'];
    }

    private function priced(string $lastname, ?string $team, int $years, int $extra): array
    {
        return [
            'name' => "X {$lastname}", 'lastname' => $lastname, 'pos' => 'QB',
            'years' => $years, 'extra' => $extra, 'total' => 10 + $extra, 'team' => $team,
        ];
    }
}
