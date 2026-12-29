<?php
/* Lab: editing on the member page, and the My account page. */
defined('ABSPATH') || exit;

// Profile text fields in the order the public page shows them. Entry sections come from entries.php.
const LAB_TEXT_FIELDS = [
    'bio' => ['About', 'A short paragraph about you and your work.'],
    'lab_work' => ['My role in the lab', 'What you do in the lab, or did when you were here.'],
    'thesis' => ['Thesis and supervisor', ''], // the supervisor field shares this popup
    'interests' => ['Research interests', 'One per line.'],
    'skills' => ['Skills', 'One group per line, for example: Programming: Python, R'],
    'languages' => ['Languages', 'One per line with your level, for example: English, fluent'],
    'other' => ['Additional information', 'Anything that does not fit elsewhere.'],
];
const LAB_LINK_FIELDS = ['scholar' => 'Google Scholar', 'researchgate' => 'ResearchGate', 'orcid' => 'ORCID',
    'osf' => 'OSF', 'github' => 'GitHub', 'linkedin' => 'LinkedIn', 'website' => 'Website'];

// Old rich text as plain lines, so the form never shows HTML tags
function lab_plain($html) {
    $text = preg_replace('~<br\s*/?>|</(p|li|h\d|div)>~i', "\n", (string) $html);
    $text = html_entity_decode(strip_tags($text), ENT_QUOTES, 'UTF-8');
    return trim(preg_replace('/[ \t\r]*\n\s*/', "\n", $text));
}

function lab_field($name, $label, $value, $help = '', $rows = 0, $type = 'text') {
    $attr = 'name="' . esc_attr("lab[$name]") . '"';
    if ($type === 'url') $attr .= ' placeholder="https://"';
    if ($type === 'month') { // a text input, since the browser's month picker can't take a year alone
        $type = 'text';
        $attr .= ' placeholder="YYYY-MM" pattern="' . LAB_DATE_PATTERN . '" title="A year or a year and month, for example 2024 or 2024-09"';
    }
    return '<label class="lab-f"><span>' . esc_html($label) . '</span>'
        . ($help ? '<small>' . esc_html($help) . '</small>' : '')
        . ($rows ? "<textarea $attr rows=\"$rows\">" . esc_textarea($value) . '</textarea>'
            : "<input type=\"$type\" $attr value=\"" . esc_attr($value) . '">') . '</label>';
}

function lab_edit_button($key, $label, $section = '') {
    return '<button type="button" class="lab-edit" data-edit="' . esc_attr($key) . '" aria-haspopup="dialog"'
        . ($section ? ' aria-label="' . esc_attr("Edit $section") . '"' : '') . '>'
        . ($section ? '<svg viewBox="0 0 16 16" fill="none" stroke="currentColor" stroke-width="1.5" aria-hidden="true"><path d="M10.5 2.5l3 3-8 8H2.5v-3z"/></svg>' : '') . esc_html($label) . '</button>';
}

// Admins edit any profile; everyone else only the one linked to their account
function lab_can_edit($id) {
    return is_user_logged_in() && get_post_type($id) === 'members'
        && (current_user_can('manage_options') || (int) get_post_field('post_author', $id) === get_current_user_id());
}

// The public page exists only for published profiles that are not hidden
function lab_has_page($id) {
    return get_post_status($id) === 'publish' && lab_p_meta($id, 'no_page') !== '1';
}

// The CV with its edit controls, used on the member page and as a fallback on My account
function lab_profile_editing($id) {
    wp_enqueue_script('lab-account', plugins_url('assets/account.js', __DIR__), [],
        filemtime(dirname(__DIR__) . '/assets/account.js'), true);
    $mine = (int) get_post_field('post_author', $id) === get_current_user_id() && $id === lab_my_profile();
    $html = '<nav class="lab-bar" aria-label="Edit profile">'
        . '<span>' . (current_user_can('manage_options') ? 'Editing as admin.' : 'This is your page.') . ' Visitors don’t see these controls.</span>'
        . lab_edit_button('import', 'Import CV');
    if ($mine) {
        $html .= '<a href="' . esc_url(add_query_arg('workshops', 1, lab_url('my-account'))) . '">My workshops</a>'
            . '<a href="' . esc_url(wp_logout_url(home_url('/'))) . '">Sign out</a>';
    }
    $html .= '</nav>';
    $admin = current_user_can('manage_options');
    $copy = lab_pending($id);
    if ($copy) {
        $html .= '<p class="lab-note" role="status">' . ($admin
            ? 'This member has changes waiting. <a href="' . esc_url(admin_url('edit.php?post_type=members&page=lab-changes')) . '">Review them</a>'
            : 'Your changes are waiting for approval. Until then, visitors see the previous version.') . '</p>';
    } elseif (!$admin && get_post_meta($id, 'lab_declined', true)) {
        $html .= '<p class="lab-note" role="status">Your last changes were not accepted. Contact the lab if you have questions.</p>';
    }
    if (isset($_GET['saved'])) $html .= '<p class="lab-note" role="status">Changes saved.</p>';
    if (isset($_GET['failed'])) $html .= '<p class="lab-note" role="alert">Could not save all changes. Check the fields, file sizes or import format.</p>';
    $source = $copy && !$admin ? $copy : $id;
    return $html . lab_profile_html($source, true) . lab_editor($source, $id);
}

add_action('template_redirect', function () {
    if (is_singular('members') && lab_can_edit(get_queried_object_id())) {
        do_action('litespeed_control_set_nocache', 'profile editing');
        nocache_headers();
        return;
    }
    // Members land on their own page instead of a separate dashboard
    $id = is_page('my-account') && !isset($_GET['workshops']) ? lab_my_profile() : 0;
    if ($id && lab_has_page($id)) {
        $keep = array_intersect_key($_GET, ['saved' => 1, 'failed' => 1]);
        wp_safe_redirect(add_query_arg(array_map(fn() => 1, $keep), get_permalink($id)));
        exit;
    }
}, 20);

// A profile shown on My account gets the public page's styles
add_filter('body_class', function ($classes) {
    if (is_page('my-account') && lab_my_profile()) $classes[] = 'single-members';
    return $classes;
});

// Reads from $id, which can be a copy waiting for approval; the form always names the real profile
function lab_editor($id, $profile) {
    $meta = fn($key) => lab_p_meta($id, $key);
    $cv = wp_get_attachment_url((int) $meta('cv'));
    $html = '<dialog id="lab-editor" class="content-bg" aria-labelledby="lab-title"><form method="post" enctype="multipart/form-data" action="' . esc_url(admin_url('admin-post.php')) . '">'
        . '<input type="hidden" name="action" value="lab_profile">'
        . '<input type="hidden" name="profile" value="' . (int) $profile . '">'
        . '<input type="hidden" name="section">' . wp_nonce_field('lab_profile_' . $profile, '_wpnonce', true, false)
        . '<h2 id="lab-title"></h2><div class="lab-fields"></div>'
        . '<input type="hidden" name="lab_form_end" value="1">'
        . '<footer><button type="button" class="button button-style-outline lab-cancel">Cancel</button><button type="submit">Save changes</button></footer></form></dialog>';

    $html .= '<template id="lab-profile" data-title="Edit profile"><p>Lab staff manage your name and your group, such as PhD Student.</p>'
        . '<div class="lab-f lab-photo" role="group" aria-label="Profile photo"><span>Profile photo</span><div class="lab-photo-now">'
        . get_the_post_thumbnail($id, 'medium', ['alt' => 'Current photo'])
        . '<label class="lab-choose">' . (has_post_thumbnail($id) ? 'Change photo' : 'Choose a photo')
        . '<input type="file" name="photo" accept="image/jpeg,image/png,image/webp"></label>'
        . (has_post_thumbnail($id) ? '<button type="button" class="lab-adjust" data-src="' . esc_url(get_the_post_thumbnail_url($id, 'full')) . '">Crop or zoom</button>'
            . '<label class="lab-remove-photo"><input type="checkbox" name="remove_photo" value="1"> Remove photo</label>' : '')
        . '</div><p class="lab-photo-error" role="alert"></p>'
        . '<div class="lab-crop" hidden><canvas tabindex="0" role="img" aria-label="Photo preview. Arrow keys move the photo, plus and minus zoom."></canvas>'
        . '<div><p aria-live="polite"></p><div class="lab-zoom"><button type="button" data-zoom="0.8" aria-label="Zoom out">−</button>'
        . '<input type="range" min="1" max="4" step="0.01" value="1" aria-label="Zoom">'
        . '<button type="button" data-zoom="1.25" aria-label="Zoom in">+</button></div>'
        . '<button type="button" class="lab-undo">Undo photo change</button></div></div></div>'
        . lab_field('position', 'Headline', $meta('position'), 'Your degree or title, for example: MSc. Cognitive Science')
        . '<div class="lab-two">' . lab_field('start_date', 'Joined the lab', $meta('start_date'), 'For example: 2024-09 or 2024', 0, 'month')
        . lab_field('end_date', 'Left the lab', $meta('end_date'), 'Leave empty if you are still here.', 0, 'month') . '</div>'
        . lab_field('email', 'Public email', $meta('email'), 'Shown on your page. Leave empty to hide. Your login email stays private.', 0, 'email')
        . '<label class="lab-f"><span>CV file</span><small>PDF, up to 5 MB. Anyone can download it.</small><input type="file" name="cv" accept="application/pdf"></label>'
        . ($cv ? '<p><a href="' . esc_url($cv) . '">Current CV</a> <label><input type="checkbox" name="remove_cv" value="1"> Remove</label></p>' : '')
        . '</template><template id="lab-links" data-title="Edit links"><div class="lab-two">';
    foreach (LAB_LINK_FIELDS as $k => $label) $html .= lab_field($k, $label, $meta($k), '', 0, 'url');
    $html .= '</div></template>';
    foreach (LAB_TEXT_FIELDS as $key => [$label, $help]) {
        $value = $meta($key);
        if ($key === 'bio' && $value === '' && !metadata_exists('post', $id, 'member_bio')) {
            $value = get_post_field('post_content', $id);
        }
        $html .= '<template id="lab-' . $key . '" data-title="Edit ' . esc_attr($label) . '">'
            . ($key === 'thesis'
                ? lab_field('thesis', 'Thesis title', lab_plain($value)) . lab_field('supervisor', 'Supervisor', lab_plain($meta('supervisor')))
                : lab_field($key, $label, lab_plain($value), $help, 6)) . '</template>';
    }
    foreach (LAB_ENTRY_SECTIONS as $key => $label) {
        $entries = lab_entries($id, $key);
        $html .= '<template id="lab-' . $key . '" data-title="Edit ' . esc_attr($label) . '">';
        if (!$entries && $meta($key) !== '') {
            $html .= lab_field($key, 'Previous text', lab_plain($meta($key)), 'Adding entries replaces this text.', 4);
        }
        $html .= '<input type="hidden" name="lab_entries"><div class="lab-rows">';
        foreach ($entries as $entry) $html .= lab_entry_row($key, $entry);
        $html .= '</div><template>' . lab_entry_row($key) . '</template>'
            . '<button type="button" class="lab-add">Add entry</button></template>';
    }
    return $html . '<template id="lab-import" data-title="Import CV" data-submit="Import">' . lab_import_field() . '</template>';
}

add_shortcode('lab_my_account', function () {
    if (!is_user_logged_in()) {
        return '<p><a href="' . esc_url(lab_url('sign-in')) . '">Sign in</a> to see your account.</p>';
    }
    global $wpdb;
    $user = wp_get_current_user();
    $profile = lab_my_profile();
    $html = '<div class="lab-dash"><header><strong>' . esc_html($user->user_email) . '</strong><nav aria-label="Account">';
    if ($profile && lab_has_page($profile)) $html .= '<a href="' . esc_url(get_permalink($profile)) . '">My profile</a>';
    if (lab_is_staff()) $html .= '<a href="' . esc_url(admin_url()) . '">Dashboard</a>';
    $html .= '<a href="' . esc_url(wp_logout_url(home_url('/'))) . '">Sign out</a></nav></header>';
    // Hidden or draft profiles have no public page, so they are edited here
    if ($profile && !lab_has_page($profile)) $html .= lab_profile_editing($profile);

    $rows = $wpdb->get_results($wpdb->prepare('SELECT workshop_id, status, attended, certificate FROM ' . lab_ws_table()
        . " WHERE user_id = %d AND status <> 'cancelled' ORDER BY created DESC", $user->ID));
    $html .= '<details class="lab-box"' . ($profile && !isset($_GET['workshops']) ? '' : ' open') . '><summary>My workshops (' . count((array) $rows) . ')</summary>';
    foreach ($rows as $row) {
        $html .= '<p><a href="' . esc_url(get_permalink($row->workshop_id)) . '">' . esc_html(get_the_title($row->workshop_id))
            . '</a> <span class="lab-tag">' . esc_html($row->status) . '</span>' . lab_cert_links($row) . '</p>';
    }
    if (!$rows) $html .= '<p>You have no registrations yet. <a href="' . esc_url(home_url('/workshops/')) . '">Browse workshops</a></p>';
    return $html . '</details></div>';
});

function lab_save_section($id, $section) {
    if ($section === 'import') return lab_save_cv($id, true);
    $fields = wp_unslash($_POST['lab'] ?? []);
    if (!is_array($fields)) return false;
    if ($section === 'profile' && isset($fields['email']) && $fields['email'] !== ''
        && (!is_string($fields['email']) || !is_email($fields['email']))) return false;
    if ($section === 'profile') {
        foreach (['start_date', 'end_date'] as $key) {
            if (!isset($fields[$key])) continue;
            $fields[$key] = is_string($fields[$key]) ? lab_members_clean_date($fields[$key]) : 'invalid';
            if (!lab_valid_date($fields[$key])) return false;
        }
    }
    if (isset(LAB_ENTRY_SECTIONS[$section])) {
        $rows = lab_posted_entries()[$section] ?? null;
        if ($rows === null) return false;
        $list = lab_clean_entries($rows);
        if (count($rows) !== count($list)) return false;
        update_post_meta($id, "member_entries_$section", wp_slash($list));
        if ($list) update_post_meta($id, "member_$section", '');
        if ($list || !isset($fields[$section])) return true;
    } elseif ($section !== 'profile' && $section !== 'links' && !isset(LAB_TEXT_FIELDS[$section])) {
        return false;
    }
    foreach ($fields as $key => $value) {
        if (!is_string($value)) continue;
        if ($section === 'links' && isset(LAB_LINK_FIELDS[$key])) $new = esc_url_raw($value);
        elseif ($section === 'profile' && $key === 'email') {
            $new = sanitize_email($value);
        } elseif ($section === 'profile' && in_array($key, ['position', 'start_date', 'end_date'], true)) $new = sanitize_text_field($value);
        elseif (($key === $section && (isset(LAB_TEXT_FIELDS[$key]) || isset(LAB_ENTRY_SECTIONS[$key])))
            || ($section === 'thesis' && $key === 'supervisor')) {
            $new = sanitize_textarea_field($value);
            if ($new === sanitize_textarea_field(lab_plain(lab_p_meta($id, $key)))) continue;
        } else continue;
        update_post_meta($id, "member_$key", wp_slash($new));
        // An older copy under the bare name would show again once this is cleared
        if (in_array($key, ['lab_work', 'start_date', 'end_date'], true)) delete_post_meta($id, $key);
    }
    if ($section !== 'profile') return true;

    require_once ABSPATH . 'wp-admin/includes/file.php';
    require_once ABSPATH . 'wp-admin/includes/media.php';
    require_once ABSPATH . 'wp-admin/includes/image.php';
    $failed = false;

    $uploads = ['photo' => ['jpg|jpeg' => 'image/jpeg', 'png' => 'image/png', 'webp' => 'image/webp'],
        'cv' => ['pdf' => 'application/pdf']];
    foreach ($uploads as $field => $mimes) {
        if (isset($_FILES[$field]['error']) && !in_array($_FILES[$field]['error'], [UPLOAD_ERR_OK, UPLOAD_ERR_NO_FILE], true)) {
            $failed = true;
            continue;
        }
        if (empty($_FILES[$field]['name'])) {
            if (!empty($_POST["remove_$field"])) {
                if ($field === 'photo') delete_post_thumbnail($id);
                else update_post_meta($id, 'member_cv', '');
            }
            continue;
        }
        $file = $_FILES[$field]['size'] > 5 * MB_IN_BYTES ? null
            : media_handle_upload($field, $id, [], ['test_form' => false, 'mimes' => $mimes]);
        if (!$file || is_wp_error($file)) $failed = true;
        elseif ($field === 'photo') set_post_thumbnail($id, $file);
        else update_post_meta($id, 'member_cv', $file);
    }

    return !$failed;
}

add_action('admin_post_lab_profile', function () {
    $id = absint($_POST['profile'] ?? 0);
    if (!lab_can_edit($id)) wp_die('You cannot edit this profile.', '', ['response' => 403]);
    check_admin_referer('lab_profile_' . $id);
    $section = sanitize_key($_POST['section'] ?? '');
    // The last field is missing if PHP truncated a large entry list.
    $target = empty($_POST['lab_form_end']) ? 0 : lab_edit_target($id);
    $saved = $target && lab_save_section($target, $section);
    if ($target && $target !== $id) {
        if (lab_changed_keys($target)) {
            wp_update_post(['ID' => $target]);
            delete_post_meta($id, 'lab_declined');
        } else wp_delete_post($target, true); // nothing differs, so nothing to approve
    } elseif ($saved || ($section === 'profile' && !empty($_POST['lab_form_end']))) {
        wp_update_post(['ID' => $id]);
        do_action('litespeed_purge_post', $id);
        if ($section === 'profile') do_action('litespeed_purge_url', home_url('/members/'));
    }
    $back = lab_has_page($id) ? get_permalink($id) : lab_url('my-account');
    wp_safe_redirect(add_query_arg($saved ? 'saved' : 'failed', 1, $back));
    exit;
});
