<?php
/* Lab: CV entries (add, edit and remove one at a time). A section with entries replaces its old text box. */
defined('ABSPATH') || exit;

const LAB_ENTRY_SECTIONS = [
    'education' => 'Education', 'research_experience' => 'Research experience', 'teaching' => 'Teaching',
    'work' => 'Work experience', 'volunteer' => 'Volunteer experience', 'software' => 'Software', 'publications' => 'Publications', 'conferences' => 'Conferences',
    'grants' => 'Grants', 'awards' => 'Awards', 'training' => 'Workshops and training', 'service' => 'Service',
];
const LAB_ENTRY_FIELDS = ['title' => 'Title', 'place' => 'Organization or venue', 'start' => 'Start (2024-09)',
    'end' => 'End (or Present)', 'url' => 'Link', 'details' => 'Details'];

function lab_entries($id, $section) {
    $list = get_post_meta($id, "member_entries_$section", true);
    return is_array($list) ? $list : [];
}

// Newest first; ongoing on top
function lab_sort_entries(array $list) {
    $key = function ($e) {
        $end = $e['end'] ?: ($e['start'] ?: '0000');
        return (strcasecmp($end, 'present') === 0 ? '9999' : $end) . '|' . $e['start'];
    };
    usort($list, fn($a, $b) => strcmp($key($b), $key($a)));
    return $list;
}

function lab_clean_entries($raw) {
    $list = [];
    foreach ((array) $raw as $row) {
        if (!is_array($row)) continue;
        $e = [];
        foreach (LAB_ENTRY_FIELDS as $k => $label) {
            $v = (string) ($row[$k] ?? '');
            $e[$k] = $k === 'url' ? esc_url_raw($v)
                : ($k === 'details' ? sanitize_textarea_field($v) : sanitize_text_field($v));
        }
        if ($e['title'] !== '') $list[] = $e;
    }
    return lab_sort_entries($list);
}

function lab_save_entries($id, array $sections) {
    foreach (LAB_ENTRY_SECTIONS as $section => $label) {
        update_post_meta($id, "member_entries_$section", wp_slash(lab_clean_entries($sections[$section] ?? [])));
    }
}

// One line reads as a sentence, several lines as bullets
function lab_details_html($text) {
    $lines = array_values(array_filter(array_map('trim', explode("\n", (string) $text)), 'strlen'));
    if (count($lines) < 2) return $lines ? '<p>' . esc_html($lines[0]) . '</p>' : '';
    return '<ul><li>' . implode('</li><li>', array_map('esc_html', $lines)) . '</li></ul>';
}

function lab_entries_html($id, $section, $title) {
    $list = lab_entries($id, $section);
    if (!$list) return '';
    $html = '<section><h2>' . esc_html($title) . '</h2>';
    foreach ($list as $e) {
        $name = esc_html($e['title']);
        if ($e['url']) $name = '<a href="' . esc_url($e['url']) . '">' . $name . '</a>';
        $dates = implode(' – ', array_filter([lab_p_month($e['start']), lab_p_month($e['end'])]));
        $meta = implode(' · ', array_filter([$e['place'], $dates]));
        $html .= '<div class="lbx-entry"><strong>' . $name . '</strong>'
            . ($meta ? '<div class="lbx-entry-meta">' . esc_html($meta) . '</div>' : '')
            . lab_details_html($e['details']) . '</div>';
    }
    return $html . '</section>';
}

/* ---------- Editor, shared by My account and wp-admin ---------- */
function lab_entry_row($section, $i, array $e = []) {
    $html = '<div class="lab-entry">';
    foreach (LAB_ENTRY_FIELDS as $k => $label) {
        $name = esc_attr("lab_entries[$section][$i][$k]");
        $value = $e[$k] ?? '';
        $html .= '<label class="lab-' . $k . '">' . esc_html($label) . ($k === 'details'
            ? "<textarea name=\"$name\" rows=\"2\">" . esc_textarea($value) . '</textarea>'
            : "<input type=\"text\" name=\"$name\" value=\"" . esc_attr($value) . '">') . '</label>';
    }
    return $html . '<button type="button" class="lab-remove">Remove</button></div>';
}

function lab_entries_form($id) {
    $html = '<div id="lab-entries"><input type="hidden" name="lab_entries_sent" value="1">';
    foreach (LAB_ENTRY_SECTIONS as $section => $label) {
        $list = lab_entries($id, $section);
        $html .= '<details><summary>' . esc_html($label) . ' (' . count($list) . ')</summary><div class="lab-rows">';
        foreach ($list as $i => $e) $html .= lab_entry_row($section, $i, $e);
        $html .= '</div><template>' . lab_entry_row($section, '__i__') . '</template>'
            . '<button type="button" class="lab-add">Add entry</button></details>';
    }
    return $html . "</div><script>
document.getElementById('lab-entries').addEventListener('click', function (e) {
    if (e.target.matches('.lab-add')) {
        var box = e.target.closest('details');
        box.querySelector('.lab-rows').insertAdjacentHTML('beforeend',
            box.querySelector('template').innerHTML.replaceAll('__i__', Date.now()));
    }
    if (e.target.matches('.lab-remove')) e.target.closest('.lab-entry').remove();
});
</script><style>
.lab-entry { display: grid; grid-template-columns: repeat(auto-fit, minmax(220px, 1fr)); gap: 8px; padding: 12px 0; border-bottom: 1px solid #ccc; }
.lab-entry input, .lab-entry textarea { display: block; width: 100%; }
.lab-entry .lab-details { grid-column: 1 / -1; }
.lab-entry button { justify-self: start; }
#lab-entries details { margin: 12px 0; }
</style>";
}

// Front-end save: ACF has already checked the form's nonce
add_action('acf/save_post', function ($id) {
    if (is_admin() || empty($_POST['lab_entries_sent']) || (int) $id !== (int) lab_my_profile()) return;
    lab_save_entries($id, (array) wp_unslash($_POST['lab_entries'] ?? []));
}, 15);

add_action('add_meta_boxes_members', function () {
    if (!current_user_can('manage_options')) return;
    add_meta_box('lab_entries', 'CV entries', function ($post) {
        wp_nonce_field('lab_entries', 'lab_entries_nonce');
        echo lab_entries_form($post->ID);
        echo '<p><label>Import from JSON (replaces the sections it contains)<br>'
            . '<textarea name="lab_entries_json" rows="4" class="large-text code"></textarea></label></p>';
    }, 'members');
});

add_action('save_post', function ($id) {
    if (get_post_type($id) !== 'members') return;
    if (!isset($_POST['lab_entries_nonce']) || !wp_verify_nonce($_POST['lab_entries_nonce'], 'lab_entries')
        || !current_user_can('manage_options') || wp_is_post_revision($id)) return;
    $sections = (array) wp_unslash($_POST['lab_entries'] ?? []);
    $json = json_decode(trim((string) wp_unslash($_POST['lab_entries_json'] ?? '')), true);
    if (is_array($json)) {
        $sections = array_merge($sections, array_intersect_key($json, LAB_ENTRY_SECTIONS));
        // An imported section also clears its old text box, so it cannot reappear
        foreach (array_keys(array_intersect_key($json, LAB_ENTRY_SECTIONS)) as $k) update_post_meta($id, "member_$k", '');
        foreach (['bio', 'interests', 'skills', 'languages', 'other'] as $k) {
            if (isset($json[$k])) update_post_meta($id, "member_$k", wp_slash(wp_kses_post($json[$k])));
        }
        foreach (['linkedin', 'github', 'orcid', 'researchgate', 'osf', 'website'] as $k) {
            if (isset($json[$k])) update_post_meta($id, "member_$k", esc_url_raw($json[$k]));
        }
    }
    lab_save_entries($id, $sections);
}, 20); // after ACF, so imported text is not overwritten by the empty boxes
