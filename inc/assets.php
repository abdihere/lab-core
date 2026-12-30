<?php
defined('ABSPATH') || exit;

// Before WordPress prints Additional CSS (101), so rules typed there win
add_action('wp_head', function () {
    echo '<style id="lab-design">' . lab_design_css() . "</style>\n";
    foreach (glob(dirname(__DIR__) . '/assets/css/*.css') as $file) {
        $url = plugins_url('assets/css/' . basename($file), __DIR__) . '?v=' . filemtime($file);
        printf('<link rel="stylesheet" href="%s">' . "\n", esc_url($url));
    }
}, 100);
