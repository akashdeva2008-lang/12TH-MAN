<?php
// ==========================================================
// 12THMAN BACKEND - LIVE CRICKET MATCH DETAILS & SCORECARD PROXY
// Endpoint: GET /api/live_cricket/get_match_details.php?match_id=<id>
// ==========================================================

require_once __DIR__ . '/config.php';

$matchId = trim($_GET['match_id'] ?? $_GET['id'] ?? '');
if ($matchId === '') {
    http_response_code(400);
    echo json_encode(["status" => "error", "message" => "match_id is required."]);
    exit();
}

$cfg = getCricketApiConfig();
if (empty($cfg['api_key'])) {
    http_response_code(503);
    echo json_encode([
        "status"  => "error",
        "code"    => "API_KEY_NOT_CONFIGURED",
        "message" => "Live Cricket API key is not configured on the backend."
    ]);
    exit();
}

$cacheKey = "match_details_" . md5($matchId);
$cached = readCache($cacheKey, 15);
if ($cached !== null) {
    http_response_code(200);
    echo json_encode([
        "status"      => "success",
        "lastUpdated" => $cached['lastUpdated'] ?? date(DATE_ATOM),
        "cached"      => true,
        "data"        => $cached['data']
    ]);
    exit();
}

$apiKey = urlencode($cfg['api_key']);
$encodedId = urlencode($matchId);

$infoRes = httpGetJson("https://api.cricapi.com/v1/match_info?apikey={$apiKey}&id={$encodedId}");
if (!$infoRes['ok'] || !is_array($infoRes['data']) || ($infoRes['data']['status'] ?? '') !== 'success') {
    $reason = (string)($infoRes['data']['reason'] ?? $infoRes['error'] ?? 'Failed to fetch match details.');
    $isRateLimit = $infoRes['http_code'] === 429 || stripos($reason, 'limit') !== false;
    http_response_code($isRateLimit ? 429 : 502);
    echo json_encode([
        "status"  => "error",
        "code"    => $isRateLimit ? "RATE_LIMITED" : "PROVIDER_ERROR",
        "message" => $reason
    ]);
    exit();
}

$info = $infoRes['data']['data'] ?? [];
$scorecardRes = httpGetJson("https://api.cricapi.com/v1/match_scorecard?apikey={$apiKey}&id={$encodedId}");
$scorecardData = ($scorecardRes['ok'] && ($scorecardRes['data']['status'] ?? '') === 'success')
    ? ($scorecardRes['data']['data'] ?? [])
    : [];

$squadRes = httpGetJson("https://api.cricapi.com/v1/match_squad?apikey={$apiKey}&id={$encodedId}");
$squadData = ($squadRes['ok'] && ($squadRes['data']['status'] ?? '') === 'success')
    ? ($squadRes['data']['data'] ?? [])
    : [];

$teams = $info['teams'] ?? [];
$teamA = (string)($teams[0] ?? 'Team A');
$teamB = (string)($teams[1] ?? 'Team B');
$matchStarted = (bool)($info['matchStarted'] ?? false);
$matchEnded = (bool)($info['matchEnded'] ?? false);
$statusText = (string)($info['status'] ?? '');

$scores = $info['score'] ?? [];
$latestScore = '';
$latestOvers = '';
$latestWickets = 0;
$latestRuns = 0;
$battingTeam = '';
$crr = '';
$rrr = '';
$target = '';

if (!empty($scores)) {
    $last = end($scores);
    $latestRuns = (int)($last['r'] ?? 0);
    $latestWickets = (int)($last['w'] ?? 0);
    $latestOversFloat = (float)($last['o'] ?? 0);
    $latestOvers = (string)($last['o'] ?? '0');
    $latestScore = "{$latestRuns}/{$latestWickets}";
    $inningName = (string)($last['inning'] ?? '');
    $battingTeam = trim(preg_replace('/\s*Inning.*$/i', '', $inningName));
    if ($latestOversFloat > 0) {
        $oversParts = explode('.', $latestOvers);
        $completedOvers = (int)$oversParts[0];
        $ballsInOver = isset($oversParts[1]) ? (int)$oversParts[1] : 0;
        $totalOversDecimal = $completedOvers + ($ballsInOver / 6.0);
        if ($totalOversDecimal > 0) {
            $crr = number_format($latestRuns / $totalOversDecimal, 2);
        }
    }
}

if (preg_match('/need\s+(\d+)\s+runs\s+in\s+(\d+)\s+balls/i', $statusText, $mNeed)) {
    $runsNeeded = (int)$mNeed[1];
    $ballsLeft = (int)$mNeed[2];
    $target = (string)($latestRuns + $runsNeeded);
    if ($ballsLeft > 0) {
        $rrr = number_format(($runsNeeded * 6.0) / $ballsLeft, 2);
    }
}

$inningsList = [];
$rawScorecards = $scorecardData['scorecard'] ?? [];
foreach ($rawScorecards as $sc) {
    $battingRows = [];
    foreach (($sc['batting'] ?? []) as $bat) {
        $batsmanName = (string)($bat['batsman']['name'] ?? ($bat['batsmanName'] ?? ''));
        $dismissal = (string)($bat['dismissal-text'] ?? ($bat['dismissal'] ?? ''));
        $isNotOut = stripos($dismissal, 'not out') !== false || stripos($dismissal, 'batting') !== false || $dismissal === '';
        $battingRows[] = [
            'name'       => $batsmanName,
            'runs'       => (int)($bat['r'] ?? 0),
            'balls'      => (int)($bat['b'] ?? 0),
            'fours'      => (int)($bat['4s'] ?? 0),
            'sixes'      => (int)($bat['6s'] ?? 0),
            'strikeRate' => (string)($bat['sr'] ?? '0.0'),
            'dismissal'  => $dismissal !== '' ? $dismissal : 'not out',
            'isOnStrike' => $isNotOut && !$matchEnded
        ];
    }

    $bowlingRows = [];
    foreach (($sc['bowling'] ?? []) as $bowl) {
        $bowlingRows[] = [
            'name'    => (string)($bowl['bowler']['name'] ?? ($bowl['bowlerName'] ?? '')),
            'overs'   => (string)($bowl['o'] ?? '0'),
            'maidens' => (int)($bowl['m'] ?? 0),
            'runs'    => (int)($bowl['r'] ?? 0),
            'wickets' => (int)($bowl['w'] ?? 0),
            'economy' => (string)($bowl['eco'] ?? '0.0')
        ];
    }

    $fowRows = [];
    foreach (($sc['fallOfWickets'] ?? ($sc['fow'] ?? [])) as $fow) {
        if (is_array($fow)) {
            $fowRows[] = [
                'score'  => (string)($fow['score'] ?? ''),
                'batsman'=> (string)($fow['batsman'] ?? ($fow['player'] ?? '')),
                'over'   => (string)($fow['over'] ?? '')
            ];
        }
    }

    $partnerships = [];
    foreach (($sc['partnerships'] ?? []) as $p) {
        if (is_array($p)) {
            $partnerships[] = [
                'batsman1' => (string)($p['batsman1'] ?? ''),
                'batsman2' => (string)($p['batsman2'] ?? ''),
                'runs'     => (int)($p['runs'] ?? 0),
                'balls'    => (int)($p['balls'] ?? 0)
            ];
        }
    }

    $inningsList[] = [
        'inningName'    => (string)($sc['inning'] ?? 'Innings'),
        'extras'        => isset($sc['extras']) ? json_encode($sc['extras']) : '',
        'batting'       => $battingRows,
        'bowling'       => $bowlingRows,
        'fallOfWickets' => $fowRows,
        'partnerships'  => $partnerships
    ];
}

$playingXI = [];
if (is_array($squadData)) {
    foreach ($squadData as $sq) {
        $tName = (string)($sq['teamName'] ?? '');
        $players = [];
        foreach (($sq['players'] ?? []) as $pl) {
            $players[] = (string)($pl['name'] ?? '');
        }
        if ($tName !== '' && !empty($players)) {
            $playingXI[] = [
                'teamName' => $tName,
                'players'  => $players
            ];
        }
    }
}

$tossWinner = (string)($info['tossWinner'] ?? '');
$tossChoice = (string)($info['tossChoice'] ?? '');
$tossResult = ($tossWinner !== '') ? trim("{$tossWinner} won the toss and elected to {$tossChoice}") : 'Toss details unavailable';

$officials = [];
foreach (['umpires', 'referee'] as $offKey) {
    if (!empty($info[$offKey])) {
        if (is_array($info[$offKey])) {
            foreach ($info[$offKey] as $o) $officials[] = (string)$o;
        } else {
            $officials[] = (string)$info[$offKey];
        }
    }
}

$details = [
    'id'             => (string)($info['id'] ?? $matchId),
    'title'          => (string)($info['name'] ?? "$teamA vs $teamB"),
    'teamA'          => $teamA,
    'teamB'          => $teamB,
    'teamAFlag'      => countryFlagForTeam($teamA),
    'teamBFlag'      => countryFlagForTeam($teamB),
    'format'         => normalizeMatchFormat((string)($info['matchType'] ?? ''), (string)($info['name'] ?? '')),
    'venue'          => (string)($info['venue'] ?? 'Venue TBA'),
    'statusText'     => $statusText,
    'isLive'         => ($matchStarted && !$matchEnded),
    'currentScore'   => $latestScore,
    'currentOvers'   => $latestOvers,
    'currentWickets' => $latestWickets,
    'currentRunRate' => $crr,
    'target'         => $target,
    'requiredRunRate'=> $rrr,
    'battingTeam'    => $battingTeam,
    'tossResult'     => $tossResult,
    'officials'      => $officials,
    'recentOvers'    => [],
    'commentary'     => [],
    'playingXI'      => $playingXI,
    'innings'        => $inningsList
];

$lastUpdated = date(DATE_ATOM);
writeCache($cacheKey, [
    'lastUpdated' => $lastUpdated,
    'data'        => $details
]);

http_response_code(200);
echo json_encode([
    "status"      => "success",
    "lastUpdated" => $lastUpdated,
    "cached"      => false,
    "data"        => $details
]);
