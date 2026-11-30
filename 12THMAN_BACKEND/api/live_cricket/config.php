<?php
// ==========================================================
// 12THMAN BACKEND - LIVE CRICKET PROXY CONFIGURATION
// Reads API credentials from environment variables or .env
// Never hardcode API keys in source code.
// ==========================================================

require_once __DIR__ . '/../../config/database.php';

function loadEnvFile(string $envPath): void {
    if (!file_exists($envPath) || !is_readable($envPath)) {
        return;
    }
    $lines = file($envPath, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);
    if ($lines === false) {
        return;
    }
    foreach ($lines as $line) {
        $trimmed = trim($line);
        if ($trimmed === '' || strpos($trimmed, '#') === 0) {
            continue;
        }
        $eqPos = strpos($trimmed, '=');
        if ($eqPos === false) {
            continue;
        }
        $key = trim(substr($trimmed, 0, $eqPos));
        $val = trim(substr($trimmed, $eqPos + 1));
        $val = trim($val, "\"'");
        if ($key !== '' && getenv($key) === false) {
            putenv("$key=$val");
            $_ENV[$key] = $val;
        }
    }
}

loadEnvFile(__DIR__ . '/../../.env');

function getCricketApiConfig(): array {
    $provider = strtolower(trim((string)(getenv('CRICKET_API_PROVIDER') ?: ($_ENV['CRICKET_API_PROVIDER'] ?? 'cricapi'))));
    $apiKey = trim((string)(getenv('CRICKET_API_KEY') ?: ($_ENV['CRICKET_API_KEY'] ?? getenv('CRICAPI_KEY') ?: ($_ENV['CRICAPI_KEY'] ?? ''))));
    return [
        'provider' => $provider !== '' ? $provider : 'cricapi',
        'api_key' => $apiKey,
    ];
}

function getCacheDir(): string {
    $dir = __DIR__ . '/cache';
    if (!is_dir($dir)) {
        @mkdir($dir, 0755, true);
    }
    return $dir;
}

function readCache(string $key, int $ttlSeconds): ?array {
    $file = getCacheDir() . '/' . preg_replace('/[^a-zA-Z0-9_-]/', '_', $key) . '.json';
    if (!file_exists($file)) {
        return null;
    }
    $age = time() - filemtime($file);
    if ($age > $ttlSeconds) {
        return null;
    }
    $raw = @file_get_contents($file);
    if ($raw === false) {
        return null;
    }
    $decoded = json_decode($raw, true);
    return is_array($decoded) ? $decoded : null;
}

function writeCache(string $key, array $data): void {
    $file = getCacheDir() . '/' . preg_replace('/[^a-zA-Z0-9_-]/', '_', $key) . '.json';
    @file_put_contents($file, json_encode($data));
}

function httpGetJson(string $url, array $headers = [], int $timeoutSeconds = 12): array {
    if (function_exists('curl_init')) {
        $ch = curl_init($url);
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT => $timeoutSeconds,
            CURLOPT_CONNECTTIMEOUT => 6,
            CURLOPT_FOLLOWLOCATION => true,
            CURLOPT_HTTPHEADER => $headers,
            CURLOPT_SSL_VERIFYPEER => true,
        ]);
        $body = curl_exec($ch);
        $httpCode = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $err = curl_error($ch);
        curl_close($ch);
        if ($body === false) {
            return ['ok' => false, 'http_code' => 0, 'error' => $err ?: 'cURL request failed', 'data' => null];
        }
        $json = json_decode($body, true);
        return ['ok' => ($httpCode >= 200 && $httpCode < 300), 'http_code' => $httpCode, 'error' => null, 'data' => $json];
    }

    $ctx = stream_context_create([
        'http' => [
            'method' => 'GET',
            'timeout' => $timeoutSeconds,
            'header' => implode("\r\n", $headers),
            'ignore_errors' => true,
        ]
    ]);
    $body = @file_get_contents($url, false, $ctx);
    if ($body === false) {
        return ['ok' => false, 'http_code' => 0, 'error' => 'HTTP request failed', 'data' => null];
    }
    $json = json_decode($body, true);
    return ['ok' => is_array($json), 'http_code' => 200, 'error' => null, 'data' => $json];
}

function countryFlagForTeam(string $teamName): string {
    $name = strtolower(trim($teamName));
    $map = [
        'india' => '🇮🇳', 'ind' => '🇮🇳',
        'australia' => '🇦🇺', 'aus' => '🇦🇺',
        'england' => '🏴󠁧󠁢󠁥󠁮󠁧󠁿', 'eng' => '🏴󠁧󠁢󠁥󠁮󠁧󠁿',
        'pakistan' => '🇵🇰', 'pak' => '🇵🇰',
        'new zealand' => '🇳🇿', 'nz' => '🇳🇿',
        'south africa' => '🇿🇦', 'sa' => '🇿🇦', 'rsa' => '🇿🇦',
        'sri lanka' => '🇱🇰', 'sl' => '🇱🇰',
        'west indies' => '🌴', 'wi' => '🌴',
        'bangladesh' => '🇧🇩', 'ban' => '🇧🇩',
        'afghanistan' => '🇦🇫', 'afg' => '🇦🇫',
        'ireland' => '🇮🇪', 'ire' => '🇮🇪',
        'zimbabwe' => '🇿🇼', 'zim' => '🇿🇼',
        'scotland' => '🏴󠁧󠁢󠁳󠁣󠁴󠁿', 'sco' => '🏴󠁧󠁢󠁳󠁣󠁴󠁿',
        'netherlands' => '🇳🇱', 'ned' => '🇳🇱',
        'nepal' => '🇳🇵', 'nep' => '🇳🇵',
        'usa' => '🇺🇸', 'united states' => '🇺🇸',
        'uae' => '🇦🇪', 'united arab emirates' => '🇦🇪',
        'oman' => '🇴🇲', 'oma' => '🇴🇲',
        'namibia' => '🇳🇦', 'nam' => '🇳🇦',
        'canada' => '🇨🇦', 'can' => '🇨🇦',
        'papua new guinea' => '🇵🇬', 'png' => '🇵🇬',
        'hong kong' => '🇭🇰', 'hk' => '🇭🇰',
        'kenya' => '🇰🇪', 'ken' => '🇰🇪',
        'uganda' => '🇺🇬', 'uga' => '🇺🇬',
        'thailand' => '🇹🇭', 'tha' => '🇹🇭',
    ];
    foreach ($map as $key => $flag) {
        if ($name === $key || strpos($name, $key) !== false) {
            return $flag;
        }
    }
    return '🏏';
}

function isInternationalMatch(array $match): bool {
    $teams = $match['teams'] ?? [];
    $name = strtolower((string)($match['name'] ?? ''));
    $matchType = strtolower((string)($match['matchType'] ?? ''));
    $internationalTeams = [
        'india', 'australia', 'england', 'pakistan', 'new zealand', 'south africa',
        'sri lanka', 'west indies', 'bangladesh', 'afghanistan', 'ireland', 'zimbabwe',
        'scotland', 'netherlands', 'nepal', 'usa', 'united states', 'uae', 'oman',
        'namibia', 'canada', 'papua new guinea', 'hong kong', 'kenya', 'uganda',
        'thailand', 'malaysia', 'kuwait', 'bahrain', 'qatar', 'singapore', 'jersey',
        'italy', 'germany', 'nigeria', 'tanzania', 'rwanda', 'japan', 'indonesia'
    ];
    if (strpos($name, 't20i') !== false || strpos($name, 'odi') !== false || strpos($name, 'test') !== false || strpos($name, 'international') !== false) {
        return true;
    }
    $matchedCountries = 0;
    foreach ($teams as $t) {
        $tl = strtolower(trim((string)$t));
        foreach ($internationalTeams as $country) {
            if ($tl === $country || strpos($tl, $country . ' women') !== false || strpos($tl, $country . ' w') !== false) {
                $matchedCountries++;
                break;
            }
        }
    }
    if ($matchedCountries >= 2) {
        return true;
    }
    return in_array($matchType, ['test', 'odi', 't20i'], true) && $matchedCountries >= 1;
}

function detectMatchGender(array $match): string {
    $name = strtolower((string)($match['name'] ?? ''));
    $teamsStr = strtolower(implode(' ', $match['teams'] ?? []));
    if (strpos($name, 'women') !== false || strpos($teamsStr, 'women') !== false || preg_match('/\bw\b/', $teamsStr)) {
        return 'WOMENS';
    }
    return 'MENS';
}

function normalizeMatchFormat(string $rawType, string $name = ''): string {
    $t = strtolower(trim($rawType));
    $n = strtolower($name);
    if ($t === 'test') return 'TEST';
    if ($t === 'odi') return 'ODI';
    if ($t === 't20i' || ($t === 't20' && (strpos($n, 't20i') !== false || strpos($n, 'international') !== false || strpos($n, 'tour') !== false || strpos($n, 'world cup') !== false))) {
        return 'T20I';
    }
    if ($t === 't20') return 'T20I';
    return strtoupper($rawType ?: 'T20I');
}
