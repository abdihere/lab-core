<?php
defined('ABSPATH') || exit;

add_action('wp_head', function () {
    foreach (glob(dirname(__DIR__) . '/assets/css/*.css') as $file) {
        $url = plugins_url('assets/css/' . basename($file), __DIR__) . '?v=' . filemtime($file);
        printf('<link rel="stylesheet" href="%s">' . "\n", esc_url($url));
    }
}, 102);
