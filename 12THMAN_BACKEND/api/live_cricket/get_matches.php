<?php
// ==========================================================
// 12THMAN BACKEND - LIVE INTERNATIONAL CRICKET MATCHES PROXY
// Endpoint: GET /api/live_cricket/get_matches.php
// Query params:
//   category = LIVE | UPCOMING | RESULTS
//   format   = ALL | TEST | ODI | T20I
//   gender   = ALL | MENS | WOMENS
// ==========================================================

require_once __DIR__ . '/config.php';

$category = strtoupper(trim($_GET['category'] ?? 'LIVE'));
$format   = strtoupper(trim($_GET['format'] ?? 'ALL'));
$gender   = strtoupper(trim($_GET['gender'] ?? 'ALL'));

$cfg = getCricketApiConfig();
if (empty($cfg['api_key'])) {
    http_response_code(503);
    echo json_encode([
        "status"  => "error",
        "code"    => "API_KEY_NOT_CONFIGURED",
        "message" => "Live Cricket API key is not configured on the backend. Add CRICKET_API_KEY in 12THMAN_BACKEND/.env or server environment variables."
    ]);
    exit();
}

$ttl = ($category === 'LIVE') ? 20 : 120;
$cacheKey = "matches_{$cfg['provider']}_{$category}";
$cachedPayload = readCache($cacheKey, $ttl);

$rawMatches = null;
$fromCache = false;

if ($cachedPayload !== null && isset($cachedPayload['matches'])) {
    $rawMatches = $cachedPayload['matches'];
    $lastUpdated = $cachedPayload['lastUpdated'] ?? date(DATE_ATOM);
    $fromCache = true;
} else {
    $apiKey = urlencode($cfg['api_key']);
    if ($category === 'UPCOMING') {
        $url = "https://api.cricapi.com/v1/matches?apikey={$apiKey}&offset=0";
    } else {
        $url = "https://api.cricapi.com/v1/currentMatches?apikey={$apiKey}&offset=0";
    }

    $res = httpGetJson($url);
    if (!$res['ok'] || !is_array($res['data'])) {
        $statusCode = ($res['http_code'] === 429) ? 429 : 502;
        http_response_code($statusCode);
        echo json_encode([
            "status"  => "error",
            "code"    => ($statusCode === 429) ? "RATE_LIMITED" : "UPSTREAM_ERROR",
            "message" => $res['error'] ?: "Failed to fetch live cricket data from provider."
        ]);
        exit();
    }

    $body = $res['data'];
    if (($body['status'] ?? '') !== 'success') {
        $reason = (string)($body['reason'] ?? 'Cricket API returned an error.');
        $isRateLimit = stripos($reason, 'limit') !== false || stripos($reason, 'hits') !== false;
        http_response_code($isRateLimit ? 429 : 502);
        echo json_encode([
            "status"  => "error",
            "code"    => $isRateLimit ? "RATE_LIMITED" : "PROVIDER_ERROR",
            "message" => $reason
        ]);
        exit();
    }

    $rawMatches = is_array($body['data'] ?? null) ? $body['data'] : [];
    $lastUpdated = date(DATE_ATOM);
    writeCache($cacheKey, [
        'lastUpdated' => $lastUpdated,
        'matches'     => $rawMatches
    ]);
}

$normalized = [];
foreach ($rawMatches as $m) {
    if (!is_array($m) || !isInternationalMatch($m)) {
        continue;
    }

    $matchStarted = (bool)($m['matchStarted'] ?? false);
    $matchEnded   = (bool)($m['matchEnded'] ?? false);

    if ($category === 'LIVE' && (!$matchStarted || $matchEnded)) {
        continue;
    }
    if ($category === 'UPCOMING' && $matchStarted) {
        continue;
    }
    if ($category === 'RESULTS' && !$matchEnded) {
        continue;
    }

    $mFormat = normalizeMatchFormat((string)($m['matchType'] ?? ''), (string)($m['name'] ?? ''));
    if ($format !== 'ALL' && $mFormat !== $format) {
        continue;
    }

    $mGender = detectMatchGender($m);
    if ($gender !== 'ALL' && $mGender !== $gender) {
        continue;
    }

    $teams = $m['teams'] ?? [];
    $teamA = (string)($teams[0] ?? 'Team A');
    $teamB = (string)($teams[1] ?? 'Team B');

    $teamInfo = $m['teamInfo'] ?? [];
    $teamALogo = '';
    $teamBLogo = '';
    $teamAShort = strtoupper(substr(preg_replace('/[^A-Za-z]/', '', $teamA), 0, 3));
    $teamBShort = strtoupper(substr(preg_replace('/[^A-Za-z]/', '', $teamB), 0, 3));
    foreach ($teamInfo as $ti) {
        $tName = strtolower((string)($ti['name'] ?? ''));
        if ($tName === strtolower($teamA)) {
            $teamALogo = (string)($ti['img'] ?? '');
            if (!empty($ti['shortname'])) $teamAShort = strtoupper((string)$ti['shortname']);
        } elseif ($tName === strtolower($teamB)) {
            $teamBLogo = (string)($ti['img'] ?? '');
            if (!empty($ti['shortname'])) $teamBShort = strtoupper((string)$ti['shortname']);
        }
    }

    $scores = $m['score'] ?? [];
    $teamAScore = '';
    $teamAOvers = '';
    $teamBScore = '';
    $teamBOvers = '';
    $currentInningsScore = '';
    $currentOvers = '';

    foreach ($scores as $sc) {
        $inning = (string)($sc['inning'] ?? '');
        $r = (int)($sc['r'] ?? 0);
        $w = (int)($sc['w'] ?? 0);
        $o = (string)($sc['o'] ?? '0');
        $scoreStr = "{$r}/{$w}";
        $oversStr = "{$o} ov";

        if (stripos($inning, $teamA) !== false) {
            $teamAScore = $scoreStr;
            $teamAOvers = $oversStr;
        } elseif (stripos($inning, $teamB) !== false) {
            $teamBScore = $scoreStr;
            $teamBOvers = $oversStr;
        }
        $currentInningsScore = "{$scoreStr} ({$o} ov)";
        $currentOvers = $o;
    }

    $statusText = (string)($m['status'] ?? '');
    $targetText = '';
    if (preg_match('/need\s+(\d+)\s+runs/i', $statusText, $matchesNeed)) {
        $targetText = "Need {$matchesNeed[1]} runs";
    } elseif (preg_match('/target\s+(\d+)/i', $statusText, $matchesTarget)) {
        $targetText = "Target {$matchesTarget[1]}";
    }

    $normalized[] = [
        'id'                  => (string)($m['id'] ?? ''),
        'title'               => (string)($m['name'] ?? "$teamA vs $teamB"),
        'teamA'               => $teamA,
        'teamB'               => $teamB,
        'teamAShort'          => $teamAShort,
        'teamBShort'          => $teamBShort,
        'teamAFlag'           => countryFlagForTeam($teamA),
        'teamBFlag'           => countryFlagForTeam($teamB),
        'teamALogo'           => $teamALogo,
        'teamBLogo'           => $teamBLogo,
        'teamAScore'          => $teamAScore,
        'teamAOvers'          => $teamAOvers,
        'teamBScore'          => $teamBScore,
        'teamBOvers'          => $teamBOvers,
        'currentScore'        => $currentInningsScore,
        'currentOvers'        => $currentOvers,
        'format'              => $mFormat,
        'gender'              => $mGender,
        'statusText'          => $statusText,
        'matchState'          => ($matchStarted && !$matchEnded) ? 'LIVE' : ($matchEnded ? 'RESULTS' : 'UPCOMING'),
        'isLive'              => ($matchStarted && !$matchEnded),
        'targetInfo'          => $targetText,
        'venue'               => (string)($m['venue'] ?? 'Venue TBA'),
        'dateTimeGmt'         => (string)($m['dateTimeGMT'] ?? ($m['date'] ?? '')),
    ];
}

http_response_code(200);
echo json_encode([
    "status"      => "success",
    "lastUpdated" => $lastUpdated,
    "cached"      => $fromCache,
    "data"        => $normalized
]);
