<?php
/* Lab: optional approval of member edits. A waiting edit lives in a hidden copy of the profile until an admin decides. */
defined('ABSPATH') || exit;

add_action('init', function () {
    register_post_type('lab_change', ['public' => false, 'label' => 'Profile changes']);
});

// Everything members can change: meta key => label
function lab_member_keys() {
    $keys = ['_thumbnail_id' => 'Profile photo', 'member_position' => 'Headline', 'member_start_date' => 'Joined the lab',
        'member_end_date' => 'Left the lab', 'member_email' => 'Public email', 'member_cv' => 'CV file',
        'member_supervisor' => 'Supervisor'];
    foreach (LAB_TEXT_FIELDS as $k => [$label]) $keys["member_$k"] = $k === 'thesis' ? 'Thesis title' : $label;
    foreach (LAB_LINK_FIELDS as $k => $label) $keys["member_$k"] = $label;
    foreach (LAB_ENTRY_SECTIONS as $k => $label) {
        $keys["member_entries_$k"] = $label;
        $keys["member_$k"] = "$label (old text)";
    }
    // Older copies that a save removes; they have no label because the keys above cover them
    return $keys + ['lab_work' => '', 'start_date' => '', 'end_date' => ''];
}

function lab_member_values($id) {
    $values = [];
    foreach (lab_member_keys() as $key => $label) $values[$key] = get_post_meta($id, $key);
    return $values;
}

function lab_pending($id) {
    $ids = get_posts(['post_type' => 'lab_change', 'post_parent' => $id, 'post_status' => 'draft',
        'numberposts' => 1, 'fields' => 'ids']);
    return $ids ? $ids[0] : 0;
}

// Where an edit is saved: the profile itself, or a copy that waits for approval.
// An edit already waiting keeps collecting changes, even after approval is switched off.
function lab_edit_target($id) {
    if (current_user_can('manage_options')) return $id;
    $copy = lab_pending($id);
    if ($copy || !get_option('lab_approve_changes')) return $copy ?: $id;
    $post = get_post($id);
    $copy = wp_insert_post(wp_slash(['post_type' => 'lab_change', 'post_parent' => $id, 'post_status' => 'draft',
        'post_title' => $post->post_title, 'post_content' => $post->post_content, 'post_author' => $post->post_author]));
    if (!$copy) return 0;
    foreach (get_post_meta($id) as $key => $values) {
        foreach ($values as $value) add_post_meta($copy, $key, wp_slash(maybe_unserialize($value)));
    }
    // shortcut: group and alumni status are copied once, so a member with a waiting edit sees later admin changes only after a decision
    foreach (['member_role', 'member_status'] as $tax) {
        wp_set_object_terms($copy, wp_get_object_terms($id, $tax, ['fields' => 'ids']), $tax);
    }
    update_post_meta($copy, '_lab_base', wp_slash(lab_member_values($id)));
    return $copy;
}

// Only what the member changed, so accepting never undoes an admin's edit to another field
function lab_changed_keys($copy) {
    $base = (array) get_post_meta($copy, '_lab_base', true);
    return array_keys(array_filter(lab_member_values($copy), fn($value, $key) => $value !== ($base[$key] ?? []), ARRAY_FILTER_USE_BOTH));
}

function lab_accept_change($copy) {
    $id = wp_get_post_parent_id($copy);
    foreach (lab_changed_keys($copy) as $key) {
        delete_post_meta($id, $key);
        foreach (get_post_meta($copy, $key) as $value) add_post_meta($id, $key, wp_slash($value));
    }
    wp_update_post(['ID' => $id]);
    delete_post_meta($id, 'lab_declined');
    wp_delete_post($copy, true);
    do_action('litespeed_purge_all');
}

function lab_change_text($id, $key) {
    if (str_starts_with($key, 'member_entries_')) {
        $rows = array_map(fn($e) => implode("\n", array_filter([$e['title'],
            implode(' · ', array_filter([$e['place'], $e['start'], $e['end'], $e['url']])), $e['details']])),
            lab_entries($id, substr($key, 15)));
        return implode("\n\n", $rows);
    }
    $value = lab_p_meta($id, substr($key, 7));
    return $key === 'member_cv' ? (string) wp_get_attachment_url((int) $value) : lab_plain($value);
}

/* ---------- Members > Changes ---------- */
function lab_pending_all() {
    return array_filter(get_posts(['post_type' => 'lab_change', 'post_status' => 'draft', 'numberposts' => -1, 'order' => 'ASC']),
        fn($copy) => get_post_type($copy->post_parent) === 'members' && get_post_status($copy->post_parent) !== 'trash');
}

// Accepting is tied to the version on screen, in case the member saves again meanwhile
function lab_change_version($copy) {
    return md5(serialize(lab_member_values($copy)));
}

add_action('admin_menu', function () {
    if (!current_user_can('manage_options')) return;
    $count = count(lab_pending_all());
    $page = add_submenu_page('edit.php?post_type=members', 'Member changes',
        'Changes' . ($count ? " <span class=\"awaiting-mod\">$count</span>" : ''), 'manage_options', 'lab-changes', 'lab_changes_page');
    add_action("admin_print_styles-$page", fn() => wp_enqueue_style('revisions'));
}, 11);

function lab_changes_page() {
    $approve = (bool) get_option('lab_approve_changes');
    $notes = ['saved' => 'Setting saved.', 'accepted' => 'Changes accepted. They are on the public page now.',
        'declined' => 'Changes declined. The public page stays as it was.',
        'stale' => 'Nothing was done, because this member saved again after you opened the page. Please review the new version.'];
    $note = $notes[sanitize_key($_GET['done'] ?? '')] ?? '';
    $form = '<form method="post" action="' . esc_url(admin_url('admin-post.php')) . '"><input type="hidden" name="action" value="lab_change">';
    echo '<div class="wrap"><h1>Member changes</h1>' . ($note ? '<div class="notice notice-info"><p>' . esc_html($note) . '</p></div>' : '')
        . $form . wp_nonce_field('lab_change_0', '_wpnonce', true, false) . '<fieldset><legend><strong>When a member edits their page</strong></legend>'
        . '<p><label><input type="radio" name="approve" value=""' . checked($approve, false, false) . '> Publish changes immediately</label></p>'
        . '<p><label><input type="radio" name="approve" value="1"' . checked($approve, true, false) . '> Wait for an admin to accept them</label></p></fieldset>'
        . '<p><button class="button" name="do" value="setting">Save setting</button> Edits already waiting still need a decision. Admin edits always publish immediately.</p></form><hr>';
    $pending = lab_pending_all();
    if (!$pending) echo '<p>No changes are waiting.</p>';
    foreach ($pending as $copy) {
        $id = $copy->post_parent;
        echo '<h2><a href="' . esc_url(get_permalink($id)) . '">' . esc_html(get_the_title($id)) . '</a></h2><p>Last edited '
            . esc_html(get_the_modified_date('j M Y', $copy) . ', ' . get_the_modified_time('H:i', $copy)) . '. Before is on the left, after on the right.</p>';
        $labels = lab_member_keys();
        foreach (lab_changed_keys($copy->ID) as $key) {
            if ($labels[$key] === '') continue;
            if ($key === '_thumbnail_id') {
                echo '<h3>Profile photo</h3><p>' . (get_the_post_thumbnail($id, 'thumbnail') ?: 'No photo') . ' → '
                    . (get_the_post_thumbnail($copy->ID, 'thumbnail') ?: 'No photo') . '</p>';
                continue;
            }
            $diff = wp_text_diff(lab_change_text($id, $key), lab_change_text($copy->ID, $key));
            if ($diff) echo '<h3>' . esc_html($labels[$key]) . '</h3>' . $diff;
        }
        echo $form . wp_nonce_field('lab_change_' . $copy->ID, '_wpnonce', true, false)
            . '<input type="hidden" name="change" value="' . (int) $copy->ID . '"><input type="hidden" name="version" value="' . esc_attr(lab_change_version($copy->ID)) . '">'
            . '<p><button class="button button-primary" name="do" value="accept">Accept</button> '
            . '<button class="button" name="do" value="decline" onclick="return confirm(\'Decline these changes? The member will have to enter them again.\')">Decline</button></p></form><hr>';
    }
    echo '</div>';
}

add_action('admin_post_lab_change', function () {
    if (!current_user_can('manage_options')) wp_die('Not allowed.', '', ['response' => 403]);
    $copy = absint($_POST['change'] ?? 0);
    check_admin_referer("lab_change_$copy");
    $do = $_POST['do'] ?? '';
    $done = 'stale';
    if ($do === 'setting') {
        update_option('lab_approve_changes', empty($_POST['approve']) ? '' : '1');
        $done = 'saved';
    } elseif (get_post_type($copy) === 'lab_change' && get_post_status($copy) === 'draft'
        && hash_equals(lab_change_version($copy), (string) ($_POST['version'] ?? ''))) {
        if ($do === 'accept') {
            lab_accept_change($copy);
            $done = 'accepted';
        } elseif ($do === 'decline') {
            update_post_meta(wp_get_post_parent_id($copy), 'lab_declined', 1);
            wp_trash_post($copy); // WordPress deletes it for good after 30 days
            $done = 'declined';
        }
    }
    wp_safe_redirect(admin_url("edit.php?post_type=members&page=lab-changes&done=$done"));
    exit;
});
