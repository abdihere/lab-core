<?php
defined('ABSPATH') || exit;

// Admin-only fields on each member's edit screen
add_action('acf/init', function () {
    $fields = [];
    foreach (['honorific' => ['Honorific', 'text'], 'start_date' => ['Start', 'text'],
        'end_date' => ['End', 'text'], 'lab_work' => ['Role in the lab', 'text'],
        'no_page' => ['Hide profile page', 'true_false']] as $key => [$label, $type]) {
        $fields[] = ['key' => "field_lab_$key", 'name' => "member_$key",
            'label' => $label, 'type' => $type];
    }
    acf_add_local_field_group([
        'key' => 'group_lab_admin', 'title' => 'Lab info', 'fields' => $fields,
        'position' => 'acf_after_title',
        'location' => [[
            ['param' => 'post_type', 'operator' => '==', 'value' => 'members'],
            ['param' => 'current_user_role', 'operator' => '==', 'value' => 'administrator'],
        ]],
    ]);
});

// Extra columns in All Members
add_filter('manage_members_posts_columns', fn($cols) => $cols + [
    'photo' => 'Photo', 'position' => 'Position', 'email' => 'Email', 'page' => 'Page',
]);
add_action('manage_members_posts_custom_column', function ($col, $id) {
    if ($col === 'photo') echo get_the_post_thumbnail($id, [50, 50]);
    if ($col === 'position') echo esc_html(get_post_meta($id, 'member_position', true));
    if ($col === 'email') echo esc_html(get_post_meta($id, 'member_email', true));
    if ($col === 'page') echo get_post_meta($id, 'member_no_page', true) === '1' ? 'Hidden' : 'Public';
}, 10, 2);

// Filter the list by role
add_action('restrict_manage_posts', function ($type) {
    if ($type !== 'members') return;
    wp_dropdown_categories(['taxonomy' => 'member_role', 'name' => 'member_role',
        'value_field' => 'slug', 'show_option_all' => 'All roles', 'hide_empty' => false,
        'selected' => sanitize_key($_GET['member_role'] ?? '')]);
});
