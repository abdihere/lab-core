<?php
defined('ABSPATH') || exit;

// slug => [capability plural, menu name, singular, archive]
function lab_post_types() {
    return [
        'workshop'    => ['workshops', 'Workshops', 'Workshop', 'workshops'],
        'publication' => ['publications', 'Publications', 'Publication', 'publications'],
        'gallery'     => ['galleries', 'Gallery', 'Album', 'photos'],
        'facility'    => ['facilities', 'Facilities', 'Facility', 'facilities'],
        'members'     => ['members', 'Members', 'Member', false],
        'certificate' => ['certificates', 'Certificates', 'Certificate', false],
    ];
}

add_action('init', function () {
    foreach (lab_post_types() as $slug => [$caps, $name, $singular, $archive]) {
        register_post_type($slug, [
            'labels'              => ['name' => $name, 'singular_name' => $singular],
            'public'              => true,
            'show_in_rest'        => $slug !== 'certificate',
            'exclude_from_search' => $slug === 'certificate',
            'menu_icon'           => ['workshop' => 'dashicons-welcome-learn-more', 'publication' => 'dashicons-book-alt', 'gallery' => 'dashicons-format-gallery', 'facility' => 'dashicons-building', 'members' => 'dashicons-groups', 'certificate' => 'dashicons-awards'][$slug],
            'has_archive'         => $archive,
            'rewrite'             => ['slug' => $slug, 'with_front' => false],
            'supports'            => in_array($slug, ['members', 'workshop'], true)
                ? ['title', 'thumbnail', 'author']
                : ['title', 'editor', 'thumbnail', 'excerpt', 'author'],
            // singular and plural must differ, or permissions break
            'capability_type'     => ["{$slug}_item", $caps],
            'map_meta_cap'        => true,
            'capabilities'        => ['create_posts' => "create_$caps"],
        ]);
    }

    foreach (['member_role' => ['Roles', 'Role'], 'member_status' => ['Statuses', 'Status']] as $tax => [$name, $singular]) {
        register_taxonomy($tax, 'members', [
            'labels'            => ['name' => $name, 'singular_name' => $singular],
            'public'            => true,
            'hierarchical'      => true,
            'show_admin_column' => true,
            'show_in_rest'      => true,
            // only admins can manage or assign these
            'capabilities'      => array_fill_keys(
                ['manage_terms', 'edit_terms', 'delete_terms', 'assign_terms'], 'manage_options'
            ),
        ]);
    }
});
