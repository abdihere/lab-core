<?php
defined('ABSPATH') || exit;

function lab_members_overview() {
    $roles = lab_members_role_options();
    $titles = array_slice($roles, 1) + ['none' => 'No role yet', 'alumni' => 'Alumni'];
    $members = get_posts(['post_type' => 'members', 'numberposts' => -1,
        'post_status' => ['publish', 'draft', 'pending', 'private']]);
    usort($members, fn($a, $b) => strcasecmp($a->post_title, $b->post_title));

    $groups = [];
    foreach ($members as $m) {
        $terms = wp_get_post_terms($m->ID, 'member_role', ['fields' => 'slugs']);
        $role = (!is_wp_error($terms) && $terms && isset($titles[$terms[0]])) ? $terms[0] : 'none';
        $alumni = has_term('alumni', 'member_status', $m->ID);
        $groups[$alumni ? 'alumni' : $role][] = [$m, $role, $alumni];
    }
    ?>
    <div class="wrap" id="lab-overview" data-nonce="<?php echo esc_attr(wp_create_nonce('lab_quick')); ?>">
        <h1 class="wp-heading-inline">Members (<?php echo count($members); ?>)</h1>
        <a class="page-title-action" href="<?php echo esc_url(admin_url('post-new.php?post_type=members')); ?>">Add Member</a>
        <p>Invitations are sent only when you click. <button type="button" class="button" data-invite="invite_test">Send me a test invitation</button></p>
        <p><input type="search" id="lab-search" class="regular-text" placeholder="Search name, position, email..."></p>

        <?php foreach ($titles as $key => $title) :
            if (empty($groups[$key])) continue; ?>
            <div class="lab-group">
                <h2><?php echo esc_html("$title (" . count($groups[$key]) . ')'); ?></h2>
                <table class="widefat striped">
                    <thead><tr><th>Photo</th><th>Name</th><th>Position</th><th>Start</th><th>End</th><th>Role</th>
                        <th>Alumni</th><th>Deceased</th><th>Show page</th><th>Login</th><th>Public email</th></tr></thead>
                    <tbody>
                    <?php foreach ($groups[$key] as [$m, $role, $alumni]) :
                        $id = $m->ID;
                        $user = get_userdata($m->post_author);
                        $login = $user && in_array('lab_member', $user->roles, true) ? $user->user_email : '';
                        $public = lab_p_meta($id, 'email');
                        $position = lab_p_meta($id, 'position');
                        ?>
                        <tr data-id="<?php echo (int) $id; ?>" data-search="<?php echo esc_attr("$m->post_title $position $public $login"); ?>">
                            <td><?php echo get_the_post_thumbnail($id, [44, 44]); ?></td>
                            <td><strong><a href="<?php echo esc_url(get_edit_post_link($id)); ?>"><?php echo esc_html(lab_p_display_name($id)); ?></a></strong>
                                <br><a href="<?php echo esc_url(get_permalink($id)); ?>" target="_blank">View</a></td>
                            <td><?php echo esc_html($position); ?></td>
                            <td><input type="text" data-field="start_date" value="<?php echo esc_attr(lab_p_meta($id, 'start_date')); ?>" placeholder="YYYY-MM" pattern="<?php echo esc_attr(LAB_DATE_PATTERN); ?>" style="width:8em"></td>
                            <td><input type="text" data-field="end_date" value="<?php echo esc_attr(lab_p_meta($id, 'end_date')); ?>" placeholder="YYYY-MM" pattern="<?php echo esc_attr(LAB_DATE_PATTERN); ?>" style="width:8em"></td>
                            <td><select data-field="role">
                                <?php foreach ($roles as $slug => $label) : ?>
                                    <option value="<?php echo esc_attr($slug); ?>" <?php selected($role, $slug); ?>><?php echo esc_html($label); ?></option>
                                <?php endforeach; ?>
                            </select></td>
                            <td><input type="checkbox" data-field="alumni" <?php checked($alumni); ?>></td>
                            <td><input type="checkbox" data-field="deceased" <?php checked(lab_p_meta($id, 'deceased'), '1'); ?>></td>
                            <td><input type="checkbox" data-field="page" <?php checked(lab_p_meta($id, 'no_page') !== '1'); ?>></td>
                            <td><?php echo $login ? '<span title="' . esc_attr($login) . '">✓ Set</span>' : '—'; ?>
                                <?php if ($login && lab_p_meta($id, 'deceased') !== '1') :
                                    $invited = (int) get_post_meta($id, 'lab_invited', true); ?>
                                    <br><button type="button" class="button button-small" data-invite="invite"
                                        data-confirm="<?php echo esc_attr("Email an invitation to $m->post_title ($login)?"
                                            . ($invited ? ' They were already invited on ' . wp_date('j M Y', $invited) . '.' : '')); ?>"><?php echo $invited ? 'Invite again' : 'Invite'; ?></button>
                                    <?php if ($invited) echo '<br><small>Invited ' . esc_html(wp_date('j M Y', $invited)) . '</small>'; ?>
                                <?php endif; ?></td>
                            <td><?php echo esc_html($public); ?></td>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        <?php endforeach; ?>
    </div>
    <script>
    const box = document.getElementById('lab-overview');
    document.getElementById('lab-search').addEventListener('input', e => {
        const q = e.target.value.toLowerCase();
        box.querySelectorAll('.lab-group').forEach(group => {
            let shown = 0;
            group.querySelectorAll('tbody tr').forEach(row => {
                row.hidden = !row.dataset.search.toLowerCase().includes(q);
                if (!row.hidden) shown++;
            });
            group.hidden = !shown;
        });
    });
    box.addEventListener('click', async e => {
        const el = e.target, field = el.dataset.invite;
        if (!field || (el.dataset.confirm && !confirm(el.dataset.confirm))) return;
        el.disabled = true;
        const body = new URLSearchParams({
            action: 'lab_quick', _ajax_nonce: box.dataset.nonce, id: el.closest('tr')?.dataset.id || 0, field
        });
        const res = await fetch(ajaxurl, { method: 'POST', body }).catch(() => null);
        el.textContent = res && res.ok ? 'Sent' : 'Not sent. Check WP Mail SMTP.';
        if (!res || !res.ok) el.disabled = false;
    });
    box.addEventListener('change', async e => {
        const el = e.target, field = el.dataset.field;
        if (!field) return;
        if (!el.reportValidity()) return;
        el.disabled = true;
        const body = new URLSearchParams({
            action: 'lab_quick', _ajax_nonce: box.dataset.nonce,
            id: el.closest('tr').dataset.id, field,
            value: el.type === 'checkbox' ? (el.checked ? '1' : '') : el.value
        });
        const res = await fetch(ajaxurl, { method: 'POST', body }).catch(() => null);
        if (!res || !res.ok) { alert('Not saved. The page will reload.'); location.reload(); return; }
        if (field === 'page' || field.endsWith('_date')) el.disabled = false; else location.reload();
    });
    </script>
    <?php
}

add_action('wp_ajax_lab_quick', function () {
    check_ajax_referer('lab_quick');
    $id = absint($_POST['id'] ?? 0);
    if (!current_user_can('manage_options')) wp_send_json_error(null, 403);
    if (($_POST['field'] ?? '') === 'invite_test') {
        $me = wp_get_current_user();
        lab_send_invitation($me->user_email, $me->display_name) ? wp_send_json_success() : wp_send_json_error(null, 500);
    }
    if (get_post_type($id) !== 'members') wp_send_json_error(null, 403);
    $value = sanitize_key($_POST['value'] ?? '');
    switch (sanitize_key($_POST['field'] ?? '')) {
        case 'role': lab_members_set_role($id, $value); break;
        case 'alumni': wp_set_object_terms($id, $value ? ['alumni'] : [], 'member_status'); break;
        case 'page': update_post_meta($id, 'member_no_page', $value ? '' : '1'); break;
        case 'deceased': update_post_meta($id, 'member_deceased', $value); break;
        case 'start_date':
        case 'end_date':
            $date = lab_members_clean_date(wp_unslash($_POST['value'] ?? ''));
            if (!lab_valid_date($date)) wp_send_json_error(null, 400);
            update_post_meta($id, 'member_' . sanitize_key($_POST['field']), $date);
            break;
        case 'invite':
            $user = get_userdata((int) get_post_field('post_author', $id));
            if (!$user || !in_array('lab_member', $user->roles, true) || lab_p_meta($id, 'deceased') === '1') wp_send_json_error(null, 400);
            if (!lab_send_invitation($user->user_email, get_the_title($id))) wp_send_json_error(null, 500);
            update_post_meta($id, 'lab_invited', time());
            wp_send_json_success();
        default: wp_send_json_error(null, 400);
    }
    do_action('litespeed_purge_all');
    wp_send_json_success();
});
