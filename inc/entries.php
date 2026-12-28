<?php
/* Lab: CV entries (add, edit and remove one at a time). A section with entries replaces its old text box. */
defined('ABSPATH') || exit;

const LAB_ENTRY_SECTIONS = [
    'education' => 'Education', 'publications' => 'Publications', 'software' => 'Software',
    'research_experience' => 'Research experience', 'teaching' => 'Teaching', 'work' => 'Work experience',
    'volunteer' => 'Volunteer experience', 'conferences' => 'Conferences', 'grants' => 'Grants',
    'awards' => 'Awards', 'training' => 'Workshops and training', 'service' => 'Service',
];
const LAB_ENTRY_FIELDS = ['title' => 'Title', 'place' => 'Organization or venue', 'start' => 'Start (2024-09)',
    'end' => 'End (or Present)', 'url' => 'Link', 'details' => 'Details (one point per line)'];
// What the shared fields are called in each section. An empty end label means the entry has one date.
const LAB_ENTRY_LABELS = [
    'education' => ['title' => 'Degree and field', 'place' => 'University'],
    'publications' => ['place' => 'Authors and journal', 'start' => 'Date (2024-09)', 'end' => '', 'url' => 'DOI or link'],
    'software' => ['title' => 'Name', 'place' => 'Status, for example: Released'],
    'research_experience' => ['title' => 'Position', 'place' => 'Lab or university'],
    'teaching' => ['title' => 'Course and your role', 'place' => 'University'],
    'work' => ['title' => 'Position', 'place' => 'Employer'],
    'volunteer' => ['title' => 'Role', 'place' => 'Organization'],
    'conferences' => ['title' => 'Presentation title', 'place' => 'Conference and city', 'start' => 'Date (2024-09)', 'end' => ''],
    'grants' => ['title' => 'Grant', 'place' => 'Funder'],
    'awards' => ['title' => 'Award', 'place' => 'Given by', 'start' => 'Date (2024-09)', 'end' => ''],
    'training' => ['place' => 'Organizer'],
    'service' => ['title' => 'Role', 'place' => 'Society, journal or committee'],
];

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
            if (isset($row[$k]) && !is_scalar($row[$k])) continue 2;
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

function lab_entries_html($id, $section, $title, $edit = '') {
    $list = lab_entries($id, $section);
    if (!$list) return '';
    $html = '<section class="lbx-s-' . esc_attr($section) . '"><h2>' . esc_html($title) . $edit . '</h2>';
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
        $label = LAB_ENTRY_LABELS[$section][$k] ?? $label;
        if ($label === '') {
            if ($value === '') continue;
            $label = LAB_ENTRY_FIELDS[$k]; // keep an end date that is already there
        }
        $html .= '<label class="lab-' . $k . '">' . esc_html($label) . ($k === 'details'
            ? "<textarea name=\"$name\" rows=\"2\">" . esc_textarea($value) . '</textarea>'
            : "<input type=\"text\" name=\"$name\" value=\"" . esc_attr($value) . '">') . '</label>';
    }
    return $html . '<button type="button" class="lab-remove">Remove</button></div>';
}

function lab_entries_form($id) {
    $html = '<div id="lab-entries"><input type="hidden" name="lab_entries_sent" value="1">';
    $error = 'lab_import_error_' . get_current_user_id();
    if (get_transient($error)) {
        delete_transient($error);
        $html .= '<p role="alert"><strong>Nothing was imported: the text is not valid JSON.</strong></p>';
    }
    foreach (LAB_ENTRY_SECTIONS as $section => $label) {
        $list = lab_entries($id, $section);
        $html .= '<details data-section="' . esc_attr($section) . '"><summary>' . esc_html($label) . ' (' . count($list) . ')</summary><div class="lab-rows">';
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

const LAB_AI_PROMPT = <<<'PROMPT'
Turn the attached CV into JSON for my lab profile. Reply with only the JSON.
Use only what the CV says. Do not invent or embellish anything.
Leave out emails, phone numbers, addresses, birth dates and references.

Text keys (strings, new lines allowed): bio, thesis, supervisor, interests, skills, languages, other
Link keys (full URLs): scholar, linkedin, github, orcid, researchgate, osf, website
List keys: education, publications, software, research_experience, teaching, work, volunteer, conferences, grants, awards, training, service

Every list item is an object with these string keys:
title, place, start, end, url, details
Dates are "YYYY" or "YYYY-MM". Use "Present" for ongoing. Use "" when unknown.
In details, put each point on its own line.
Unpaid roles go in volunteer, not work. Omit keys the CV has nothing for.
PROMPT;

function lab_import_field() {
    return '<div class="lab-import"><p><strong>1. Get the text.</strong> Remove private details from your CV, then give it to an AI assistant with this prompt.</p>'
        . '<textarea readonly rows="5" aria-label="AI prompt" onclick="this.select()">' . esc_textarea(LAB_AI_PROMPT) . '</textarea>'
        . '<p><button type="button" class="button lab-copy" onclick="var b=this;navigator.clipboard.writeText(b.closest(\'.lab-import\').querySelector(\'textarea\').value).then(function(){b.textContent=\'Copied\'})">Copy prompt</button></p>'
        . '<p><strong>2. Paste the reply here.</strong> It replaces only the sections it contains. Check every entry afterwards, since AI can get details wrong.</p>'
        . '<textarea name="lab_entries_json" rows="6" aria-label="JSON from the AI" placeholder="{ &quot;bio&quot;: &quot;...&quot; }"></textarea>'
        . '<style>.lab-import textarea { width: 100%; }</style></div>';
}

// Accepts plain JSON or JSON inside a ``` code block
function lab_decode_json($raw) {
    $raw = preg_replace('/^```(?:json)?\s*|\s*```$/', '', trim((string) $raw));
    $json = json_decode($raw, true);
    return is_array($json) ? $json : null;
}

// Runs after other fields are saved, so imported text wins
function lab_save_cv($id, $import_only = false) {
    $sections = (array) wp_unslash($_POST['lab_entries'] ?? []);
    $raw = trim((string) wp_unslash($_POST['lab_entries_json'] ?? ''));
    $json = $raw === '' ? [] : lab_decode_json($raw);
    if ($json === null) {
        if ($import_only) return false;
        set_transient('lab_import_error_' . get_current_user_id(), 1, 300);
        $json = [];
    }
    $text_keys = ['bio', 'thesis', 'supervisor', 'interests', 'skills', 'languages', 'other'];
    $link_keys = array_keys(LAB_LINK_FIELDS);
    $lists = array_intersect_key($json, LAB_ENTRY_SECTIONS);
    if ($import_only) {
        $fields = array_intersect_key($json, array_flip(array_merge($text_keys, $link_keys)));
        if (!$lists && !$fields) return false;
        foreach ($fields as $value) {
            if (!is_string($value)) return false;
        }
        foreach ($lists as $key => $list) {
            if (!is_array($list) || array_values($list) !== $list) return false;
            $lists[$key] = lab_clean_entries($list);
            if (count($lists[$key]) !== count($list)) return false;
        }
        foreach ($lists as $key => $list) {
            update_post_meta($id, "member_entries_$key", wp_slash($list));
        }
    } else {
        $lists = array_filter($lists, 'is_array');
        lab_save_entries($id, array_merge($sections, $lists));
    }
    // An imported section also clears its old text box, so it cannot reappear
    foreach (array_keys($lists) as $k) update_post_meta($id, "member_$k", '');
    foreach ($text_keys as $k) {
        if (isset($json[$k]) && is_string($json[$k])) update_post_meta($id, "member_$k", wp_slash(wp_kses_post($json[$k])));
    }
    foreach ($link_keys as $k) {
        if (isset($json[$k]) && is_string($json[$k])) update_post_meta($id, "member_$k", esc_url_raw($json[$k]));
    }
    return true;
}

add_action('add_meta_boxes_members', function () {
    if (!current_user_can('manage_options')) return;
    add_meta_box('lab_entries', 'CV entries', function ($post) {
        wp_nonce_field('lab_entries', 'lab_entries_nonce');
        echo lab_entries_form($post->ID);
    }, 'members');
    add_meta_box('lab_import', 'Import from JSON', function () {
        echo lab_import_field();
        echo '<p><button type="submit" name="save" value="Update" class="button button-primary">Save and import</button></p>';
    }, 'members');
});

add_action('save_post', function ($id) {
    if (get_post_type($id) !== 'members') return;
    if (!isset($_POST['lab_entries_nonce']) || !wp_verify_nonce($_POST['lab_entries_nonce'], 'lab_entries')
        || !current_user_can('manage_options') || wp_is_post_revision($id)) return;
    lab_save_cv($id);
}, 20);
