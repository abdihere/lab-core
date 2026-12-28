<?php
/* Lab: sign-in, sign-up and the account page. No passwords, no wp-admin for members. */
defined('ABSPATH') || exit;

const LAB_PAGES = ['sign-in' => 'Sign in', 'sign-up' => 'Create account', 'my-account' => 'My account'];

add_action('init', function () {
    if (get_option('lab_pages_version') === '1') return;
    foreach (LAB_PAGES as $slug => $title) {
        if (get_page_by_path($slug)) continue;
        wp_insert_post(['post_type' => 'page', 'post_status' => 'publish', 'post_name' => $slug,
            'post_title' => $title, 'post_content' => '[lab_' . str_replace('-', '_', $slug) . ']']);
    }
    update_option('lab_pages_version', '1');
});

function lab_url($slug) {
    return home_url("/$slug/");
}

// Staff are admins and editors. Everyone else stays on the front of the site.
function lab_is_staff() {
    return current_user_can('edit_posts') || current_user_can('manage_options');
}

add_filter('show_admin_bar', fn($show) => lab_is_staff() ? $show : false);

add_action('admin_init', function () {
    global $pagenow;
    // admin-post and admin-ajax serve front-end forms, so they stay open
    if (lab_is_staff() || in_array($pagenow, ['admin-post.php', 'admin-ajax.php', 'async-upload.php'], true)) return;
    wp_safe_redirect(lab_url('my-account'));
    exit;
});

// Passwords work only for admins, as a way in if email breaks
add_filter('wp_authenticate_user', function ($user) {
    if (is_wp_error($user) || user_can($user, 'manage_options')) return $user;
    return new WP_Error('lab_no_password', 'Please use the email sign-in link at ' . esc_url(lab_url('sign-in')));
});
add_filter('allow_password_reset', fn($allow, $id) => $allow && user_can($id, 'manage_options'), 10, 2);

add_filter('register_url', fn() => lab_url('sign-up'));
add_action('login_form_register', function () {
    wp_safe_redirect(lab_url('sign-up'));
    exit;
});

add_action('template_redirect', function () {
    if (!is_page(array_keys(LAB_PAGES))) return;
    do_action('litespeed_control_set_nocache', 'account pages');
    nocache_headers();
    // The header's person icon points here
    if (is_page('my-account') && !is_user_logged_in()) {
        wp_safe_redirect(lab_url('sign-in'));
        exit;
    }
}, 5);

/* ---------- Sign in ---------- */
add_shortcode('lab_sign_in', function () {
    if (is_user_logged_in()) {
        return '<p><a href="' . esc_url(lab_url('my-account')) . '">Go to your account</a></p>';
    }
    $to = wp_validate_redirect(esc_url_raw(wp_unslash($_GET['redirect_to'] ?? '')), lab_url('my-account'));
    $note = isset($_GET['registered']) ? '<p><strong>Enter your email below to get your sign-in link.</strong></p>' : '';
    return '<div class="lab-account">' . $note
        . do_shortcode('[magic_login_form redirect_to="' . esc_url($to) . '"]')
        . '<p><a href="' . esc_url(lab_url('sign-up')) . '">Create an account</a></p></div>';
});
// Front-end "log in" links go to our page; wp-admin links keep WordPress's own
add_filter('login_url', function ($url, $redirect) {
    if (!$redirect || strpos($redirect, admin_url()) === 0) return $url;
    return add_query_arg('redirect_to', rawurlencode($redirect), lab_url('sign-in'));
}, 10, 2);

/* ---------- Sign up ---------- */
add_shortcode('lab_sign_up', function () {
    if (is_user_logged_in()) return '<p>You already have an account.</p>';
    if (!get_option('users_can_register')) return '<p>Registration is closed.</p>';
    $error = isset($_GET['failed']) ? '<p role="alert">Please check your name and email and try again.</p>' : '';
    return '<div class="lab-account">' . $error
        . '<form method="post" action="' . esc_url(admin_url('admin-post.php')) . '">'
        . '<input type="hidden" name="action" value="lab_sign_up">'
        . wp_nonce_field('lab_sign_up', '_wpnonce', true, false)
        . '<p><label>Full name<br><input type="text" name="full_name" required maxlength="100"></label></p>'
        . '<p><label>Email<br><input type="email" name="email" required></label></p>'
        . '<p style="display:none" aria-hidden="true"><input type="text" name="website" tabindex="-1" autocomplete="off"></p>'
        . '<p><button type="submit">Create account</button></p></form></div>';
});

add_action('admin_post_nopriv_lab_sign_up', function () {
    check_admin_referer('lab_sign_up');
    $name = sanitize_text_field(wp_unslash($_POST['full_name'] ?? ''));
    $email = sanitize_email(wp_unslash($_POST['email'] ?? ''));
    $key = 'lab_signup_' . md5($_SERVER['REMOTE_ADDR'] ?? '');
    $tries = (int) get_transient($key);
    // shortcut: 10 sign-ups per hour per IP, add a captcha if spam gets through
    if (!get_option('users_can_register') || !empty($_POST['website']) || !$name || !$email || $tries >= 10) {
        wp_safe_redirect(add_query_arg('failed', 1, lab_url('sign-up')));
        exit;
    }
    set_transient($key, $tries + 1, HOUR_IN_SECONDS);
    // Same answer for new and existing emails, so nobody can probe who has an account
    if (!email_exists($email)) {
        wp_insert_user(['user_login' => 'u-' . strtolower(wp_generate_password(10, false)),
            'user_email' => $email, 'user_pass' => wp_generate_password(32),
            'display_name' => $name, 'role' => 'subscriber']);
    }
    wp_safe_redirect(add_query_arg('registered', 1, lab_url('sign-in')));
    exit;
});

/* ---------- My account ---------- */
function lab_my_profile() {
    if (!is_user_logged_in() || current_user_can('manage_options')) return 0;
    $ids = get_posts(['post_type' => 'members', 'author' => get_current_user_id(),
        'post_status' => ['publish', 'draft', 'private'], 'numberposts' => 1, 'fields' => 'ids']);
    return $ids ? $ids[0] : 0;
}

add_action('acf/init', function () {
    // Used only by the account form; the location matches no edit screen
    acf_add_local_field_group(['key' => 'group_lab_photo', 'title' => 'Photo',
        'fields' => [['key' => 'field_lab_photo', 'name' => 'lab_photo', 'label' => 'Profile photo',
            'type' => 'image', 'return_format' => 'id', 'mime_types' => 'jpg,jpeg,png,webp']],
        'location' => [[['param' => 'post_type', 'operator' => '==', 'value' => 'lab_none']]]]);
});
add_filter('acf/load_value/key=field_lab_photo', fn($v, $id) => get_post_thumbnail_id($id) ?: '', 10, 2);

add_action('template_redirect', function () {
    if (!is_page('my-account') || !lab_my_profile() || !function_exists('acf_form_head')) return;
    // Members may only write their own CV fields, never admin fields such as "hide page"
    if (isset($_POST['acf']) && is_array($_POST['acf'])) {
        $allowed = array_merge(array_column(acf_get_fields('group_bsn_member'), 'key'), ['field_lab_photo']);
        $_POST['acf'] = array_intersect_key($_POST['acf'], array_flip($allowed));
    }
    acf_form_head();
});

add_action('acf/save_post', function ($id) {
    if (is_admin() || get_post_type($id) !== 'members') return;
    if (metadata_exists('post', $id, 'lab_photo')) {
        $photo = (int) get_post_meta($id, 'lab_photo', true);
        $photo ? set_post_thumbnail($id, $photo) : delete_post_thumbnail($id);
        delete_post_meta($id, 'lab_photo');
        delete_post_meta($id, '_lab_photo');
    }
    wp_update_post(['ID' => $id]); // refreshes "Last updated"
    do_action('litespeed_purge_all');
}, 20);

add_shortcode('lab_my_account', function () {
    if (!is_user_logged_in()) {
        return '<p><a href="' . esc_url(lab_url('sign-in')) . '">Sign in</a> to see your account.</p>';
    }
    global $wpdb;
    $user = wp_get_current_user();
    ob_start();
    echo '<div class="lab-account"><p>Signed in as ' . esc_html($user->user_email)
        . ' | <a href="' . esc_url(wp_logout_url(home_url('/'))) . '">Sign out</a></p>';

    $rows = $wpdb->get_results($wpdb->prepare('SELECT workshop_id, status FROM ' . lab_ws_table()
        . " WHERE user_id = %d AND status <> 'cancelled' ORDER BY created DESC", $user->ID));
    if ($rows) {
        echo '<h2>My workshops</h2><ul>';
        foreach ($rows as $row) {
            echo '<li><a href="' . esc_url(get_permalink($row->workshop_id)) . '">'
                . esc_html(get_the_title($row->workshop_id)) . '</a>: ' . esc_html($row->status) . '</li>';
        }
        echo '</ul>';
    }

    if (lab_is_staff()) echo '<p><a href="' . esc_url(admin_url()) . '">Open the dashboard</a></p>';

    $profile = lab_my_profile();
    if ($profile && function_exists('acf_form')) {
        echo '<h2>My profile</h2><p><a href="' . esc_url(get_permalink($profile)) . '">View my public page</a></p>';
        // Old text boxes for entry sections show only while they still hold text
        $fields = ['field_lab_photo'];
        foreach (acf_get_fields('group_bsn_member') as $f) {
            $section = substr($f['name'], strlen('member_'));
            if ($f['type'] === 'tab' || (isset(LAB_ENTRY_SECTIONS[$section]) && !get_post_meta($profile, $f['name'], true))) continue;
            $fields[] = $f['key'];
        }
        acf_form(['post_id' => $profile, 'fields' => $fields, 'html_after_fields' => lab_entries_form($profile) . lab_import_field(),
            'uploader' => 'basic', 'submit_value' => 'Save profile', 'updated_message' => 'Profile saved.']);
    } elseif (current_user_can('manage_options')) {
        echo '<p>Admins edit profiles under Members in the dashboard.</p>';
    }
    echo '</div>';
    return ob_get_clean();
});
