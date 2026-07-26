<?php
// =========================================================
//  SHARED JSON FILE CACHE
//  Used by DualEngineAPI.php (read/write) and cleaner.php (purge).
// =========================================================

if (!defined('CACHE_PATH')) define('CACHE_PATH', __DIR__ . '/../cache/');
define('CACHE_GC_LIFETIME', 86400);   // Age at which cached files expire
define('CACHE_GC_CHANCE', 5);         // Percent chance of a GC pass per write

function cacheFilePath($key) {
    return CACHE_PATH . md5($key) . '.json';
}

function getCached($key, $duration = 3600) {
    $file = cacheFilePath($key);
    if (file_exists($file)) {
        if ((time() - filemtime($file)) < $duration) {
            return json_decode(file_get_contents($file), true);
        }
        @unlink($file);
    }
    return null;
}

function saveCached($key, $data) {
    if (!is_dir(CACHE_PATH)) mkdir(CACHE_PATH, 0755, true);
    if (rand(1, 100) <= CACHE_GC_CHANCE) purgeExpiredCache(CACHE_GC_LIFETIME);
    file_put_contents(cacheFilePath($key), json_encode($data));
}

/**
 * Delete cache files older than $lifetime seconds.
 * Returns ['scanned' => int, 'deleted' => int].
 */
function purgeExpiredCache($lifetime = CACHE_GC_LIFETIME) {
    $stats = ['scanned' => 0, 'deleted' => 0];
    if (!is_dir(CACHE_PATH)) return $stats;

    $now = time();
    foreach (glob(CACHE_PATH . '*') as $file) {
        if (!is_file($file)) continue;
        $stats['scanned']++;
        if (($now - filemtime($file)) >= $lifetime) {
            if (@unlink($file)) $stats['deleted']++;
        }
    }
    return $stats;
}
