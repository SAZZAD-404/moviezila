<?php
// =========================================================
//  MONEY PRINTING ENGINE V3.1 (DOMAIN UPDATE)
//  - Added: filmy4webmoviesdownload.blogspot.com
//  - Auto IMDB ID Extraction (Fixes 404)
//  - SuperEmbed Server-Side Resolver
//  - GoDrive/2Embed Exact Pattern Logic
//  - Hybrid Cache (Long for Data, Short for Links)
// =========================================================

header('Content-Type: application/json');
header('X-Robots-Tag: noindex, nofollow');
header('X-Content-Type-Options: nosniff');

// 1. SECURITY: DOMAIN LOCKING
// Origins are compared exactly as browsers send them: scheme + host (+ port), no trailing slash.
$ALLOWED_ORIGINS = [
    'https://moviezilladownloadhd.blogspot.com'
];

$origin = $_SERVER['HTTP_ORIGIN'] ?? '';

if ($origin !== '') {
    $matchIndex = array_search(rtrim($origin, '/'), $ALLOWED_ORIGINS, true);
    if ($matchIndex === false) {
        http_response_code(403);
        echo json_encode(['status' => 'error', 'message' => 'Origin not allowed']);
        exit;
    }
    header('Access-Control-Allow-Origin: ' . $ALLOWED_ORIGINS[$matchIndex]);
    header('Vary: Origin');
    header('Access-Control-Allow-Methods: GET, OPTIONS');
    header('Access-Control-Allow-Headers: Content-Type');
}

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'OPTIONS') {
    http_response_code(204);
    exit;
}

// 2. CONFIGURATION
// The TMDB key is read from the environment (Hostinger: set TMDB_API_KEY in the
// panel or in a .env loaded outside the web root). Never commit the real key.
define('TMDB_API_KEY', getenv('TMDB_API_KEY') ?: '');
define('TMDB_BASE_URL', 'https://api.themoviedb.org/3');
define('CACHE_PATH', __DIR__ . '/cache/');

if (TMDB_API_KEY === '') {
    http_response_code(500);
    echo json_encode(['status' => 'error', 'message' => 'Server misconfigured']);
    exit;
}

// 3. INPUT VALIDATION
function validId($value) {
    return (is_string($value) || is_int($value)) && preg_match('/^[1-9][0-9]{0,9}$/', (string) $value) === 1;
}

function intParam($name, $default, $min, $max) {
    $value = filter_var($_GET[$name] ?? $default, FILTER_VALIDATE_INT);
    if ($value === false || $value < $min || $value > $max) return $default;
    return $value;
}

function badRequest($message) {
    http_response_code(400);
    echo json_encode(['status' => 'error', 'message' => $message]);
    exit;
}

// 4. CACHE SYSTEM (Auto-Garbage Collection)
function getCached($key, $duration = 3600) {
    $file = CACHE_PATH . md5($key) . '.json';
    if (file_exists($file)) {
        if ((time() - filemtime($file)) < $duration) {
            return json_decode(file_get_contents($file), true);
        } else { @unlink($file); }
    }
    return null;
}

function saveCached($key, $data) {
    if (!is_dir(CACHE_PATH)) mkdir(CACHE_PATH, 0755, true);
    // Keep the cache directory unreadable over HTTP even if it sits in the web root.
    if (!file_exists(CACHE_PATH . '.htaccess')) {
        file_put_contents(CACHE_PATH . '.htaccess', "Require all denied\n<IfModule !mod_authz_core.c>\nDeny from all\n</IfModule>\n");
    }
    // Garbage collection: 5% chance
    if (rand(1, 100) <= 5) {
        $files = glob(CACHE_PATH . '*.json');
        $now = time();
        foreach ($files as $f) {
            if (is_file($f) && ($now - filemtime($f) >= 86400)) @unlink($f);
        }
    }
    file_put_contents(CACHE_PATH . md5($key) . '.json', json_encode($data));
}

// 5. ROUTER
$action = $_GET['action'] ?? '';
$id = $_GET['id'] ?? '';
$type = (($_GET['type'] ?? 'movie') === 'tv') ? 'tv' : 'movie';
$page = intParam('page', 1, 1, 500);
$season = intParam('s', 1, 0, 1000);
$episode = intParam('e', 1, 1, 10000);
$query = is_string($_GET['query'] ?? '') ? substr($_GET['query'], 0, 200) : '';

switch ($action) {
    case 'discover':
        serveDiscover($page, $type);
        break;
    case 'search':
        if (trim($query) === '') badRequest('Missing query');
        serveSearch($query);
        break;
    case 'details':
        if (!validId($id)) badRequest('Invalid id');
        serveDetails($id, $type);
        break;
    case 'stream_sources':
        if (!validId($id)) badRequest('Invalid id');
        serveStreamSources($id, $type, $season, $episode);
        break;
    case 'season_details':
        if (!validId($id)) badRequest('Invalid id');
        serveSeasonDetails($id, $season);
        break;
    default:
        http_response_code(400);
        echo json_encode(['status' => 'error']);
}

// =================== LOGIC FUNCTIONS ===================

function serveDiscover($page, $type) {
    // Only a fixed set of TMDB filters is accepted, so an attacker cannot inject
    // arbitrary query parameters or flood the cache with unbounded keys.
    $allowedSorts = [
        'popularity.desc', 'popularity.asc', 'vote_average.desc', 'vote_average.asc',
        'primary_release_date.desc', 'primary_release_date.asc',
        'first_air_date.desc', 'first_air_date.asc', 'revenue.desc'
    ];
    $sort = in_array($_GET['sort'] ?? '', $allowedSorts, true) ? $_GET['sort'] : 'popularity.desc';

    $genre = '';
    if (preg_match('/^[0-9]{1,6}(,[0-9]{1,6})*$/', (string) ($_GET['genre'] ?? '')) === 1) {
        $genre = $_GET['genre'];
    }

    $year = intParam('year', 0, 1870, (int) date('Y') + 5);

    $cacheKey = "disc_{$type}_{$page}_{$sort}_{$genre}_{$year}";
    $cached = getCached($cacheKey, 3600);
    if ($cached) { echo json_encode($cached); return; }

    $endpoint = ($type === 'tv') ? '/discover/tv' : '/discover/movie';
    $params = [
        'api_key' => TMDB_API_KEY, 'page' => $page, 'language' => 'en-US',
        'sort_by' => $sort,
        'include_adult' => false, 'with_genres' => $genre
    ];
    if ($year > 0) {
        if ($type === 'tv') $params['first_air_date_year'] = $year;
        else $params['primary_release_year'] = $year;
    }

    $data = fetchAPI($endpoint, $params);
    if ($data) saveCached($cacheKey, $data);
    echo json_encode($data);
}

function serveSearch($query) {
    $params = ['api_key' => TMDB_API_KEY, 'query' => $query, 'include_adult' => false];
    $data = fetchAPI('/search/multi', $params);
    if(isset($data['results'])) {
        $data['results'] = array_values(array_filter($data['results'], function($item) {
            return isset($item['media_type']) && ($item['media_type'] == 'movie' || $item['media_type'] == 'tv');
        }));
    }
    echo json_encode($data);
}

function serveDetails($id, $type) {
    $cacheKey = "det_{$type}_{$id}";
    $cached = getCached($cacheKey, 86400); // 24 Hr Cache for details
    if ($cached) { echo json_encode($cached); return; }

    $endpoint = ($type === 'tv') ? "/tv/{$id}" : "/movie/{$id}";
    $params = ['api_key' => TMDB_API_KEY, 'append_to_response' => 'videos,credits,similar,recommendations'];
    
    $data = fetchAPI($endpoint, $params);
    if ($data) saveCached($cacheKey, $data);
    echo json_encode($data);
}

function serveSeasonDetails($id, $season) {
    $cacheKey = "sea_{$id}_{$season}";
    $cached = getCached($cacheKey, 86400);
    if ($cached) { echo json_encode($cached); return; }
    
    $data = fetchAPI("/tv/{$id}/season/{$season}", ['api_key' => TMDB_API_KEY]);
    if ($data) saveCached($cacheKey, $data);
    echo json_encode($data);
}

// *** THE MONEY MAKER: V3.0 STREAMING LOGIC ***
function serveStreamSources($id, $type, $season, $episode) {
    // 1. Fetch External IDs (We need IMDB ID for 2Embed/GoDrive)
    $externalIds = fetchAPI("/{$type}/{$id}/external_ids", ['api_key' => TMDB_API_KEY]);
    $imdbId = $externalIds['imdb_id'] ?? null;
    // TMDB is a third party: never interpolate its value into a URL unchecked.
    if (!is_string($imdbId) || preg_match('/^tt[0-9]{6,12}$/', $imdbId) !== 1) $imdbId = null;

    $servers = [];

    // --- SERVER 1: VidSrc (Reliable, uses TMDB) ---
    // Pattern: vidsrc.xyz/embed/movie/{tmdb}
    $url1 = "https://vidsrc.xyz/embed/" . ($type === 'tv' ? "tv/{$id}/{$season}/{$episode}" : "movie/{$id}");
    $servers[] = ['label' => 'Server 1 (Fast HD)', 'icon' => '🚀', 'data' => base64_encode($url1)];

    // --- SERVER 2: SuperEmbed (The Redirector) ---
    // Logic: Server-side CURL to resolve the final link
    $finalSuperEmbed = resolveSuperEmbed($imdbId, $id, $season, $episode, $type);
    if ($finalSuperEmbed) {
        $servers[] = ['label' => 'Server 2 (Multi-Lang)', 'icon' => '🌍', 'data' => base64_encode($finalSuperEmbed)];
    } else {
        // Fallback to VidSrc.to if SuperEmbed fails
        $fallback = "https://vidsrc.to/embed/" . ($type === 'tv' ? "tv/{$id}/{$season}/{$episode}" : "movie/{$id}");
        $servers[] = ['label' => 'Server 2 (Backup)', 'icon' => '⚡', 'data' => base64_encode($fallback)];
    }

    // --- SERVER 3: 2Embed (Strict IMDB Pattern) ---
    // Pattern: 2embed.cc/embed/{imdb}
    if ($imdbId) {
        $url3 = "https://www.2embed.cc/embed/{$imdbId}";
        if ($type === 'tv') $url3 .= "&s={$season}&e={$episode}";
        $servers[] = ['label' => 'Server 3 (Stable)', 'icon' => '🛡️', 'data' => base64_encode($url3)];
    }

    // --- SERVER 4: GoDrive (User Specific Pattern) ---
    // Movie: player.php?imdb={imdb}
    // TV: player.php?type=series&tmdb={tmdb}&season={s}&episode={e}
    $url4 = "";
    if ($type === 'movie' && $imdbId) {
        $url4 = "https://godriveplayer.com/player.php?imdb={$imdbId}";
    } elseif ($type === 'tv') {
        $url4 = "https://godriveplayer.com/player.php?type=series&tmdb={$id}&season={$season}&episode={$episode}";
    }
    
    if ($url4) {
        $servers[] = ['label' => 'Server 4 (Premium)', 'icon' => '💎', 'data' => base64_encode($url4)];
    }

    echo json_encode([
        'status' => 'success',
        'type' => $type,
        'imdb_id' => $imdbId,
        'servers' => $servers
    ]);
}

// --- HELPER: Resolve SuperEmbed via CURL ---
function resolveSuperEmbed($imdb, $tmdb, $s, $e, $type) {
    if (!$imdb && !$tmdb) return null;
    
    // Construct the request URL based on user's PHP snippet logic
    $qs = [
        'video_id' => $imdb,
        'tmdb' => $tmdb,
        'player_sources_toggle_type' => 2
    ];
    if ($type === 'tv') {
        $qs['s'] = $s;
        $qs['e'] = $e;
    }
    
    $target = "https://getsuperembed.link/?" . http_build_query($qs);
    
    $ch = curl_init();
    curl_setopt($ch, CURLOPT_URL, $target);
    curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
    curl_setopt($ch, CURLOPT_FOLLOWLOCATION, true); // Follow Redirects
    curl_setopt($ch, CURLOPT_MAXREDIRS, 5);
    curl_setopt($ch, CURLOPT_PROTOCOLS, CURLPROTO_HTTPS);
    curl_setopt($ch, CURLOPT_REDIR_PROTOCOLS, CURLPROTO_HTTPS);
    curl_setopt($ch, CURLOPT_TIMEOUT, 3); // Max 3 seconds wait
    curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, true);
    curl_setopt($ch, CURLOPT_SSL_VERIFYHOST, 2);
    
    // Fake User Agent to look like a browser
    curl_setopt($ch, CURLOPT_USERAGENT, 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/91.0.4472.124 Safari/537.36');
    
    curl_exec($ch);
    $finalUrl = curl_getinfo($ch, CURLINFO_EFFECTIVE_URL);
    curl_close($ch);

    // If we got a valid https URL back that isn't the source
    if ($finalUrl && filter_var($finalUrl, FILTER_VALIDATE_URL)
        && strtolower(parse_url($finalUrl, PHP_URL_SCHEME) ?? '') === 'https'
        && $finalUrl != $target) {
        return $finalUrl;
    }
    return null;
}

function fetchAPI($endpoint, $params) {
    $url = TMDB_BASE_URL . $endpoint . '?' . http_build_query($params);
    $ch = curl_init();
    curl_setopt($ch, CURLOPT_URL, $url);
    curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
    curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, true);
    curl_setopt($ch, CURLOPT_SSL_VERIFYHOST, 2);
    curl_setopt($ch, CURLOPT_TIMEOUT, 5);
    $res = curl_exec($ch);
    curl_close($ch);
    return ($res) ? json_decode($res, true) : null;
}
?>
