<?php
$title = '2026 WMFFL Season';
include 'base/menu.php';
?>

<h1 class="text-center">The 2026 Season</h1>
<hr class="my-2">
<br/>

<div class="container">
    <ul class="nav nav-pills nav-fill col my-2 py-1">
        <li class="nav-item col-6 col-md-4 col-lg-3 my-2"><a class="nav-link" href="/schedule/2026">Schedule</a></li>
        <li class="nav-item col-6 col-md-4 col-lg-3 my-2"><a class="nav-link"
                                                             href="/transactions/showprotections?season=2026">Protections</a>
        </li>
        <li class="nav-item col-6 col-md-4 col-lg-3 my-2"><a class="nav-link" href="/stats/leaders?season=2026">League
                Leaders</a></li>
        <li class="nav-item col-6 col-md-4 col-lg-3 my-2"><a class="nav-link" href="/transactions/draftresults/2026">Draft Results</a></li>
        <li class="nav-item col-6 col-md-4 col-lg-3 my-2"><a class="nav-link" href="#playoffs">Playoffs</a></li>
        <li class="nav-item col-6 col-md-4 col-lg-3 my-2"><a class="nav-link"
                                                             href="/transactions/transactions?year=2026">Transactions</a>
        </li>
        <li class="nav-item col-6 col-md-4 col-lg-3 my-2"><a class="nav-link" href="standings">Final Standings</a></li>
    </ul>
</div>

<?php
/**
 * @var $conn mysqli
 */
$thisSeason = 2026;

// Postseason games fill in from the schedule as they're set and scored.
// Unset matchups have team ids of 0 and show as TBD.
$postQuery = "SELECT s.label, s.scorea, s.scoreb, ta.name AS teama, tb.name AS teamb
    FROM schedule s
    LEFT JOIN teamnames ta ON ta.teamid = s.teama AND ta.season = s.season
    LEFT JOIN teamnames tb ON tb.teamid = s.teamb AND tb.season = s.season
    WHERE s.season = $thisSeason AND s.postseason = 1
    ORDER BY s.week, s.gameid";
$postResults = mysqli_query($conn, $postQuery) or die('Error: ' . mysqli_error($conn));
$playoffGames = array();
$championshipGame = null;
$toiletBowlGame = null;
while ($row = mysqli_fetch_assoc($postResults)) {
    $sides = array(
        array('name' => $row['teama'] ?? 'TBD', 'score' => $row['scorea']),
        array('name' => $row['teamb'] ?? 'TBD', 'score' => $row['scoreb']),
    );
    // Winner listed first once both scores are in
    if ($sides[0]['score'] !== null && $sides[1]['score'] !== null && $sides[1]['score'] > $sides[0]['score']) {
        $sides = array_reverse($sides);
    }
    if ($row['label'] == 'Championship') {
        $championshipGame = $sides;
    } elseif ($row['label'] == 'Toilet Bowl') {
        $toiletBowlGame = $sides;
    } else {
        $playoffGames[] = $sides;
    }
}

$tbdGame = array(array('name' => 'TBD', 'score' => null), array('name' => 'TBD', 'score' => null));
$playoffGames = array_pad($playoffGames, 2, $tbdGame);
$championshipGame = $championshipGame ?? $tbdGame;
$toiletBowlGame = $toiletBowlGame ?? $tbdGame;

// Champion comes from the season flags, set once the title is official
$champQuery = "SELECT t.name FROM season_flags sf
    JOIN teamnames t ON t.teamid = sf.teamid AND t.season = sf.season
    WHERE sf.season = $thisSeason AND sf.champion = 1";
$champResults = mysqli_query($conn, $champQuery) or die('Error: ' . mysqli_error($conn));
$champRow = mysqli_fetch_assoc($champResults);
$champion = $champRow ? $champRow['name'] : 'TBD';

function printGameRows($left, $right)
{
    for ($i = 0; $i < 2; $i++) {
        ?>
            <tr>
                <td><?= htmlspecialchars($left[$i]['name']) ?></td>
                <td><?= $left[$i]['score'] ?? '' ?></td>
                <td style="width: 30%"></td>
                <td><?= htmlspecialchars($right[$i]['name']) ?></td>
                <td><?= $right[$i]['score'] ?? '' ?></td>
            </tr>
        <?php
    }
}
?>
<div class="container align-content-center">
    <hr class="my-2">
    <a id="playoffs"></a>

    <div class="row justify-content-around align-items-center mb-2">

        <div class="align-self-center">
            <h4>League Champions</h4><br/>
            <b><?= htmlspecialchars($champion) ?></b>
        </div>
    </div>

    <div class="row justify-content-between">
        <table class="col">
            <thead>
            <tr>
                <th>Playoffs</th>
            </tr>
            </thead>
            <tbody>
            <tr>
                <td><b>Game 1</b></td>
                <td></td>
                <td></td>
                <td><b>Championship</b></td>
            </tr>
            <?php printGameRows($playoffGames[0], $championshipGame); ?>
            <tr class="my-2 py-2">
                <td>&nbsp;</td>
                <td></td>
                <td></td>
                <td></td>
                <td></td>
            </tr>
            <tr>
                <td><b>Game 2</b></td>
                <td></td>
                <td></td>
                <td><b>Toilet Bowl</b></td>
            </tr>
            <?php printGameRows($playoffGames[1], $toiletBowlGame); ?>
            </tbody>
        </table>
        <br/>
    </div>
</div>
<br/>

<hr class="my-2">
<a id="standings"></a>

<div class="container align-content-center">
    <div class="row justify-content-around">
        <?php
        $thisSeason = 2026;
        $thisWeek = 14;
        $clinchedList = array();
        include 'history/common/weekstandings.php';
        ?>
    </div>
</div>

<?php include 'base/footer.php'; ?>
