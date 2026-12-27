<?php
defined('ABSPATH') || exit;

// Printed late, like Additional CSS, so the same rules still win
add_action('wp_head', function () {
    $file = dirname(__DIR__) . '/assets/lab.css';
    if (!file_exists($file)) return;
    printf('<link rel="stylesheet" href="%s">' . "\n",
        esc_url(plugins_url('assets/lab.css', __DIR__) . '?v=' . filemtime($file)));
}, 102);
