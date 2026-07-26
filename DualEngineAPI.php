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

// PHP notices/warnings must never leak into the JSON body.
ini_set('display_errors', '0');

// Raised when an upstream provider (TMDB, SuperEmbed) cannot be reached or
// answers with something unusable.
class UpstreamException extends RuntimeException {}

// Raised when the caller sends a request we cannot act on.
class BadRequestException extends RuntimeException {}

function respond($payload, $httpStatus = 200) {
    http_response_code($httpStatus);
    $json = json_encode($payload);
    if ($json === false) {
        http_response_code(500);
        error_log('DualEngineAPI: failed to encode response: ' . json_last_error_msg());
        echo '{"status":"error","message":"Failed to encode response."}';
        return;
    }
    echo $json;
}

function respondError($message, $httpStatus = 500) {
    respond(['status' => 'error', 'message' => $message], $httpStatus);
}

set_exception_handler(function ($e) {
    error_log('DualEngineAPI: uncaught ' . get_class($e) . ': ' . $e->getMessage());
    respondError('Internal server error.', 500);
});

set_error_handler(function ($severity, $message, $file, $line) {
    // Let PHP warnings/notices surface as exceptions so they cannot be ignored.
    if (!(error_reporting() & $severity)) return false;
    throw new ErrorException($message, 0, $severity, $file, $line);
});

// 3. CACHE SYSTEM (Auto-Garbage Collection)
function getCached($key, $duration = 3600) {
    $file = CACHE_PATH . md5($key) . '.json';
    if (!file_exists($file)) return null;

    if ((time() - filemtime($file)) >= $duration) {
        if (!@unlink($file)) error_log("DualEngineAPI: could not remove expired cache file {$file}");
        return null;
    }

    $raw = @file_get_contents($file);
    if ($raw === false) {
        error_log("DualEngineAPI: could not read cache file {$file}");
        return null;
    }

    $data = json_decode($raw, true);
    if (json_last_error() !== JSON_ERROR_NONE) {
        error_log("DualEngineAPI: corrupt cache file {$file}: " . json_last_error_msg());
        @unlink($file);
        return null;
    }
    return $data;
}

function saveCached($key, $data) {
    if (!is_dir(CACHE_PATH) && !@mkdir(CACHE_PATH, 0755, true) && !is_dir(CACHE_PATH)) {
        error_log('DualEngineAPI: could not create cache directory ' . CACHE_PATH);
        return false;
    }

    // Garbage collection: 5% chance
    if (rand(1, 100) <= 5) {
        $files = glob(CACHE_PATH . '*');
        if ($files === false) {
            error_log('DualEngineAPI: cache garbage collection could not list ' . CACHE_PATH);
            $files = [];
        }
        $now = time();
        foreach ($files as $f) {
            if (is_file($f) && ($now - filemtime($f) >= 86400) && !@unlink($f)) {
                error_log("DualEngineAPI: garbage collection could not remove {$f}");
            }
        }
    }

    $json = json_encode($data);
    if ($json === false) {
        error_log('DualEngineAPI: could not encode cache entry: ' . json_last_error_msg());
        return false;
    }

    // Write to a temp file first so a partial write can never be served as cache.
    $file = CACHE_PATH . md5($key) . '.json';
    $tmp = $file . '.' . getmypid() . '.tmp';
    if (@file_put_contents($tmp, $json) !== strlen($json) || !@rename($tmp, $file)) {
        error_log("DualEngineAPI: could not write cache file {$file}");
        @unlink($tmp);
        return false;
    }
    return true;
}

// 4. ROUTER
$action = $_GET['action'] ?? '';
$id = $_GET['id'] ?? ''; // TMDB ID
$page = $_GET['page'] ?? 1;
$query = $_GET['query'] ?? '';
$type = $_GET['type'] ?? 'movie';

try {
    switch ($action) {
        case 'discover': serveDiscover($page, $type); break;
        case 'search': serveSearch($query); break;
        case 'details': serveDetails(requireId($id), $type); break;
        case 'stream_sources': serveStreamSources(requireId($id), $type, $_GET['s'] ?? 1, $_GET['e'] ?? 1); break;
        case 'season_details': serveSeasonDetails(requireId($id), $_GET['s'] ?? 1); break;
        case '': throw new BadRequestException('Missing "action" parameter.');
        default: throw new BadRequestException("Unknown action \"{$action}\".");
    }
} catch (BadRequestException $e) {
    respondError($e->getMessage(), 400);
} catch (UpstreamException $e) {
    error_log('DualEngineAPI: upstream failure: ' . $e->getMessage());
    respondError('Upstream provider unavailable. Please try again.', 502);
}

// =================== LOGIC FUNCTIONS ===================

function requireId($id) {
    if ($id === '' || !ctype_digit((string) $id)) {
        throw new BadRequestException('Parameter "id" must be a numeric TMDB id.');
    }
    return $id;
}

function serveDiscover($page, $type) {
    $cacheKey = "disc_{$type}_{$page}_" . http_build_query($_GET);
    $cached = getCached($cacheKey, 3600);
    if ($cached) { respond($cached); return; }

    $endpoint = ($type === 'tv') ? '/discover/tv' : '/discover/movie';
    $params = [
        'api_key' => TMDB_API_KEY, 'page' => $page, 'language' => 'en-US',
        'sort_by' => $_GET['sort'] ?? 'popularity.desc',
        'include_adult' => false, 'with_genres' => $_GET['genre'] ?? ''
    ];
    if(!empty($_GET['year'])) {
        if($type === 'tv') $params['first_air_date_year'] = $_GET['year'];
        else $params['primary_release_year'] = $_GET['year'];
    }
    
    $data = fetchAPI($endpoint, $params);
    saveCached($cacheKey, $data);
    respond($data);
}

function serveSearch($query) {
    if (trim($query) === '') throw new BadRequestException('Parameter "query" is required for search.');

    $params = ['api_key' => TMDB_API_KEY, 'query' => $query, 'include_adult' => false];
    $data = fetchAPI('/search/multi', $params);
    if(isset($data['results'])) {
        $data['results'] = array_values(array_filter($data['results'], function($item) {
            return isset($item['media_type']) && ($item['media_type'] == 'movie' || $item['media_type'] == 'tv');
        }));
    }
    respond($data);
}

function serveDetails($id, $type) {
    $cacheKey = "det_{$type}_{$id}";
    $cached = getCached($cacheKey, 86400); // 24 Hr Cache for details
    if ($cached) { respond($cached); return; }

    $endpoint = ($type === 'tv') ? "/tv/{$id}" : "/movie/{$id}";
    $params = ['api_key' => TMDB_API_KEY, 'append_to_response' => 'videos,credits,similar,recommendations'];
    
    $data = fetchAPI($endpoint, $params);
    saveCached($cacheKey, $data);
    respond($data);
}

function serveSeasonDetails($id, $season) {
    $cacheKey = "sea_{$id}_{$season}";
    $cached = getCached($cacheKey, 86400);
    if ($cached) { respond($cached); return; }
    
    $data = fetchAPI("/tv/{$id}/season/{$season}", ['api_key' => TMDB_API_KEY]);
    saveCached($cacheKey, $data);
    respond($data);
}

// *** THE MONEY MAKER: V3.0 STREAMING LOGIC ***
function serveStreamSources($id, $type, $season, $episode) {
    // 1. Fetch External IDs (We need IMDB ID for 2Embed/GoDrive)
    // A failure here only costs us the IMDB-only servers, so degrade instead of aborting.
    $imdbId = null;
    $warnings = [];
    try {
        $externalIds = fetchAPI("/{$type}/{$id}/external_ids", ['api_key' => TMDB_API_KEY]);
        $imdbId = $externalIds['imdb_id'] ?? null;
        if (!$imdbId) $warnings[] = 'No IMDB id available for this title; IMDB-based servers were skipped.';
    } catch (UpstreamException $e) {
        error_log('DualEngineAPI: external_ids lookup failed: ' . $e->getMessage());
        $warnings[] = 'Could not resolve IMDB id; IMDB-based servers were skipped.';
    }

    $servers = [];

    // --- SERVER 1: VidSrc (Reliable, uses TMDB) ---
    // Pattern: vidsrc.xyz/embed/movie/{tmdb}
    $url1 = "https://vidsrc.xyz/embed/" . ($type === 'tv' ? "tv/{$id}/{$season}/{$episode}" : "movie/{$id}");
    $servers[] = ['label' => 'Server 1 (Fast HD)', 'icon' => '🚀', 'data' => base64_encode($url1)];

    // --- SERVER 2: SuperEmbed (The Redirector) ---
    // Logic: Server-side CURL to resolve the final link
    $finalSuperEmbed = null;
    try {
        $finalSuperEmbed = resolveSuperEmbed($imdbId, $id, $season, $episode, $type);
    } catch (UpstreamException $e) {
        error_log('DualEngineAPI: SuperEmbed resolve failed: ' . $e->getMessage());
    }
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

    respond([
        'status' => 'success',
        'type' => $type,
        'imdb_id' => $imdbId,
        'servers' => $servers,
        'warnings' => $warnings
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
    curl_setopt($ch, CURLOPT_TIMEOUT, 3); // Max 3 seconds wait
    curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, false);
    
    // Fake User Agent to look like a browser
    curl_setopt($ch, CURLOPT_USERAGENT, 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/91.0.4472.124 Safari/537.36');
    
    $response = curl_exec($ch);
    $error = curl_error($ch);
    $finalUrl = curl_getinfo($ch, CURLINFO_EFFECTIVE_URL);
    curl_close($ch);

    if ($response === false) {
        throw new UpstreamException("SuperEmbed request to {$target} failed: {$error}");
    }

    // If we got a valid URL back that isn't the source
    if ($finalUrl && filter_var($finalUrl, FILTER_VALIDATE_URL) && $finalUrl != $target) {
        return $finalUrl;
    }
    return null;
}

function fetchAPI($endpoint, $params) {
    $url = TMDB_BASE_URL . $endpoint . '?' . http_build_query($params);
    $ch = curl_init();
    curl_setopt($ch, CURLOPT_URL, $url);
    curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
    curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, false);
    curl_setopt($ch, CURLOPT_TIMEOUT, 5);
    $res = curl_exec($ch);
    $error = curl_error($ch);
    $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);

    if ($res === false) {
        throw new UpstreamException("TMDB request to {$endpoint} failed: {$error}");
    }
    if ($httpCode < 200 || $httpCode >= 300) {
        throw new UpstreamException("TMDB request to {$endpoint} returned HTTP {$httpCode}: {$res}");
    }

    $data = json_decode($res, true);
    if (json_last_error() !== JSON_ERROR_NONE) {
        throw new UpstreamException("TMDB request to {$endpoint} returned invalid JSON: " . json_last_error_msg());
    }
    if (isset($data['success']) && $data['success'] === false) {
        $message = $data['status_message'] ?? 'unknown error';
        throw new UpstreamException("TMDB request to {$endpoint} rejected: {$message}");
    }
    return $data;
}
?>
