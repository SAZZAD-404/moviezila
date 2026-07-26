<?php
// ==========================================
//  AUTO CACHE CLEANER (THE SILENT ASSASSIN)
//  Deletes files older than 1 Hour
// ==========================================

define('CACHE_PATH', __DIR__ . '/cache/');
require_once __DIR__ . '/lib/cache.php';

$lifetime = 3600; // 3600 Seconds = 1 Hour (Adjust as needed)

if (!is_dir(CACHE_PATH)) {
    die("Cache directory not found. Nothing to clean.");
}

$stats = purgeExpiredCache($lifetime);

// Security: Only show output if run manually, keep silent for Cron
echo "<h1>🧹 System Cleanup Report</h1>";
echo "<p><strong>Total Files Scanned:</strong> {$stats['scanned']}</p>";
echo "<p><strong>Files Deleted (Expired):</strong> {$stats['deleted']}</p>";
echo "<p><strong>Status:</strong> Cache Optimized.</p>";
?>
