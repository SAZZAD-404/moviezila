<?php
// =========================================================
//  SHARED HTTP UTILITY
//  Single place where all outgoing cURL requests are built.
// =========================================================

define('BROWSER_USER_AGENT', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/91.0.4472.124 Safari/537.36');

/**
 * Perform a GET request and return ['body' => string|false, 'final_url' => string].
 */
function httpGet($url, $options = []) {
    $timeout = $options['timeout'] ?? 5;
    $followRedirects = $options['follow_redirects'] ?? false;
    $userAgent = $options['user_agent'] ?? null;

    $ch = curl_init();
    curl_setopt($ch, CURLOPT_URL, $url);
    curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
    curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, false);
    curl_setopt($ch, CURLOPT_TIMEOUT, $timeout);
    curl_setopt($ch, CURLOPT_FOLLOWLOCATION, $followRedirects);
    if ($userAgent) curl_setopt($ch, CURLOPT_USERAGENT, $userAgent);

    $body = curl_exec($ch);
    $finalUrl = curl_getinfo($ch, CURLINFO_EFFECTIVE_URL);
    curl_close($ch);

    return ['body' => $body, 'final_url' => $finalUrl];
}

/**
 * GET a URL and decode the JSON body, or null on failure.
 */
function httpGetJson($url, $options = []) {
    $res = httpGet($url, $options);
    return $res['body'] ? json_decode($res['body'], true) : null;
}

/**
 * Build a full URL from a base, path and query parameters.
 */
function buildUrl($base, $path = '', $params = []) {
    $url = $base . $path;
    if (!empty($params)) $url .= '?' . http_build_query($params);
    return $url;
}
