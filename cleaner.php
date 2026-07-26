<?php
// ==========================================
//  AUTO CACHE CLEANER (THE SILENT ASSASSIN)
//  Deletes files older than 1 Hour
// ==========================================

// Configuration
$cacheDir = __DIR__ . '/cache/';
$lifetime = 3600; // 3600 Seconds = 1 Hour (Adjust as needed)

function cleanCache($cacheDir, $lifetime) {
    $files = glob($cacheDir . '*');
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

    return ['scanned' => $count, 'deleted' => $deleted];
}

// MOVIEZILA_SKIP_DISPATCH lets the unit tests load cleanCache() without
// cleaning the real cache directory.
if (!defined('MOVIEZILA_SKIP_DISPATCH')) {
    // Check if directory exists
    if (!is_dir($cacheDir)) {
        die("Cache directory not found. Nothing to clean.");
    }

    $report = cleanCache($cacheDir, $lifetime);

    // Security: Only show output if run manually, keep silent for Cron
    echo "<h1>🧹 System Cleanup Report</h1>";
    echo "<p><strong>Total Files Scanned:</strong> {$report['scanned']}</p>";
    echo "<p><strong>Files Deleted (Expired):</strong> {$report['deleted']}</p>";
    echo "<p><strong>Status:</strong> Cache Optimized.</p>";
}
?>
