<?php
require __DIR__ . '/../vendor/autoload.php';

// Load the engine functions without serving a request or touching the real
// cache directory.
define('MOVIEZILA_SKIP_DISPATCH', true);
define('TMDB_API_KEY', 'test_api_key');
define('CACHE_PATH', sys_get_temp_dir() . '/moviezila_test_cache_' . getmypid() . '/');

require __DIR__ . '/../DualEngineAPI.php';
require __DIR__ . '/../cleaner.php';
