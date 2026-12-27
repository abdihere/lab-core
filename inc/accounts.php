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

// Moves public emails into private accounts; a different, deliberate public email is kept
function lab_hide_emails() {
    $done = 0;
    foreach (get_posts(['post_type' => 'members', 'numberposts' => -1, 'post_status' => 'any']) as $m) {
        $email = sanitize_email(get_post_meta($m->ID, 'member_email', true));
        if (!$email) continue;
        $user = get_userdata($m->post_author);
        $linked = $user && in_array('lab_member', $user->roles, true);
        if ($linked ? strcasecmp($user->user_email, $email) === 0 : lab_link_login($m->ID, $email)) {
            delete_post_meta($m->ID, 'member_email');
            $done++;
        }
    }
    do_action('litespeed_purge_all');
    return $done;
}
