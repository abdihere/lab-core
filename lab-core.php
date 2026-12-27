<?php
/**
 * Plugin Name: Lab Core
 */
defined('ABSPATH') || exit;

foreach (glob(__DIR__ . '/inc/*.php') as $file) {
    require_once $file;
}

add_filter('acf/settings/save_json', fn() => __DIR__ . '/acf-json');
add_filter('acf/settings/load_json', fn($paths) => array_merge($paths, [__DIR__ . '/acf-json']));
