<?php
// ==========================================================
// 12THMAN BACKEND – LIVE CRICKET CONFIG (ESPN – NO API KEY)
// Data sourced from ESPN public endpoints (no key required).
// ==========================================================

// ESPN API base URLs
define('ESPN_CORE_BASE',      'http://new.core.espnuk.org/v2/sports/cricket');
define('ESPN_WEB_BASE',       'https://site.web.api.espn.com/apis/personalized/v2/scoreboard/header');
define('ESPN_UA',             'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/120.0.0.0 Safari/537.36');

// Cache TTL (seconds)
define('ESPN_TTL_LIVE',       25);
define('ESPN_TTL_UPCOMING',   120);
define('ESPN_TTL_RESULTS',    120);
define('ESPN_TTL_DETAILS',    20);

// International league IDs to include (non-domestic)
// ESPN leagueType is not available on the header endpoint, so we filter by name instead.
define('ESPN_INTL_KEYWORDS', [
    'tour of', 'series', 'test', 'odi', 't20i', 't20 international',
    'world cup', 'championship', 'tri-series', 'bilateral',
]);

// Country names for international match detection & flag mapping
define('ESPN_INTL_TEAMS', [
    'india','australia','england','pakistan','new zealand','south africa',
    'sri lanka','west indies','bangladesh','afghanistan','ireland','zimbabwe',
    'scotland','netherlands','nepal','usa','united states','uae',
    'united arab emirates','oman','namibia','canada','papua new guinea',
    'hong kong','kenya','uganda','thailand','malaysia','kuwait',
    'bahrain','qatar','singapore','jersey','italy','germany',
    'nigeria','tanzania','rwanda','japan','indonesia',
]);

// ----------------------------------------------------------------
// Cache helpers
// ----------------------------------------------------------------
function getCacheDir(): string {
    $dir = __DIR__ . '/cache';
    if (!is_dir($dir)) {
        @mkdir($dir, 0755, true);
    }
    return $dir;
}

function readCache(string $key, int $ttlSeconds): ?array {
    $file = getCacheDir() . '/' . preg_replace('/[^a-zA-Z0-9_-]/', '_', $key) . '.json';
    if (!file_exists($file)) return null;
    if ((time() - filemtime($file)) > $ttlSeconds) return null;
    $raw = @file_get_contents($file);
    if ($raw === false) return null;
    $decoded = json_decode($raw, true);
    return is_array($decoded) ? $decoded : null;
}

function writeCache(string $key, array $data): void {
    $file = getCacheDir() . '/' . preg_replace('/[^a-zA-Z0-9_-]/', '_', $key) . '.json';
    @file_put_contents($file, json_encode($data, JSON_UNESCAPED_UNICODE));
}

// ----------------------------------------------------------------
// HTTP helper with ESPN user-agent
// ----------------------------------------------------------------
function espnGet(string $url, int $timeoutSeconds = 14): array {
    $headers = [
        'User-Agent: ' . ESPN_UA,
        'Accept: application/json',
        'Accept-Language: en-US,en;q=0.9',
        'Origin: https://www.espn.com',
        'Referer: https://www.espn.com/',
    ];

    if (function_exists('curl_init')) {
        $ch = curl_init($url);
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT        => $timeoutSeconds,
            CURLOPT_CONNECTTIMEOUT => 8,
            CURLOPT_FOLLOWLOCATION => true,
            CURLOPT_HTTPHEADER     => $headers,
            CURLOPT_SSL_VERIFYPEER => false,   // ESPN core uses http anyway
            CURLOPT_SSL_VERIFYHOST => 0,
        ]);
        $body    = curl_exec($ch);
        $httpCode= (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $err     = curl_error($ch);
        curl_close($ch);

        if ($body === false || $body === '') {
            return ['ok' => false, 'code' => 0, 'error' => $err ?: 'cURL empty response', 'data' => null];
        }
        $json = json_decode($body, true);
        return [
            'ok'    => ($httpCode >= 200 && $httpCode < 300) && is_array($json),
            'code'  => $httpCode,
            'error' => null,
            'data'  => $json,
        ];
    }

    // Fallback: stream context
    $headerStr = implode("\r\n", $headers);
    $ctx = stream_context_create(['http' => [
        'method'        => 'GET',
        'timeout'       => $timeoutSeconds,
        'header'        => $headerStr,
        'ignore_errors' => true,
    ]]);
    $body = @file_get_contents($url, false, $ctx);
    if ($body === false) {
        return ['ok' => false, 'code' => 0, 'error' => 'HTTP request failed', 'data' => null];
    }
    $json = json_decode($body, true);
    return ['ok' => is_array($json), 'code' => 200, 'error' => null, 'data' => $json];
}

// ----------------------------------------------------------------
// Team logo URL from ESPN CDN
// ----------------------------------------------------------------
function espnTeamLogoUrl(string $teamId): string {
    if ($teamId === '' || $teamId === '0') return '';
    return "https://a.espncdn.com/i/teamlogos/cricket/500/{$teamId}.png";
}

// ----------------------------------------------------------------
// Country flag emoji
// ----------------------------------------------------------------
function countryFlagForTeam(string $teamName): string {
    $n = strtolower(trim($teamName));
    $map = [
        'india'               => '🇮🇳', 'ind' => '🇮🇳',
        'australia'           => '🇦🇺', 'aus' => '🇦🇺',
        'england'             => '🏴󠁧󠁢󠁥󠁮󠁧󠁿', 'eng' => '🏴󠁧󠁢󠁥󠁮󠁧󠁿',
        'pakistan'            => '🇵🇰', 'pak' => '🇵🇰',
        'new zealand'         => '🇳🇿', 'nz'  => '🇳🇿',
        'south africa'        => '🇿🇦', 'sa'  => '🇿🇦',
        'sri lanka'           => '🇱🇰', 'sl'  => '🇱🇰',
        'west indies'         => '🌴', 'wi'  => '🌴',
        'bangladesh'          => '🇧🇩', 'ban' => '🇧🇩',
        'afghanistan'         => '🇦🇫', 'afg' => '🇦🇫',
        'ireland'             => '🇮🇪', 'ire' => '🇮🇪',
        'zimbabwe'            => '🇿🇼', 'zim' => '🇿🇼',
        'scotland'            => '🏴󠁧󠁢󠁳󠁣󠁴󠁿', 'sco' => '🏴󠁧󠁢󠁳󠁣󠁴󠁿',
        'netherlands'         => '🇳🇱', 'ned' => '🇳🇱',
        'nepal'               => '🇳🇵', 'nep' => '🇳🇵',
        'usa'                 => '🇺🇸', 'united states' => '🇺🇸',
        'uae'                 => '🇦🇪', 'united arab emirates' => '🇦🇪',
        'oman'                => '🇴🇲',
        'namibia'             => '🇳🇦',
        'canada'              => '🇨🇦',
        'papua new guinea'    => '🇵🇬', 'png' => '🇵🇬',
        'hong kong'           => '🇭🇰',
        'kenya'               => '🇰🇪',
        'uganda'              => '🇺🇬',
        'thailand'            => '🇹🇭',
        'malaysia'            => '🇲🇾',
    ];
    foreach ($map as $key => $flag) {
        if ($n === $key || str_contains($n, $key)) {
            return $flag;
        }
    }
    return '🏏';
}

// ----------------------------------------------------------------
// Determine if a league/event looks international
// ----------------------------------------------------------------
function isEspnLeagueInternational(string $leagueName, string $eventType = ''): bool {
    $ln = strtolower($leagueName);
    $et = strtolower($eventType);

    // Explicit international event types from ESPN class data
    if (in_array($et, ['test', 'odi', 't20i', 't20 international'], true)) return true;

    // Name-based keywords
    foreach (ESPN_INTL_KEYWORDS as $kw) {
        if (str_contains($ln, $kw)) return true;
    }

    // Contains two country names
    $matches = 0;
    foreach (ESPN_INTL_TEAMS as $country) {
        if (str_contains($ln, $country)) {
            $matches++;
            if ($matches >= 2) return true;
        }
    }
    return false;
}

// ----------------------------------------------------------------
// Determine match format from ESPN class data
// ----------------------------------------------------------------
function espnFormatFromClass(array $class): string {
    $et = strtolower((string)($class['eventType'] ?? ''));
    $gc = (string)($class['generalClassCard'] ?? '');
    if ($et === 'test' || $gc === 'Test') return 'TEST';
    if ($et === 'odi')                    return 'ODI';
    if (str_contains($et, 't20i') || str_contains($et, 't20 international')) return 'T20I';
    if (str_contains($et, 't20'))         return 'T20I';
    if ($gc !== '')                       return strtoupper($gc);
    return 'T20I';
}

// ----------------------------------------------------------------
// Build score display string from linescores
// ----------------------------------------------------------------
function buildScoreDisplay(array $linescores): array {
    // linescores: array of innings objects
    $result = [
        'currentScore'   => '',
        'currentOvers'   => '',
        'currentWickets' => 0,
        'currentRuns'    => 0,
        'target'         => '',
        'allInnings'     => [],
        'summaryScore'   => '',   // e.g. "356 & 307/5d" for a Test
    ];
    $summaryParts = [];
    foreach ($linescores as $ls) {
        $runs    = (int)($ls['runs'] ?? 0);
        $wickets = (int)($ls['wickets'] ?? 0);
        $overs   = (float)($ls['overs'] ?? 0);
        $desc    = (string)($ls['description'] ?? '');
        $scoreStr= isset($ls['score']) ? (string)$ls['score'] : "{$runs}";
        // Normalise score string
        if ($wickets > 0 && !str_contains($scoreStr, '/') && $desc !== 'all out') {
            $scoreStr = "{$runs}/{$wickets}";
        } elseif ($desc === 'all out' && !str_contains($scoreStr, '/')) {
            $scoreStr = "{$runs}";
        }
        $isCurrent = (bool)($ls['isCurrent'] ?? false);
        $target    = (int)($ls['target'] ?? 0);
        $period    = (int)($ls['period'] ?? 0);
        $isBatting = (bool)($ls['isBatting'] ?? false);

        $result['allInnings'][] = [
            'period'    => $period,
            'runs'      => $runs,
            'wickets'   => $wickets,
            'overs'     => $overs,
            'score'     => $scoreStr,
            'desc'      => $desc,
            'target'    => $target,
            'isCurrent' => $isCurrent,
            'isBatting' => $isBatting,
        ];

        // Build summary (all innings with runs > 0)
        if ($runs > 0 || $isCurrent) {
            $suffix = '';
            if ($desc === 'declared') $suffix = 'd';
            if ($runs > 0) $summaryParts[] = $scoreStr . $suffix;
        }

        if ($isCurrent) {
            $result['currentScore']   = $scoreStr;
            $result['currentOvers']   = number_format($overs, 1);
            $result['currentWickets'] = $wickets;
            $result['currentRuns']    = $runs;
            if ($target > 0) {
                $result['target'] = (string)$target;
            }
        }
    }

    // If no isCurrent flagged, use last innings with actual runs
    if ($result['currentScore'] === '' && !empty($result['allInnings'])) {
        foreach (array_reverse($result['allInnings']) as $last) {
            if ($last['runs'] > 0) {
                $result['currentScore']   = $last['score'];
                $result['currentOvers']   = number_format($last['overs'], 1);
                $result['currentWickets'] = $last['wickets'];
                $result['currentRuns']    = $last['runs'];
                if ($last['target'] > 0) $result['target'] = (string)$last['target'];
                break;
            }
        }
    }

    // Build the summary: all completed innings joined with " & "
    $result['summaryScore'] = implode(' & ', $summaryParts);
    return $result;
}

// ----------------------------------------------------------------
// Detect gender from league/event name
// ----------------------------------------------------------------
function detectGender(string $leagueName, string $eventName = ''): string {
    $combined = strtolower($leagueName . ' ' . $eventName);
    if (str_contains($combined, 'women') || str_contains($combined, ' w ') || str_contains($combined, '-w ')) {
        return 'WOMENS';
    }
    return 'MENS';
}
