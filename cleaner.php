<?php
// ==========================================
//  AUTO CACHE CLEANER (THE SILENT ASSASSIN)
//  Deletes files older than 1 Hour
// ==========================================

// Access control: runs from the Cron job (CLI) only, unless CLEANER_TOKEN is set
// in the environment and supplied as ?token=... for a manual HTTP run.
$isCli = (PHP_SAPI === 'cli');
if (!$isCli) {
    $expected = getenv('CLEANER_TOKEN') ?: '';
    $provided = $_GET['token'] ?? '';
    if ($expected === '' || !is_string($provided) || !hash_equals($expected, $provided)) {
        http_response_code(404);
        exit;
    }
}

// Configuration
$cacheDir = __DIR__ . '/cache/';
$lifetime = 3600; // 3600 Seconds = 1 Hour (Adjust as needed)

// Check if directory exists
if (!is_dir($cacheDir)) {
    die("Cache directory not found. Nothing to clean.");
}

$files = glob($cacheDir . '*.json');
$deleted = 0;
$count = 0;

foreach ($files as $file) {
    if (is_file($file)) {
        $count++;
        // Check age: If file is older than $lifetime
        if (time() - filemtime($file) >= $lifetime) {
            unlink($file); // Delete it
            $deleted++;
        }
    }
}

$report = "Total Files Scanned: $count\nFiles Deleted (Expired): $deleted\nStatus: Cache Optimized.\n";
if ($isCli) {
    echo $report;
} else {
    header('Content-Type: text/plain; charset=utf-8');
    header('X-Robots-Tag: noindex, nofollow');
    echo $report;
}
?>
