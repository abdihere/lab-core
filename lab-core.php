<?php
/**
 * Plugin Name: Lab Core
 */
defined('ABSPATH') || exit;

foreach (glob(__DIR__ . '/inc/*.php') as $file) {
    // PHP rechecks cached files one by one, so right after a deploy it could run new and old files together
    if (function_exists('opcache_invalidate')) @opcache_invalidate($file);
    require_once $file;
}

add_filter('acf/settings/save_json', fn() => __DIR__ . '/acf-json');
add_filter('acf/settings/load_json', fn($paths) => array_merge($paths, [__DIR__ . '/acf-json']));
