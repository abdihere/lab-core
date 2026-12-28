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

// Keep the intended destination while switching between sign-in and registration.
function lab_destination() {
    $url = $_GET['redirect_to'] ?? '';
    if (!is_string($url) || $url === '') return lab_url('my-account');
    return wp_validate_redirect(wp_unslash($url), lab_url('my-account'));
}

function lab_auth_url($slug) {
    $to = lab_destination();
    return $to === lab_url('my-account') ? lab_url($slug) : add_query_arg('redirect_to', rawurlencode($to), lab_url($slug));
}

/* ---------- Sign in ---------- */
add_shortcode('lab_sign_in', function () {
    if (is_user_logged_in()) {
        return '<p><a href="' . esc_url(lab_destination()) . '">Continue</a></p>';
    }
    if (!shortcode_exists('magic_login_form')) return '<p>Sign-in is temporarily unavailable. Please contact the lab.</p>';
    $email = '';
    if (isset($_GET['registered']) && is_string($_GET['registered'])) {
        $key = 'lab_registered_' . sanitize_key($_GET['registered']);
        $email = get_transient($key);
        delete_transient($key);
    }
    $title = $email ? 'Finish signing in' : 'Sign in';
    $intro = $email ? 'Confirm your email below to request your sign-in link.' : 'Use the email linked to your lab profile or workshop account.';
    $to = str_replace(['[', ']'], ['%5B', '%5D'], esc_url(lab_destination()));
    $form = do_shortcode('[magic_login_form label="Email address" button_text="Email me a sign-in link" info_message="No password needed." redirect_to="' . $to . '"]');
    if ($email && class_exists('WP_HTML_Tag_Processor')) {
        $tags = new WP_HTML_Tag_Processor($form);
        while ($tags->next_tag('input')) {
            if (in_array($tags->get_attribute('type'), ['text', 'email'], true)) {
                $tags->set_attribute('value', $email);
                $form = $tags->get_updated_html();
                break;
            }
        }
    }
    $signup = get_option('users_can_register') && !$email
        ? '<p>New to workshops? <a href="' . esc_url(lab_auth_url('sign-up')) . '">Create an account</a></p>' : '';
    return '<div class="lab-card"><h1>' . $title . '</h1><p>' . $intro . '</p>' . $form . $signup . '</div>';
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
    return '<div class="lab-card"><h1>Create account</h1><p>Create a workshop account. Lab members can sign in with the email on file.</p>' . $error
        . '<form method="post" action="' . esc_url(add_query_arg('redirect_to', rawurlencode(lab_destination()), admin_url('admin-post.php'))) . '">'
        . '<input type="hidden" name="action" value="lab_sign_up">'
        . wp_nonce_field('lab_sign_up', '_wpnonce', true, false)
        . '<p><label>Full name<br><input type="text" name="full_name" autocomplete="name" required maxlength="100"></label></p>'
        . '<p><label>Email<br><input type="email" name="email" autocomplete="email" required></label></p>'
        . '<p style="display:none" aria-hidden="true"><input type="text" name="website" tabindex="-1" autocomplete="off"></p>'
        . '<p><button type="submit">Create account</button></p></form>'
        . '<p><a href="' . esc_url(lab_auth_url('sign-in')) . '">Sign in</a></p></div>';
});

add_action('admin_post_nopriv_lab_sign_up', function () {
    check_admin_referer('lab_sign_up');
    $name = sanitize_text_field(wp_unslash($_POST['full_name'] ?? ''));
    $email = is_string($_POST['email'] ?? null) ? trim(wp_unslash($_POST['email'])) : '';
    $key = 'lab_signup_' . md5($_SERVER['REMOTE_ADDR'] ?? '');
    $tries = (int) get_transient($key);
    // shortcut: 10 sign-ups per hour per IP, add a captcha if spam gets through
    if (!get_option('users_can_register') || !empty($_POST['website']) || !$name || !is_email($email) || $tries >= 10) {
        wp_safe_redirect(add_query_arg('failed', 1, lab_auth_url('sign-up')));
        exit;
    }
    set_transient($key, $tries + 1, HOUR_IN_SECONDS);
    // Same answer for new and existing emails, so nobody can probe who has an account
    if (!email_exists($email)) {
        $created = wp_insert_user(['user_login' => 'u-' . strtolower(wp_generate_password(10, false)),
            'user_email' => $email, 'user_pass' => wp_generate_password(32),
            'display_name' => $name, 'role' => 'subscriber']);
        if (is_wp_error($created) && !email_exists($email)) {
            wp_safe_redirect(add_query_arg('failed', 1, lab_auth_url('sign-up')));
            exit;
        }
    }
    // Keep the email out of URLs and consume it once on the next page.
    $token = bin2hex(random_bytes(16));
    set_transient('lab_registered_' . $token, $email, 5 * MINUTE_IN_SECONDS);
    wp_safe_redirect(add_query_arg('registered', $token, lab_auth_url('sign-in')));
    exit;
});

/* ---------- My account ---------- */
function lab_my_profile() {
    // Admins author every unlinked profile, so authorship can't tell which one is theirs
    if (!is_user_logged_in() || current_user_can('manage_options')) return 0;
    $ids = get_posts(['post_type' => 'members', 'author' => get_current_user_id(),
        'post_status' => ['publish', 'draft', 'private'], 'numberposts' => 1, 'fields' => 'ids']);
    return $ids ? $ids[0] : 0;
}
