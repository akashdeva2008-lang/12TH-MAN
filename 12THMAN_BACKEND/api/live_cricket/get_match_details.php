<?php
// ==========================================================
// 12THMAN BACKEND – LIVE CRICKET MATCH DETAILS (ESPN, NO KEY)
// Endpoint: GET /api/live_cricket/get_match_details.php
// Required: match_id=<espn_event_id>&league_id=<league_id>
// Optional: league_id (improves fetch accuracy)
// ==========================================================

require_once __DIR__ . '/config.php';

header('Content-Type: application/json; charset=utf-8');
header('Access-Control-Allow-Origin: *');

$matchId  = trim($_GET['match_id'] ?? $_GET['id'] ?? '');
$leagueId = trim($_GET['league_id'] ?? '');

if ($matchId === '') {
    http_response_code(400);
    echo json_encode(['status' => 'error', 'message' => 'match_id is required.']);
    exit();
}

// ---- Cache ----
$cacheKey = "espn_details_" . md5($matchId . $leagueId);
$cached   = readCache($cacheKey, ESPN_TTL_DETAILS);
if ($cached !== null && isset($cached['data'])) {
    echo json_encode([
        'status'      => 'success',
        'lastUpdated' => $cached['lastUpdated'] ?? date(DATE_ATOM),
        'cached'      => true,
        'data'        => $cached['data'],
    ], JSON_UNESCAPED_UNICODE);
    exit();
}

// ---- Fetch event from ESPN ----
// If we have league ID, use precise URL; otherwise try to find it
$eventData = null;
$usedLeagueId = $leagueId;

if ($leagueId !== '') {
    $res = espnGet(ESPN_CORE_BASE . "/leagues/{$leagueId}/events/{$matchId}");
    if ($res['ok']) $eventData = $res['data'];
}

// Fallback: try without league
if ($eventData === null) {
    $res = espnGet(ESPN_CORE_BASE . "/events/{$matchId}");
    if ($res['ok']) $eventData = $res['data'];
}

if ($eventData === null || empty($eventData)) {
    http_response_code(404);
    echo json_encode([
        'status'  => 'error',
        'code'    => 'MATCH_NOT_FOUND',
        'message' => "Could not fetch match details for event ID {$matchId} from ESPN.",
    ]);
    exit();
}

$eventName = (string)($eventData['name'] ?? '');
$matchDate = (string)($eventData['date']    ?? '');
$endDate   = (string)($eventData['endDate'] ?? '');

$competitions = $eventData['competitions'] ?? [];
if (empty($competitions)) {
    http_response_code(404);
    echo json_encode(['status' => 'error', 'code' => 'NO_COMPETITION', 'message' => 'No competition data found.']);
    exit();
}
$comp = $competitions[0];
$compId = (string)($comp['id'] ?? $matchId);

// Extract league from competition ref
$compRef = (string)($comp['$ref'] ?? '');
preg_match('#/leagues/(\d+)/#', $compRef, $lMatch);
$resolvedLeagueId = $lMatch[1] ?? $leagueId;
if ($resolvedLeagueId === '' && $usedLeagueId !== '') $resolvedLeagueId = $usedLeagueId;

// Status / state
$compStatus = $comp['status'] ?? [];
$stateType  = '';
if (is_array($compStatus)) {
    $stateType = strtolower((string)($compStatus['type']['name'] ?? ($compStatus['type']['state'] ?? '')));
}
$isLive = ($stateType === 'in' || $stateType === 'inprogress' || ($comp['liveAvailable'] ?? false));
$isEnded= ($stateType === 'post' || ($comp['recent'] ?? false));
$statusText = (string)($comp['note'] ?? ($compStatus['type']['shortDetail'] ?? ($compStatus['type']['detail'] ?? '')));

// Class / format
$class       = $comp['class'] ?? [];
$matchFormat = espnFormatFromClass($class);
$intlClassId = (string)($class['internationalClassId'] ?? '0');

// Venue
$venue = (string)($comp['venue']['fullName'] ?? ($comp['venue']['shortName'] ?? 'Venue TBA'));

// ---- Competitors ----
$compsData  = $comp['competitors'] ?? [];
$teamA = ['name' => 'Team A', 'short' => 'TMA', 'id' => '0', 'logo' => '', 'flag' => '🏏'];
$teamB = ['name' => 'Team B', 'short' => 'TMB', 'id' => '0', 'logo' => '', 'flag' => '🏏'];

function resolveCompetitor(array $ct, string $leagueId, string $matchId, string $compId): array {
    $tid = ''; $tname = ''; $tshort = '';
    $ctRef = (string)($ct['$ref'] ?? '');

    // Try direct team data
    $teamData = $ct['team'] ?? [];
    if (is_array($teamData) && isset($teamData['id'])) {
        $tid   = (string)($teamData['id'] ?? '');
        $tname = (string)($teamData['displayName'] ?? ($teamData['name'] ?? ''));
        $tshort= (string)($teamData['abbreviation'] ?? ($teamData['shortDisplayName'] ?? ''));
    } else {
        // Resolve competitor ref
        if ($ctRef !== '') {
            $ctRes = espnGet($ctRef);
            if ($ctRes['ok']) {
                $ctData  = $ctRes['data'];
                $teamRef2 = (string)($ctData['team']['$ref'] ?? '');
                if ($teamRef2 !== '') {
                    $tRes = espnGet($teamRef2);
                    if ($tRes['ok']) {
                        $td    = $tRes['data'];
                        $tid   = (string)($td['id'] ?? '');
                        $tname = (string)($td['displayName'] ?? ($td['name'] ?? ''));
                        $tshort= (string)($td['abbreviation'] ?? ($td['shortDisplayName'] ?? ''));
                    }
                }
            }
        }
    }

    return [
        'name'  => $tname  !== '' ? $tname  : 'Team',
        'short' => $tshort !== '' ? $tshort : strtoupper(substr(preg_replace('/[^A-Za-z]/', '', $tname), 0, 3)),
        'id'    => $tid,
        'logo'  => espnTeamLogoUrl($tid),
        'flag'  => countryFlagForTeam($tname),
    ];
}

foreach ($compsData as $idx => $ct) {
    $entry = resolveCompetitor($ct, $resolvedLeagueId, $matchId, $compId);
    if ($idx === 0) $teamA = $entry;
    else            $teamB = $entry;
}

// ---- Linescores (innings scores) ----
function fetchLinescores(string $leagueId, string $matchId, string $compId, string $competitorId): array {
    if ($leagueId === '' || $competitorId === '') return [];
    $url = ESPN_CORE_BASE . "/leagues/{$leagueId}/events/{$matchId}/competitions/{$compId}/competitors/{$competitorId}/linescores/1";
    $res = espnGet($url);
    return ($res['ok'] && is_array($res['data']['items'] ?? null)) ? $res['data']['items'] : [];
}

// Get competitor ESPN IDs from ref
$compAId = ''; $compBId = '';
foreach ($compsData as $idx => $ct) {
    $ctRef = (string)($ct['$ref'] ?? '');
    if (preg_match('#/competitors/(\d+)#', $ctRef, $m)) {
        $cid = $m[1];
        // Also need to check team
        $teamData = $ct['team'] ?? [];
        $tid      = '';
        if (is_array($teamData) && isset($teamData['id'])) {
            $tid = (string)$teamData['id'];
        }
        if ($idx === 0) { $compAId = $cid ?: ($teamA['id'] ?? ''); }
        else            { $compBId = $cid ?: ($teamB['id'] ?? ''); }
    } else {
        if ($idx === 0) $compAId = $teamA['id'] ?? '';
        else            $compBId = $teamB['id'] ?? '';
    }
}

$linesA = fetchLinescores($resolvedLeagueId, $matchId, $compId, $compAId);
$linesB = fetchLinescores($resolvedLeagueId, $matchId, $compId, $compBId);

$sdA = buildScoreDisplay($linesA);
$sdB = buildScoreDisplay($linesB);

// Build innings display
$inningsList = [];

// Team A innings
foreach ($sdA['allInnings'] as $ls) {
    $runsStr = $ls['runs'] > 0 ? (string)$ls['runs'] : ($ls['isCurrent'] ? 'Yet to bat' : '');
    if ($runsStr === '') continue;
    $wkStr = $ls['wickets'] > 0 ? '/' . $ls['wickets'] : ($ls['desc'] === 'all out' ? '/10' : '');
    $inningsList[] = [
        'inningName'    => $teamA['name'] . ' Innings ' . $ls['period'],
        'score'         => $ls['score'],
        'overs'         => number_format($ls['overs'], 1),
        'teamId'        => $teamA['id'],
        'extras'        => '',
        'batting'       => [],
        'bowling'       => [],
        'fallOfWickets' => [],
        'partnerships'  => [],
    ];
}

// Team B innings
foreach ($sdB['allInnings'] as $ls) {
    $runsStr = $ls['runs'] > 0 ? (string)$ls['runs'] : ($ls['isCurrent'] ? 'Yet to bat' : '');
    if ($runsStr === '') continue;
    $inningsList[] = [
        'inningName'    => $teamB['name'] . ' Innings ' . $ls['period'],
        'score'         => $ls['score'],
        'overs'         => number_format($ls['overs'], 1),
        'teamId'        => $teamB['id'],
        'extras'        => '',
        'batting'       => [],
        'bowling'       => [],
        'fallOfWickets' => [],
        'partnerships'  => [],
    ];
}

// ---- Leaders (top performers) ----
$leadersData = [];
$leadersRef  = (string)($comp['leaders']['$ref'] ?? '');
if ($leadersRef !== '') {
    $leadRes = espnGet($leadersRef);
    if ($leadRes['ok'] && is_array($leadRes['data']['items'] ?? null)) {
        foreach ($leadRes['data']['items'] as $leadItem) {
            $leadRef2 = (string)($leadItem['$ref'] ?? '');
            if ($leadRef2 === '') continue;
            $lRes = espnGet($leadRef2);
            if (!$lRes['ok']) continue;
            $ld = $lRes['data'];
            $catName = (string)($ld['name'] ?? ($ld['displayName'] ?? ''));
            $leaders = [];
            foreach (($ld['leaders'] ?? []) as $ldr) {
                $athleteRef = (string)($ldr['athlete']['$ref'] ?? '');
                $athName    = '';
                if ($athleteRef !== '') {
                    $athRes = espnGet($athleteRef);
                    if ($athRes['ok']) {
                        $athName = (string)($athRes['data']['displayName'] ?? ($athRes['data']['fullName'] ?? ''));
                    }
                }
                $leaders[] = [
                    'name'         => $athName,
                    'displayValue' => (string)($ldr['displayValue'] ?? ''),
                    'value'        => (float)($ldr['value'] ?? 0),
                ];
            }
            if (!empty($leaders)) {
                $leadersData[] = ['category' => $catName, 'leaders' => $leaders];
            }
        }
    }
}

// ---- Run rate calculation ----
$crr = '';
$rrr = '';
$target = '';

// From Team A score data
if ($sdA['currentRuns'] > 0 && (float)$sdA['currentOvers'] > 0) {
    $crr = number_format($sdA['currentRuns'] / (float)$sdA['currentOvers'], 2);
}
if ($sdA['target'] !== '') $target = $sdA['target'];
if ($sdB['target'] !== '') $target = $sdB['target'];

// From status text
if (preg_match('/need\s+(\d+)\s+runs\s+in\s+(\d+)\s+balls/i', $statusText, $mn)) {
    $runsNeeded = (int)$mn[1];
    $ballsLeft  = (int)$mn[2];
    if ($ballsLeft > 0) {
        $rrr = number_format(($runsNeeded * 6.0) / $ballsLeft, 2);
    }
    if ($target === '') {
        $curRuns = max($sdA['currentRuns'], $sdB['currentRuns']);
        $target  = (string)($curRuns + $runsNeeded);
    }
}

// Match gender
$matchGender = detectGender((string)($eventData['leagues'][0]['$ref'] ?? ''), $eventName);

// ---- Build final detail object ----
$details = [
    'id'               => $matchId,
    'leagueId'         => $resolvedLeagueId,
    'title'            => $eventName,
    'teamA'            => $teamA['name'],
    'teamB'            => $teamB['name'],
    'teamAShort'       => $teamA['short'],
    'teamBShort'       => $teamB['short'],
    'teamAFlag'        => $teamA['flag'],
    'teamBFlag'        => $teamB['flag'],
    'teamALogo'        => $teamA['logo'],
    'teamBLogo'        => $teamB['logo'],
    'teamAId'          => $teamA['id'],
    'teamBId'          => $teamB['id'],
    'format'           => $matchFormat,
    'gender'           => $matchGender,
    'venue'            => $venue,
    'dateTimeGmt'      => $matchDate,
    'isLive'           => $isLive,
    'isEnded'          => $isEnded,
    'matchState'       => $isLive ? 'LIVE' : ($isEnded ? 'RESULTS' : 'UPCOMING'),
    'statusText'       => $statusText,
    'teamAScore'       => $sdA['currentScore'],
    'teamBScore'       => $sdB['currentScore'],
    'teamAOvers'       => $sdA['currentOvers'],
    'teamBOvers'       => $sdB['currentOvers'],
    'currentScore'     => ($isLive ? ($sdA['currentScore'] ?: $sdB['currentScore']) : ''),
    'currentOvers'     => ($isLive ? ($sdA['currentOvers'] ?: $sdB['currentOvers']) : ''),
    'currentRunRate'   => $crr,
    'requiredRunRate'  => $rrr,
    'target'           => $target,
    'battingTeam'      => '',           // Not easily available from ESPN without deeper fetch
    'tossResult'       => 'Toss details unavailable',
    'officials'        => [],
    'recentOvers'      => [],
    'commentary'       => [],
    'playingXI'        => [],
    'innings'          => $inningsList,
    'leaders'          => $leadersData,
    'espnUrl'          => (string)($eventData['links'][0]['href'] ?? ''),
];

$lastUpdated = date(DATE_ATOM);
writeCache($cacheKey, ['lastUpdated' => $lastUpdated, 'data' => $details]);

http_response_code(200);
echo json_encode([
    'status'      => 'success',
    'lastUpdated' => $lastUpdated,
    'cached'      => false,
    'data'        => $details,
], JSON_UNESCAPED_UNICODE);
