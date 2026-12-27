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
});

// Admin-only fields on the edit screen
add_action('acf/init', function () {
    $fields = [];
    foreach (['honorific' => ['Honorific', 'text'], 'start_date' => ['Start (YYYY-MM)', 'text'],
        'end_date' => ['End (YYYY-MM)', 'text'], 'lab_work' => ['Role in the lab', 'text'],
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


function lab_members_import_page() {
    if (isset($_POST['lab_import']) && check_admin_referer('lab_import')) {
        $csv = wp_unslash($_POST['csv'] ?? '');
        if (!empty($_FILES['file']['tmp_name']) && is_uploaded_file($_FILES['file']['tmp_name'])) {
            $csv = file_get_contents($_FILES['file']['tmp_name']);
        }
        $result = lab_members_import_csv($csv, !empty($_POST['update']));
        echo '<div class="notice notice-info"><p>' . esc_html($result) . '</p></div>';
    }
    if (isset($_POST['lab_hide']) && check_admin_referer('lab_import')) {
        echo '<div class="notice notice-success"><p>' . (int) lab_hide_emails() . ' email(s) made private.</p></div>';
    }
    ?>
    <div class="wrap">
        <h1>Import members</h1>
        <p><code>email</code> is the private login. <code>public_email</code> is shown on the profile. Only <code>name</code> is required. The first line names the columns, for example:</p>
        <pre>name,role,position,start_date,email
Jane Doe,phd,PhD candidate,2024,jane@example.org</pre>
        <form method="post" enctype="multipart/form-data">
            <?php wp_nonce_field('lab_import'); ?>
            <p><input type="file" name="file" accept=".csv"></p>
            <p><textarea name="csv" rows="6" class="large-text code" placeholder="Or paste CSV here"></textarea></p>
            <p><label><input type="checkbox" name="update" value="1"> Update members with the same name</label></p>
            <button name="lab_import" class="button button-primary">Import</button>
        </form>
        <h2>Fix earlier imports</h2>
        <form method="post">
            <?php wp_nonce_field('lab_import'); ?>
            <p>Turns public emails into private logins and removes them from profiles.</p>
            <button name="lab_hide" class="button" onclick="return confirm('Hide member emails from public profiles?')">Make emails private</button>
        </form>
    </div>
    <?php
}
