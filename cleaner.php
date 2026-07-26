<?php
// ==========================================
//  AUTO CACHE CLEANER (THE SILENT ASSASSIN)
//  Deletes files older than 1 Hour
// ==========================================

// Configuration
$cacheDir = __DIR__ . '/cache/';
$lifetime = 3600; // 3600 Seconds = 1 Hour (Adjust as needed)

// STDERR only exists on CLI (cron); fall back to the server error log.
function reportFailure($message) {
    if (defined('STDERR')) fwrite(STDERR, $message . "\n");
    else error_log('cleaner.php: ' . $message);
}

// Check if directory exists
if (!is_dir($cacheDir)) {
    // Non-zero exit so a cron/monitoring wrapper notices the misconfiguration.
    reportFailure("Cache directory {$cacheDir} not found.");
    echo "Cache directory not found. Nothing to clean.";
    exit(1);
}

$files = glob($cacheDir . '*');
if ($files === false) {
    reportFailure("Could not list cache directory {$cacheDir}.");
    echo "Could not read cache directory.";
    exit(1);
}

$deleted = 0;
$count = 0;
$failed = [];

foreach ($files as $file) {
    if (is_file($file)) {
        $count++;
        // Check age: If file is older than $lifetime
        if (time() - filemtime($file) >= $lifetime) {
            if (@unlink($file)) {
                $deleted++;
            } else {
                // A file we cannot delete keeps filling the disk: report it.
                $failed[] = $file;
                reportFailure("Failed to delete cache file {$file}.");
            }
        }
    }
}

// Security: Only show output if run manually, keep silent for Cron
echo "<h1>🧹 System Cleanup Report</h1>";
echo "<p><strong>Total Files Scanned:</strong> $count</p>";
echo "<p><strong>Files Deleted (Expired):</strong> $deleted</p>";
if ($failed) {
    echo "<p><strong>Files Failed To Delete:</strong> " . count($failed) . "</p>";
    echo "<p><strong>Status:</strong> Cleanup incomplete — check server error log.</p>";
    exit(1);
}
echo "<p><strong>Status:</strong> Cache Optimized.</p>";
?>
