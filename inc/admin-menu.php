<?php
defined('ABSPATH') || exit;

// Group the lab menus under Dashboard
add_action('admin_menu', function () {
    global $menu;
    $menu[] = ['', 'read', 'separator-lab', '', 'wp-menu-separator'];
});
add_filter('custom_menu_order', '__return_true');
add_filter('menu_order', function ($order) {
    $lab = array_map(fn($slug) => "edit.php?post_type=$slug",
        ['members', 'workshop', 'publication', 'gallery', 'facility', 'certificate']);
    $lab[] = 'lab-setup';
    $rest = array_values(array_diff($order, $lab, ['separator-lab']));
    array_splice($rest, (int) array_search('index.php', $rest) + 1, 0, array_merge(['separator-lab'], $lab));
    return $rest;
});
