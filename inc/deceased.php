<?php
defined('ABSPATH') || exit;

function lab_p_photo($id) {
    $html = has_post_thumbnail($id)
        ? '<div class="lbx-media">' . get_the_post_thumbnail($id, 'medium_large') . '</div>'
        : lab_p_placeholder();
    if (lab_p_meta($id, 'deceased') !== '1') return $html;
    return str_replace('class="lbx-media', 'title="In memoriam" class="lbx-media lbx-deceased', $html);
}

add_action('acf/init', function () {
    acf_add_local_field(['parent' => 'group_lab_admin', 'key' => 'field_lab_deceased',
        'name' => 'member_deceased', 'label' => 'Deceased', 'type' => 'true_false']);
}, 20);
