<?php
/* Lab: the Lab setup page. Creates the pages, patterns, menu and settings of a new lab site from assets/setup/site.json.
   It only adds what is missing and never changes what exists, so it is safe to run again. */
defined('ABSPATH') || exit;

function lab_setup_data() {
    return json_decode(file_get_contents(dirname(__DIR__) . '/assets/setup/site.json'), true);
}

function lab_setup_find($item) {
    $query = $item['slug'] !== '' ? ['name' => $item['slug']] : ['title' => $item['title']];
    return get_posts($query + ['post_type' => $item['type'], 'post_status' => ['publish', 'draft', 'private'], 'numberposts' => 1, 'fields' => 'ids'])[0] ?? 0;
}

// What must be there first: message => fine?
function lab_setup_needs() {
    return [
        'The Kadence theme is active' => get_template() === 'kadence',
        'Kadence Blocks is active' => post_type_exists('kadence_header'),
        'Advanced Custom Fields is active' => function_exists('acf_add_local_field_group'),
    ];
}

function lab_setup_photo() {
    $found = get_posts(['post_type' => 'attachment', 'name' => 'lab-sample-photo', 'post_status' => 'inherit', 'numberposts' => 1, 'fields' => 'ids']);
    if ($found) return $found[0];
    $file = wp_upload_bits('lab-sample-photo.png', null, file_get_contents(dirname(__DIR__) . '/assets/setup/sample-photo.png'));
    if ($file['error']) return new WP_Error('lab_setup', $file['error']);
    $id = wp_insert_attachment(['post_title' => 'Sample photo', 'post_name' => 'lab-sample-photo', 'post_mime_type' => 'image/png'], $file['file'], 0, true);
    if (is_wp_error($id)) return $id;
    require_once ABSPATH . 'wp-admin/includes/image.php';
    wp_update_attachment_metadata($id, wp_generate_attachment_metadata($id, $file['file']));
    return $id;
}

// Half-made items would count as existing on the next try
function lab_setup_undo($new, $error) {
    foreach ($new as $id) wp_delete_post($id, true);
    return $error;
}

function lab_setup_run() {
    if (in_array(false, lab_setup_needs(), true)) return new WP_Error('lab_setup', 'Something in the list below is not active yet.');
    $data = lab_setup_data();
    $new = $ids = [];

    // First empty posts, because they point at each other by ID
    foreach ($data['posts'] as $key => $item) {
        $ids[$key] = lab_setup_find($item);
        if ($ids[$key]) continue;
        $id = wp_insert_post(['post_type' => $item['type'], 'post_title' => $item['title'], 'post_name' => $item['slug'], 'post_status' => 'draft'], true);
        if (is_wp_error($id)) return lab_setup_undo($new, $id);
        $ids[$key] = $new[$key] = $id;
    }
    $replace = [];
    foreach ($ids as $key => $id) $replace["{{{$key}}}"] = $id;
    if (isset($new['home'])) {
        $photo = lab_setup_photo();
        if (is_wp_error($photo)) return lab_setup_undo($new, $photo);
        $replace += ['{{photo_url}}' => wp_get_attachment_url($photo), '{{photo}}' => $photo];
    }
    foreach ($new as $key => $id) {
        $item = $data['posts'][$key];
        $saved = wp_update_post(wp_slash(['ID' => $id, 'post_content' => strtr($item['content'], $replace), 'post_status' => 'publish']), true);
        if (is_wp_error($saved)) return lab_setup_undo($new, $saved);
        foreach ($item['meta'] as $name => $value) update_post_meta($id, $name, wp_slash($value));
    }

    // Colors, fonts and layout: only what this site has not set itself
    foreach (array_diff_key($data['settings'], get_theme_mods() ?: []) as $name => $value) set_theme_mod($name, $value);
    if (!get_option('kadence_global_palette')) update_option('kadence_global_palette', wp_json_encode($data['palette']));

    if (isset($new['home']) && get_option('show_on_front') === 'posts') {
        update_option('show_on_front', 'page');
        update_option('page_on_front', $new['home']);
        update_option('users_can_register', 1);
    }
    if (!get_option('permalink_structure')) {
        global $wp_rewrite;
        $wp_rewrite->set_permalink_structure('/%postname%/');
    }
    flush_rewrite_rules();
    return count($new);
}

add_action('admin_menu', function () {
    add_menu_page('Lab setup', 'Lab setup', 'manage_options', 'lab-setup', 'lab_setup_page', 'dashicons-admin-tools');
});

add_action('admin_post_lab_setup', function () {
    if (!current_user_can('manage_options')) wp_die('Not allowed.', 403);
    check_admin_referer('lab_setup');
    $done = lab_setup_run();
    set_transient('lab_setup_result', is_wp_error($done) ? 'Setup stopped: ' . $done->get_error_message()
        : ($done ? "Setup finished: $done items created." : 'Nothing was missing, so nothing changed.'), 60);
    wp_safe_redirect(admin_url('admin.php?page=lab-setup'));
    exit;
});

function lab_setup_page() {
    $line = fn($ok, $text) => '<li>' . ($ok ? '✅ ' : '⬜ ') . $text . '</li>';
    $needs = lab_setup_needs();
    $ready = !in_array(false, $needs, true);
    $missing = 0;
    $items = '';
    $names = ['wp_block' => 'pattern', 'page' => 'page', 'kadence_navigation' => 'menu', 'kadence_form' => 'form', 'kadence_header' => 'header block'];
    foreach (lab_setup_data()['posts'] as $item) {
        $id = lab_setup_find($item);
        if (!$id) $missing++;
        $items .= $line($id, esc_html("$item[title] (" . $names[$item['type']] . ')') . ($id ? ' <a href="' . esc_url(get_edit_post_link($id)) . '">Edit</a>' : ''));
    }
    $customize = fn($section) => esc_url(admin_url('customize.php?autofocus[section]=' . $section));

    echo '<div class="wrap"><h1>Lab setup</h1>';
    if ($result = get_transient('lab_setup_result')) {
        delete_transient('lab_setup_result');
        echo '<div class="notice notice-info"><p>' . esc_html($result) . '</p></div>';
    }
    echo '<p>Creates the pages, patterns, menu, colors and fonts of the lab website. It only adds what is missing and never changes what you already have.</p>'
        . '<h2>1. Needed first</h2><ul>';
    foreach ($needs as $text => $ok) echo $line($ok, esc_html($text));
    echo '</ul><h2>2. Pages and patterns</h2><ul>' . $items . '</ul>';
    if ($missing) {
        echo '<form method="post" action="' . esc_url(admin_url('admin-post.php')) . '"><input type="hidden" name="action" value="lab_setup">';
        wp_nonce_field('lab_setup');
        submit_button("Create the $missing missing items", 'primary', 'submit', true, $ready ? [] : ['disabled' => 'disabled']);
        echo '</form>';
    }
    echo '<h2>3. Make it yours</h2><ul>'
        . $line(has_custom_logo() && get_site_icon_url(), '<a href="' . $customize('title_tagline') . '">Lab name, logo and site icon</a>')
        . $line(shortcode_exists('magic_login_form'), 'Install Magic Login, which emails the sign-in links')
        . $line(class_exists('WPMailSMTP\Core') || function_exists('wp_mail_smtp'), 'Install WP Mail SMTP and connect a mailbox, so those emails arrive')
        . $line(get_option('users_can_register'), 'Settings > General > Anyone can register, so visitors can sign up for workshops')
        . '</ul><p>Then replace the sample text and photos on the home page, and change sizes in <a href="' . $customize('lab_design') . '">Customize > Lab design</a>.</p></div>';
}
