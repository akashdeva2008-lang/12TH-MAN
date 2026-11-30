<?php
// ==========================================================
// 12THMAN BACKEND – LIVE CRICKET MATCHES (ESPN, NO API KEY)
// Endpoint: GET /api/live_cricket/get_matches.php
// Query:
//   category = LIVE | UPCOMING | RESULTS  (default: LIVE)
//   format   = ALL | TEST | ODI | T20I    (default: ALL)
//   gender   = ALL | MENS | WOMENS        (default: ALL)
// ==========================================================

require_once __DIR__ . '/config.php';

header('Content-Type: application/json; charset=utf-8');
header('Access-Control-Allow-Origin: *');

$category = strtoupper(trim($_GET['category'] ?? 'LIVE'));
$format   = strtoupper(trim($_GET['format']   ?? 'ALL'));
$gender   = strtoupper(trim($_GET['gender']   ?? 'ALL'));

if (!in_array($category, ['LIVE', 'UPCOMING', 'RESULTS'], true)) $category = 'LIVE';
if (!in_array($format,   ['ALL', 'TEST', 'ODI', 'T20I'],  true)) $format   = 'ALL';
if (!in_array($gender,   ['ALL', 'MENS', 'WOMENS'],        true)) $gender   = 'ALL';

// ---- Cache ----
$ttl      = ($category === 'LIVE') ? ESPN_TTL_LIVE : ESPN_TTL_RESULTS;
$cacheKey = "espn_matches_{$category}_{$format}_{$gender}";
$cached   = readCache($cacheKey, $ttl);
if ($cached !== null && isset($cached['data'])) {
    echo json_encode([
        'status'      => 'success',
        'lastUpdated' => $cached['lastUpdated'] ?? date(DATE_ATOM),
        'cached'      => true,
        'data'        => $cached['data'],
    ], JSON_UNESCAPED_UNICODE);
    exit();
}

// ---- Step 1: Fetch the scoreboard header to get league + event list ----
$headerRes = espnGet(ESPN_WEB_BASE . '?sport=cricket');
if (!$headerRes['ok'] || empty($headerRes['data']['sports'])) {
    http_response_code(502);
    echo json_encode([
        'status'  => 'error',
        'code'    => 'ESPN_UNAVAILABLE',
        'message' => 'Could not reach ESPN cricket scoreboard. ' . ($headerRes['error'] ?? 'No data returned.'),
    ]);
    exit();
}

$leagues = $headerRes['data']['sports'][0]['leagues'] ?? [];

// ---- Step 2: Fetch each event from ESPN core API ----
$allMatches = [];

foreach ($leagues as $league) {
    $leagueId   = (string)($league['id']   ?? '');
    $leagueName = (string)($league['name'] ?? '');
    $leagueSlug = (string)($league['slug'] ?? '');
    $leagueIsIntl = isEspnLeagueInternational($leagueName);

    // Parse event refs from the events string (space-separated event IDs or empty)
    $eventsStr = trim((string)($league['events'] ?? ''));
    // We'll fetch the event list from core API for this league
    $eventsRes = espnGet(ESPN_CORE_BASE . "/leagues/{$leagueId}/events?limit=10");
    if (!$eventsRes['ok'] || !is_array($eventsRes['data']['items'] ?? null)) {
        continue;
    }

    foreach ($eventsRes['data']['items'] as $evRef) {
        $ref = (string)($evRef['$ref'] ?? '');
        if ($ref === '') continue;

        // Fetch each event detail
        $evRes = espnGet($ref);
        if (!$evRes['ok'] || empty($evRes['data'])) continue;
        $ev = $evRes['data'];

        $eventId   = (string)($ev['id'] ?? '');
        $eventName = (string)($ev['name'] ?? '');
        $matchDate = (string)($ev['date'] ?? '');
        $endDate   = (string)($ev['endDate'] ?? '');
        if ($eventId === '') continue;

        $competitions = $ev['competitions'] ?? [];
        if (empty($competitions)) continue;
        $comp = $competitions[0];

        // Status
        $compStatus = $comp['status'] ?? [];
        $stateType  = '';
        if (is_array($compStatus)) {
            $stateType = strtolower((string)($compStatus['type']['name'] ?? ($compStatus['type']['state'] ?? '')));
        }

        // Map ESPN state to our category
        // ESPN: pre = upcoming, in = live, post = results
        $matchState = 'UPCOMING';
        if ($stateType === 'in'  || $stateType === 'inprogress' || ($comp['liveAvailable'] ?? false)) {
            $matchState = 'LIVE';
        } elseif ($stateType === 'post' || ($comp['recent'] ?? false)) {
            $matchState = 'RESULTS';
        } elseif ($matchDate !== '' && strtotime($matchDate) < time()) {
            $matchState = 'RESULTS';
        }

        // Category filter
        if ($category === 'LIVE'     && $matchState !== 'LIVE')     continue;
        if ($category === 'UPCOMING' && $matchState !== 'UPCOMING') continue;
        if ($category === 'RESULTS'  && $matchState !== 'RESULTS')  continue;

        // Format
        $class      = $comp['class'] ?? [];
        $matchFormat= espnFormatFromClass($class);

        // International filter (use class data first)
        $intlClassId = (string)($class['internationalClassId'] ?? '0');
        $isIntl = ($intlClassId === '1') || $leagueIsIntl || isEspnLeagueInternational($eventName);

        // Format filter
        if ($format !== 'ALL' && $matchFormat !== $format) continue;

        // Gender
        $matchGender = detectGender($leagueName, $eventName);
        if ($gender !== 'ALL' && $matchGender !== $gender) continue;

        // Venue
        $venue = (string)($comp['venue']['fullName'] ?? ($comp['venue']['shortName'] ?? 'Venue TBA'));

        // Competitors (teams)
        $compsData = $comp['competitors'] ?? [];
        $teamA = ['name' => 'Team A', 'short' => 'TMA', 'id' => '0', 'logo' => '', 'flag' => '🏏', 'linescores' => []];
        $teamB = ['name' => 'Team B', 'short' => 'TMB', 'id' => '0', 'logo' => '', 'flag' => '🏏', 'linescores' => []];

        // ESPN may embed team info directly or just refs
        foreach ($compsData as $idx => $ct) {
            $teamData = $ct['team'] ?? [];
            $tid      = '';
            $tname    = '';
            $tshort   = '';

            if (is_array($teamData) && !isset($teamData['$ref'])) {
                $tid    = (string)($teamData['id'] ?? '');
                $tname  = (string)($teamData['displayName'] ?? ($teamData['name'] ?? ''));
                $tshort = (string)($teamData['abbreviation'] ?? ($teamData['shortDisplayName'] ?? ''));
            } else {
                // Need to resolve ref - but that costs extra round trips.
                // Try to get team ID from the competitor $ref URL
                $ctRef = (string)($ct['$ref'] ?? '');
                if (preg_match('#/competitors/(\d+)#', $ctRef, $m)) {
                    $tid = $m[1];
                }
                $ctRes = espnGet($ctRef);
                if ($ctRes['ok']) {
                    $ctData  = $ctRes['data'];
                    $teamRef = (string)($ctData['team']['$ref'] ?? '');
                    if ($teamRef !== '') {
                        $tRes = espnGet($teamRef);
                        if ($tRes['ok']) {
                            $td    = $tRes['data'];
                            $tid   = (string)($td['id'] ?? $tid);
                            $tname = (string)($td['displayName'] ?? ($td['name'] ?? ''));
                            $tshort= (string)($td['abbreviation'] ?? ($td['shortDisplayName'] ?? ''));
                        }
                    }
                    // Linescores ref
                    $lsRef = (string)($ctData['linescores']['$ref'] ?? '');
                    if ($lsRef !== '') {
                        $lsRes = espnGet($lsRef);
                        if ($lsRes['ok']) {
                            $ct['_linescores'] = $lsRes['data']['items'] ?? [];
                        }
                    }
                }
            }

            $entry = [
                'name'       => $tname !== '' ? $tname : ($idx === 0 ? 'Team A' : 'Team B'),
                'short'      => $tshort !== '' ? $tshort : strtoupper(substr(preg_replace('/[^A-Za-z]/', '', $tname), 0, 3)),
                'id'         => $tid,
                'logo'       => espnTeamLogoUrl($tid),
                'flag'       => countryFlagForTeam($tname),
                'linescores' => $ct['_linescores'] ?? [],
            ];
            if ($idx === 0) $teamA = $entry;
            else            $teamB = $entry;
        }

        // If teamB still has fallback name, use teamA's complementary
        if ($teamB['name'] === 'Team B' && $teamA['name'] !== 'Team A') {
            // Extract from event name: "TeamA v TeamB"
            $parts = preg_split('/\s+v\s+/i', $eventName, 2);
            if (count($parts) === 2) {
                $teamB['name']  = trim($parts[1]);
                $teamB['short'] = strtoupper(substr(preg_replace('/[^A-Za-z]/', '', trim($parts[1])), 0, 3));
                $teamB['flag']  = countryFlagForTeam($teamB['name']);
            }
        }

        // Note from competition (live status text)
        $note       = (string)($comp['note'] ?? '');
        $statusText = $note !== '' ? $note : (string)($compStatus['type']['shortDetail'] ?? ($compStatus['type']['detail'] ?? $matchState));

        // Scores from competition status
        $teamAScore = '';
        $teamBScore = '';
        $teamAOvers = '';
        $teamBOvers = '';
        $currentScore = '';
        $currentOvers = '';
        $target = '';

        // Build from linescores if available
        if (!empty($teamA['linescores'])) {
            $sdA = buildScoreDisplay($teamA['linescores']);
            // Use summaryScore to show all innings (e.g. "356 & 307/5d" for a Test)
            $teamAScore  = $sdA['summaryScore'] !== '' ? $sdA['summaryScore'] : $sdA['currentScore'];
            $teamAOvers  = $sdA['currentOvers'];
            if ($sdA['target'] !== '') $target = $sdA['target'];
        }
        if (!empty($teamB['linescores'])) {
            $sdB = buildScoreDisplay($teamB['linescores']);
            $teamBScore  = $sdB['summaryScore'] !== '' ? $sdB['summaryScore'] : $sdB['currentScore'];
            $teamBOvers  = $sdB['currentOvers'];
            if ($sdB['target'] !== '') $target = $sdB['target'];
        }

        // Fall back to competition status display
        if ($teamAScore === '' && $teamBScore === '') {
            $displayScore = (string)($compStatus['displayClock'] ?? '');
            $currentScore = $displayScore;
        }

        $allMatches[] = [
            'id'           => $eventId,
            'leagueId'     => $leagueId,
            'leagueName'   => $leagueName,
            'title'        => $eventName,
            'teamA'        => $teamA['name'],
            'teamB'        => $teamB['name'],
            'teamAShort'   => $teamA['short'],
            'teamBShort'   => $teamB['short'],
            'teamAFlag'    => $teamA['flag'],
            'teamBFlag'    => $teamB['flag'],
            'teamALogo'    => $teamA['logo'],
            'teamBLogo'    => $teamB['logo'],
            'teamAId'      => $teamA['id'],
            'teamBId'      => $teamB['id'],
            'teamAScore'   => $teamAScore,
            'teamBScore'   => $teamBScore,
            'teamAOvers'   => $teamAOvers,
            'teamBOvers'   => $teamBOvers,
            'currentScore' => $currentScore,
            'currentOvers' => $currentOvers,
            'format'       => $matchFormat,
            'gender'       => $matchGender,
            'isInternational' => $isIntl,
            'matchState'   => $matchState,
            'isLive'       => ($matchState === 'LIVE'),
            'statusText'   => $statusText,
            'targetInfo'   => $target !== '' ? "Target {$target}" : '',
            'venue'        => $venue,
            'dateTimeGmt'  => $matchDate,
            'espnUrl'      => (string)($ev['links'][0]['href'] ?? ''),
        ];
    }
}

$lastUpdated = date(DATE_ATOM);
writeCache($cacheKey, ['lastUpdated' => $lastUpdated, 'data' => $allMatches]);

http_response_code(200);
echo json_encode([
    'status'      => 'success',
    'lastUpdated' => $lastUpdated,
    'cached'      => false,
    'data'        => $allMatches,
], JSON_UNESCAPED_UNICODE);
