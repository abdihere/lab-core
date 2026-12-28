<?php
defined('ABSPATH') || exit;

function lab_caps($plural) {
    $actions = ['create', 'edit', 'edit_others', 'edit_published', 'edit_private',
        'publish', 'read_private', 'delete', 'delete_others',
        'delete_published', 'delete_private'];
    return array_fill_keys(array_map(fn($a) => "{$a}_{$plural}", $actions), true);
}

add_action('init', function () {
    $version = '3'; // raise this whenever roles change
    if (get_option('lab_roles_version') === $version) return;

    $admin = get_role('administrator');
    foreach (lab_post_types() as [$plural]) {
        foreach (lab_caps($plural) as $cap => $on) $admin->add_cap($cap);
    }

    $news = array_fill_keys(['edit_posts', 'edit_others_posts', 'edit_published_posts',
        'publish_posts', 'delete_posts', 'delete_others_posts',
        'delete_published_posts', 'manage_categories'], true);

    remove_role('lab_editor');
    add_role('lab_editor', 'Lab Editor', ['read' => true, 'upload_files' => true]
        + $news + lab_caps('workshops') + lab_caps('publications') + lab_caps('galleries'));

    remove_role('lab_member');
    // Members save through our own form (lab_can_edit). Edit rights here would open the REST API,
    // where they could rename or unpublish their profile.
    add_role('lab_member', 'Lab Member', ['read' => true]);

    update_option('lab_roles_version', $version);
}, 20);
