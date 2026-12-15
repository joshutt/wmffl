<?php

namespace App\Tests\Service;

use App\Service\DraftPositionService;
use App\Service\SeasonWeekService;
use Doctrine\DBAL\Connection;
use PHPUnit\Framework\Attributes\AllowMockObjectsWithoutExpectations;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

#[AllowMockObjectsWithoutExpectations]
class DraftPositionServiceTest extends TestCase
{
    private const TEAMS = [
        ['teamid' => 2, 'name' => 'Amish Electricians'],
        ['teamid' => 6, 'name' => 'Crusaders'],
        ['teamid' => 3, 'name' => 'Norsemen'],
    ];

    // ---- formatting ----

    public static function ordinals(): array
    {
        return [[1, '1st'], [2, '2nd'], [3, '3rd'], [4, '4th'], [11, '11th'], [12, '12th'], [13, '13th'], [21, '21st'], [22, '22nd']];
    }

    #[DataProvider('ordinals')]
    public function testOrdinal(int $n, string $expected): void
    {
        $this->assertSame($expected, DraftPositionService::ordinal($n));
    }

    public function testFormatPositionsMatchesTheLegacyWording(): void
    {
        $this->assertSame('', DraftPositionService::formatPositions([]));
        $this->assertSame('3rd', DraftPositionService::formatPositions([3]));
        $this->assertSame('1st or 2nd', DraftPositionService::formatPositions([1, 2]));
        $this->assertSame('9th, 10th or 12th', DraftPositionService::formatPositions([9, 10, 12]));
    }

    // ---- draft season ----

    public function testDraftSeasonIsCurrentUntilItsDraftHasPicks(): void
    {
        $conn = $this->createStub(Connection::class);
        $conn->method('fetchOne')->willReturn(false);

        $this->assertSame(2027, $this->service($conn, 2027)->getDraftSeason());
    }

    public function testDraftSeasonMovesOnOnceTheCurrentDraftHasPicks(): void
    {
        $conn = $this->createMock(Connection::class);
        $conn->expects($this->once())->method('fetchOne')
            ->with($this->stringContains('playerid IS NOT NULL'), ['season' => 2026])
            ->willReturn('1');

        $this->assertSame(2027, $this->service($conn, 2026)->getDraftSeason());
    }

    // ---- board ----

    public function testBoardOrdersByEarliestPositionWithUnsetTeamsLast(): void
    {
        $board = $this->service($this->boardConnection([
            ['teamid' => 3, 'position' => 1],
            ['teamid' => 2, 'position' => 2],
            ['teamid' => 3, 'position' => 2],
        ]))->getBoard(2027);

        $this->assertSame(['Norsemen', 'Amish Electricians', 'Crusaders'], array_column($board, 'name'));
        $this->assertSame([1, 2], $board[0]['positions']);
        $this->assertSame('1st or 2nd', $board[0]['label']);
        $this->assertSame([], $board[2]['positions']);
        $this->assertSame('', $board[2]['label']);
    }

    public function testUncoveredPositionsAreTheGapsUpToTheTeamCount(): void
    {
        $service = $this->service($this->boardConnection([['teamid' => 2, 'position' => 2]]));

        $this->assertSame([1, 3], $service->getUncoveredPositions($service->getBoard(2027)));
    }

    // ---- writes ----

    public function testAddOptionInsertsIgnoringDuplicates(): void
    {
        $conn = $this->teamsConnection();
        $conn->expects($this->once())->method('executeStatement')
            ->with($this->stringContains('INSERT IGNORE INTO draft_position_option'), ['season' => 2027, 'teamid' => 6, 'position' => 3])
            ->willReturn(1);

        $this->assertTrue($this->service($conn)->addOption(2027, 6, 3));
    }

    public function testAddOptionRejectsAPositionBeyondTheTeamCount(): void
    {
        $conn = $this->teamsConnection();
        $conn->expects($this->never())->method('executeStatement');

        $this->expectException(\InvalidArgumentException::class);
        $this->service($conn)->addOption(2027, 6, 4);
    }

    public function testAddOptionRejectsAnInactiveTeam(): void
    {
        $conn = $this->teamsConnection();
        $conn->expects($this->never())->method('executeStatement');

        $this->expectException(\InvalidArgumentException::class);
        $this->service($conn)->addOption(2027, 99, 1);
    }

    public function testRemoveAndClearAreScopedToTheSeason(): void
    {
        $conn = $this->createMock(Connection::class);
        $conn->expects($this->exactly(2))->method('executeStatement')
            ->willReturnCallback(function (string $sql, array $params) {
                $this->assertStringContainsString('DELETE FROM draft_position_option WHERE season = :season', $sql);
                $this->assertSame(2027, $params['season']);
                return 1;
            });

        $service = $this->service($conn);
        $this->assertTrue($service->removeOption(2027, 6, 3));
        $this->assertSame(1, $service->clearSeason(2027));
    }

    private function service(Connection $conn, int $currentSeason = 2027): DraftPositionService
    {
        $seasonWeek = $this->createStub(SeasonWeekService::class);
        $seasonWeek->method('getCurrentSeason')->willReturn($currentSeason);

        return new DraftPositionService($conn, $seasonWeek);
    }

    private function teamsConnection(): Connection
    {
        $conn = $this->createMock(Connection::class);
        $conn->method('fetchAllAssociative')->willReturn(self::TEAMS);

        return $conn;
    }

    private function boardConnection(array $options): Connection
    {
        $conn = $this->createStub(Connection::class);
        $conn->method('fetchAllAssociative')->willReturnCallback(
            fn (string $sql) => str_contains($sql, 'draft_position_option') ? $options : self::TEAMS
        );

        return $conn;
    }
}
