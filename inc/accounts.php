<?php
defined('ABSPATH') || exit;

add_action('acf/init', function () {
    acf_add_local_field(['parent' => 'group_lab_admin', 'key' => 'field_lab_login_email',
        'name' => 'lab_login_email', 'label' => 'Login email (private)', 'type' => 'email']);
}, 20);

add_filter('acf/load_value/name=lab_login_email', function ($value, $id) {
    $user = get_userdata((int) get_post_field('post_author', $id));
    return $user && in_array('lab_member', $user->roles, true) ? $user->user_email : '';
}, 10, 2);

add_action('acf/save_post', function ($id) {
    if (get_post_type($id) !== 'members' || !current_user_can('create_users')) return;
    $email = sanitize_email(get_post_meta($id, 'lab_login_email', true));
    delete_post_meta($id, 'lab_login_email');
    delete_post_meta($id, '_lab_login_email');
    if ($email) lab_link_login($id, $email);
}, 20);

// Link a member profile to the account for this email, creating it if needed (sends no mail)
function lab_link_login($id, $email) {
    $user = get_user_by('email', $email);
    if ($user) {
        $uid = $user->ID;
        if ($user->roles === ['subscriber']) $user->set_role('lab_member');
    } else {
        $uid = wp_insert_user(['user_login' => "member-$id", 'user_email' => $email,
            'user_pass' => wp_generate_password(32), 'display_name' => get_the_title($id),
            'role' => 'lab_member']);
    }
    if (is_wp_error($uid)) return false;
    wp_update_post(['ID' => $id, 'post_author' => $uid]);
    return true;
}

// Sent only from the buttons on Members > Overview. The email holds no login link, only the sign-in page.
function lab_send_invitation($email, $name) {
    $site = wp_specialchars_decode(get_bloginfo('name'), ENT_QUOTES);
    return wp_mail($email, "Your member page at $site", 'Hello ' . wp_specialchars_decode($name, ENT_QUOTES) . ",\n\n"
        . "You have a member page on the $site website, and you can edit it yourself.\n\n"
        . "1. Open " . lab_url('sign-in') . "\n"
        . "2. Enter this email address: $email\n"
        . "3. Open the sign-in link we email you. You don't need a password.\n\n"
        . "You will land on your own page. Use the Edit buttons to change your photo, CV and links, or Import CV to fill it in from your CV.\n\n"
        . "If you weren't expecting this, you can ignore it.\n");
}
