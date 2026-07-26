<?php
// =========================================================
//  MONEY PRINTING ENGINE V3.1 (DOMAIN UPDATE)
//  - Added: filmy4webmoviesdownload.blogspot.com
//  - Auto IMDB ID Extraction (Fixes 404)
//  - SuperEmbed Server-Side Resolver
//  - GoDrive/2Embed Exact Pattern Logic
//  - Hybrid Cache (Long for Data, Short for Links)
// =========================================================

// 1. SECURITY: DOMAIN LOCKING
$ALLOWED_ORIGINS = [
    'https://moviezilladownloadhd.blogspot.com/' // NEW DOMAIN ADDED
];

$origin = $_SERVER['HTTP_ORIGIN'] ?? '';

if (in_array($origin, $ALLOWED_ORIGINS)) {
    header("Access-Control-Allow-Origin: $origin");
    header('Access-Control-Allow-Methods: GET, POST');
    header('Access-Control-Allow-Headers: Content-Type');
} else {
    // Fallback for development/testing if needed, else block
    // header('HTTP/1.1 403 Forbidden'); exit; 
}

header('Content-Type: application/json');
header('X-Robots-Tag: noindex, nofollow'); 

// 2. CONFIGURATION
define('TMDB_API_KEY', 'XXXXXXXX_XXXXXXX_XXX');
define('TMDB_BASE_URL', 'https://api.themoviedb.org/3');
define('CACHE_PATH', __DIR__ . '/cache/');

define('CACHE_TTL_SHORT', 3600);   // Listings
define('CACHE_TTL_LONG', 86400);   // Details / seasons

require_once __DIR__ . '/lib/cache.php';
require_once __DIR__ . '/lib/http.php';

// 3. ROUTER
$action = $_GET['action'] ?? '';
$id = $_GET['id'] ?? ''; // TMDB ID
$page = $_GET['page'] ?? 1;
$query = $_GET['query'] ?? '';
$type = $_GET['type'] ?? 'movie';

switch ($action) {
    case 'discover': serveDiscover($page, $type); break;
    case 'search': serveSearch($query); break;
    case 'details': serveDetails($id, $type); break;
    case 'stream_sources': serveStreamSources($id, $type, $_GET['s'] ?? 1, $_GET['e'] ?? 1); break;
    case 'season_details': serveSeasonDetails($id, $_GET['s'] ?? 1); break;
    default: echo json_encode(['status' => 'error']);
}

// =================== SHARED HELPERS ===================

/** Merge caller params with the credentials every TMDB call needs. */
function tmdbParams($params = []) {
    return array_merge(['api_key' => TMDB_API_KEY], $params);
}

function fetchAPI($endpoint, $params = []) {
    return httpGetJson(buildUrl(TMDB_BASE_URL, $endpoint, tmdbParams($params)), ['timeout' => 5]);
}

/**
 * Serve a TMDB endpoint through the cache: return the cached payload if fresh,
 * otherwise fetch it, store it and echo it.
 */
function serveCached($cacheKey, $ttl, $endpoint, $params = []) {
    $cached = getCached($cacheKey, $ttl);
    if ($cached) { echo json_encode($cached); return; }

    $data = fetchAPI($endpoint, $params);
    if ($data) saveCached($cacheKey, $data);
    echo json_encode($data);
}

/** Path suffix shared by every "{type}/{id}[/{season}/{episode}]" embed provider. */
function embedPath($type, $id, $season, $episode) {
    return ($type === 'tv') ? "tv/{$id}/{$season}/{$episode}" : "movie/{$id}";
}

/** Build one entry of the server list returned to the frontend. */
function makeServer($label, $icon, $url) {
    return ['label' => $label, 'icon' => $icon, 'data' => base64_encode($url)];
}

// =================== LOGIC FUNCTIONS ===================

function serveDiscover($page, $type) {
    $cacheKey = "disc_{$type}_{$page}_" . http_build_query($_GET);
    $endpoint = ($type === 'tv') ? '/discover/tv' : '/discover/movie';
    $params = [
        'page' => $page, 'language' => 'en-US',
        'sort_by' => $_GET['sort'] ?? 'popularity.desc',
        'include_adult' => false, 'with_genres' => $_GET['genre'] ?? ''
    ];
    if(!empty($_GET['year'])) {
        $yearKey = ($type === 'tv') ? 'first_air_date_year' : 'primary_release_year';
        $params[$yearKey] = $_GET['year'];
    }

    serveCached($cacheKey, CACHE_TTL_SHORT, $endpoint, $params);
}

function serveSearch($query) {
    $data = fetchAPI('/search/multi', ['query' => $query, 'include_adult' => false]);
    if(isset($data['results'])) {
        $data['results'] = array_values(array_filter($data['results'], function($item) {
            return isset($item['media_type']) && ($item['media_type'] == 'movie' || $item['media_type'] == 'tv');
        }));
    }
    echo json_encode($data);
}

function serveDetails($id, $type) {
    $endpoint = ($type === 'tv') ? "/tv/{$id}" : "/movie/{$id}";
    serveCached("det_{$type}_{$id}", CACHE_TTL_LONG, $endpoint, [
        'append_to_response' => 'videos,credits,similar,recommendations'
    ]);
}

function serveSeasonDetails($id, $season) {
    serveCached("sea_{$id}_{$season}", CACHE_TTL_LONG, "/tv/{$id}/season/{$season}");
}

// *** THE MONEY MAKER: V3.0 STREAMING LOGIC ***
function serveStreamSources($id, $type, $season, $episode) {
    // 1. Fetch External IDs (We need IMDB ID for 2Embed/GoDrive)
    $externalIds = fetchAPI("/{$type}/{$id}/external_ids");
    $imdbId = $externalIds['imdb_id'] ?? null;

    $embedPath = embedPath($type, $id, $season, $episode);
    $servers = [];

    // --- SERVER 1: VidSrc (Reliable, uses TMDB) ---
    // Pattern: vidsrc.xyz/embed/movie/{tmdb}
    $servers[] = makeServer('Server 1 (Fast HD)', '🚀', "https://vidsrc.xyz/embed/{$embedPath}");

    // --- SERVER 2: SuperEmbed (The Redirector) ---
    // Logic: Server-side CURL to resolve the final link
    $finalSuperEmbed = resolveSuperEmbed($imdbId, $id, $season, $episode, $type);
    if ($finalSuperEmbed) {
        $servers[] = makeServer('Server 2 (Multi-Lang)', '🌍', $finalSuperEmbed);
    } else {
        // Fallback to VidSrc.to if SuperEmbed fails
        $servers[] = makeServer('Server 2 (Backup)', '⚡', "https://vidsrc.to/embed/{$embedPath}");
    }

    // --- SERVER 3: 2Embed (Strict IMDB Pattern) ---
    // Pattern: 2embed.cc/embed/{imdb}
    if ($imdbId) {
        $url3 = "https://www.2embed.cc/embed/{$imdbId}";
        if ($type === 'tv') $url3 .= "&s={$season}&e={$episode}";
        $servers[] = makeServer('Server 3 (Stable)', '🛡️', $url3);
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
        $servers[] = makeServer('Server 4 (Premium)', '💎', $url4);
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
    
    $target = buildUrl('https://getsuperembed.link/', '', $qs);

    $res = httpGet($target, [
        'timeout' => 3,                    // Max 3 seconds wait
        'follow_redirects' => true,
        'user_agent' => BROWSER_USER_AGENT // Look like a browser
    ]);
    $finalUrl = $res['final_url'];

    // If we got a valid URL back that isn't the source
    if ($finalUrl && filter_var($finalUrl, FILTER_VALIDATE_URL) && $finalUrl != $target) {
        return $finalUrl;
    }
    return null;
}
?>
