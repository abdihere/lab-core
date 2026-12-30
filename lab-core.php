<?php
/**
 * Plugin Name: Lab Core
 * Description: Website for a research lab: member pages, workshops, accounts and design. After activating, open Appearance > Lab setup.
 * Requires at least: 6.5
 * Requires PHP: 8.1
 * Requires Plugins: advanced-custom-fields, kadence-blocks
 */
defined('ABSPATH') || exit;

foreach (glob(__DIR__ . '/inc/*.php') as $file) {
    // PHP rechecks cached files one by one, so right after a deploy it could run new and old files together
    if (function_exists('opcache_invalidate')) @opcache_invalidate($file);
    require_once $file;
}

add_filter('acf/settings/save_json', fn() => __DIR__ . '/acf-json');
add_filter('acf/settings/load_json', fn($paths) => array_merge($paths, [__DIR__ . '/acf-json']));
