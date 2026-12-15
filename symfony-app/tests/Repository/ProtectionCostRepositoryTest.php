<?php

namespace App\Tests\Repository;

use App\Repository\ProtectionCostRepository;
use Doctrine\DBAL\Connection;
use PHPUnit\Framework\TestCase;

class ProtectionCostRepositoryTest extends TestCase
{
    public function testPositionCostsHonourTheSeasonWindow(): void
    {
        $conn = $this->createMock(Connection::class);
        $conn->expects($this->once())->method('fetchAllAssociative')
            ->with(
                $this->stringContains('startSeason <= :season AND (endSeason IS NULL OR endSeason >= :season)'),
                ['season' => 2013]
            )
            ->willReturn([]);

        (new ProtectionCostRepository($conn))->getPositionCosts(2013);
    }

    public function testCutDateIsTheSummersBusiestReleaseDay(): void
    {
        $conn = $this->createMock(Connection::class);
        $conn->expects($this->once())->method('fetchOne')
            ->with(
                $this->logicalAnd(
                    $this->stringContains('GROUP BY DATE(DateOff)'),
                    $this->stringContains('HAVING COUNT(*) >= :min'),
                    $this->stringContains('ORDER BY COUNT(*) DESC')
                ),
                ['from' => '2026-06-01', 'to' => '2026-10-01', 'min' => ProtectionCostRepository::CUT_MIN_RELEASES]
            )
            ->willReturn('2026-08-24');

        $this->assertSame('2026-08-24', (new ProtectionCostRepository($conn))->getProtectionCutDate(2026));
    }

    public function testNoCutYetIsNull(): void
    {
        $conn = $this->createStub(Connection::class);
        $conn->method('fetchOne')->willReturn(false);

        $this->assertNull((new ProtectionCostRepository($conn))->getProtectionCutDate(2027));
    }

    public function testCostedPlayersUseTheRosterAtTheCut(): void
    {
        $conn = $this->createMock(Connection::class);
        $conn->expects($this->once())->method('fetchAllAssociative')
            ->with(
                $this->logicalAnd(
                    $this->stringContains('r.DateOn < :cut AND (r.DateOff IS NULL OR r.DateOff >= :cut)'),
                    $this->stringContains('LEFT JOIN teamnames tn ON tn.teamid = r.TeamID AND tn.season = :season'),
                    $this->stringContains('COALESCE(tn.name, t.name)'),
                    $this->stringContains('pc.years > 0')
                ),
                ['season' => 2015, 'cut' => '2015-08-24']
            )
            ->willReturn([]);

        (new ProtectionCostRepository($conn))->getCostedPlayers(2015, '2015-08-24');
    }

    public function testCostedPlayersFallBackToTheCurrentRosterBeforeTheCut(): void
    {
        $conn = $this->createMock(Connection::class);
        $conn->expects($this->once())->method('fetchAllAssociative')
            ->with(
                $this->logicalAnd(
                    $this->stringContains('r.DateOff IS NULL'),
                    $this->logicalNot($this->stringContains(':cut'))
                ),
                ['season' => 2027]
            )
            ->willReturn([]);

        (new ProtectionCostRepository($conn))->getCostedPlayers(2027, null);
    }
}
