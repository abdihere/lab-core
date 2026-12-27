<?php
defined('ABSPATH') || exit;

// "Add Member" instead of "Add Post", for all lab types
add_action('init', function () {
    foreach (lab_post_types() as $slug => [, $name, $one]) {
        add_filter("post_type_labels_$slug", function ($l) use ($name, $one) {
            $l->add_new = $l->add_new_item = "Add $one";
            $l->edit_item = "Edit $one";
            $l->view_item = "View $one";
            $l->all_items = "All $name";
            $l->search_items = "Search $name";
            $l->not_found = "Nothing found";
            return $l;
        });
    }
}, 1);

add_filter('enter_title_here', fn($t, $post) => $post->post_type === 'members' ? 'Full name' : $t, 10, 2);

add_action('add_meta_boxes_members', function () {
    if (!current_user_can('edit_others_members')) return;
    remove_meta_box('authordiv', 'members', 'normal');
    add_meta_box('authordiv', 'Linked user account', 'post_author_meta_box', 'members', 'side');
});

// Admin-only fields on the edit screen
add_action('acf/init', function () {
    $fields = [];
    foreach (['honorific' => ['Honorific', 'text'], 'start_date' => ['Start year', 'text'],
        'end_date' => ['End year', 'text'], 'lab_work' => ['Role in the lab', 'text'],
        'no_page' => ['Hide profile page', 'true_false']] as $key => [$label, $type]) {
        $fields[] = ['key' => "field_lab_$key", 'name' => "member_$key",
            'label' => $label, 'type' => $type];
    }
    acf_add_local_field_group([
        'key' => 'group_lab_admin', 'title' => 'Lab info', 'fields' => $fields,
        'position' => 'acf_after_title',
        'location' => [[
            ['param' => 'post_type', 'operator' => '==', 'value' => 'members'],
            ['param' => 'current_user_role', 'operator' => '==', 'value' => 'administrator'],
        ]],
    ]);
});

add_action('admin_menu', function () {
    $parent = 'edit.php?post_type=members';
    add_submenu_page($parent, 'Members', 'Overview', 'manage_options', 'lab-members', 'lab_members_overview', 0);
    add_submenu_page($parent, 'Import members', 'Import CSV', 'manage_options', 'lab-members-import', 'lab_members_import_page');
});

function lab_members_overview() {
    $titles = lab_members_role_options();
    unset($titles['']);
    $titles += ['none' => 'No role yet', 'alumni' => 'Alumni'];

    $members = get_posts(['post_type' => 'members', 'numberposts' => -1,
        'post_status' => ['publish', 'draft', 'pending', 'private']]);
    usort($members, fn($a, $b) => strcasecmp($a->post_title, $b->post_title));

    $groups = [];
    foreach ($members as $m) {
        $terms = wp_get_post_terms($m->ID, 'member_role', ['fields' => 'slugs']);
        $key = (!is_wp_error($terms) && $terms && isset($titles[$terms[0]])) ? $terms[0] : 'none';
        if (has_term('alumni', 'member_status', $m->ID)) $key = 'alumni';
        $groups[$key][] = $m;
    }
    ?>
    <div class="wrap">
        <h1 class="wp-heading-inline">Members (<?php echo count($members); ?>)</h1>
        <a class="page-title-action" href="<?php echo esc_url(admin_url('post-new.php?post_type=members')); ?>">Add Member</a>
        <p><input type="search" id="lab-search" class="regular-text" placeholder="Search name, position, email..."></p>

        <?php foreach ($titles as $key => $title) :
            if (empty($groups[$key])) continue; ?>
            <div class="lab-group">
                <h2><?php echo esc_html("$title (" . count($groups[$key]) . ')'); ?></h2>
                <table class="widefat striped" style="table-layout:fixed">
                    <thead><tr>
                        <th style="width:60px">Photo</th><th>Name</th><th>Position</th><th>Years</th>
                        <th>Email</th><th>Account</th><th>Missing</th>
                    </tr></thead>
                    <tbody>
                    <?php foreach ($groups[$key] as $m) :
                        $id = $m->ID;
                        $user = get_userdata($m->post_author);
                        $linked = $user && in_array('lab_member', $user->roles, true);
                        $missing = array_keys(array_filter([
                            'photo' => !has_post_thumbnail($id),
                            'position' => !lab_p_meta($id, 'position'),
                            'email' => !lab_p_meta($id, 'email'),
                            'bio' => !lab_p_meta($id, 'bio'),
                        ])); ?>
                        <tr>
                            <td><?php echo get_the_post_thumbnail($id, [48, 48]); ?></td>
                            <td>
                                <strong><a href="<?php echo esc_url(get_edit_post_link($id)); ?>"><?php echo esc_html(lab_p_display_name($id)); ?></a></strong>
                                <?php if ($m->post_status !== 'publish') echo ' — ' . esc_html(ucfirst($m->post_status)); ?>
                                <br><?php if (lab_p_meta($id, 'no_page') === '1') : ?>No public page
                                <?php else : ?><a href="<?php echo esc_url(get_permalink($id)); ?>">View page</a><?php endif; ?>
                            </td>
                            <td><?php echo esc_html(lab_p_meta($id, 'position')); ?></td>
                            <td><?php echo esc_html(lab_p_date_range($id)); ?></td>
                            <td style="word-break:break-all"><?php echo esc_html(lab_p_meta($id, 'email')); ?></td>
                            <td><?php echo esc_html($linked ? $user->user_login : '—'); ?></td>
                            <td><?php echo esc_html($missing ? implode(', ', $missing) : '✓'); ?></td>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        <?php endforeach; ?>
    </div>
    <script>
    document.getElementById('lab-search').addEventListener('input', function () {
        const q = this.value.toLowerCase();
        document.querySelectorAll('.lab-group').forEach(group => {
            let shown = 0;
            group.querySelectorAll('tbody tr').forEach(row => {
                row.hidden = !row.textContent.toLowerCase().includes(q);
                if (!row.hidden) shown++;
            });
            group.hidden = !shown;
        });
    });
    </script>
    <?php
}

function lab_members_import_page() {
    if (isset($_POST['lab_import']) && check_admin_referer('lab_import')) {
        $csv = wp_unslash($_POST['csv'] ?? '');
        if (!empty($_FILES['file']['tmp_name']) && is_uploaded_file($_FILES['file']['tmp_name'])) {
            $csv = file_get_contents($_FILES['file']['tmp_name']);
        }
        $result = lab_members_import_csv($csv, !empty($_POST['update']));
        echo '<div class="notice notice-info"><p>' . esc_html($result) . '</p></div>';
    }
    ?>
    <div class="wrap">
        <h1>Import members</h1>
        <p>Only <code>name</code> is required. The first line names the columns, for example:</p>
        <pre>name,role,position,start_date,email
Jane Doe,phd,PhD candidate,2024,jane@example.org</pre>
        <form method="post" enctype="multipart/form-data">
            <?php wp_nonce_field('lab_import'); ?>
            <p><input type="file" name="file" accept=".csv"></p>
            <p><textarea name="csv" rows="6" class="large-text code" placeholder="Or paste CSV here"></textarea></p>
            <p><label><input type="checkbox" name="update" value="1"> Update members with the same name</label></p>
            <button name="lab_import" class="button button-primary">Import</button>
        </form>
    </div>
    <?php
}
