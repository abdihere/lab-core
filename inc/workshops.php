<?php
/* Lab: workshop registration. Free = confirmed at once, paid = pending until staff confirm. */
defined('ABSPATH') || exit;

// Language of the workshop page: the ?wlang= switch, else the site language
function lab_lang($set = null) {
    static $lang = null;
    if ($set === 'en' || $set === 'fa') $lang = $set;
    if ($lang) return $lang;
    $q = sanitize_key($_GET['wlang'] ?? '');
    if ($q === 'en' || $q === 'fa') return $q;
    return strpos(get_locale(), 'fa') === 0 ? 'fa' : 'en';
}

function lab_t($en, $fa) {
    return lab_lang() === 'fa' ? $fa : $en;
}

// Persian field when reading in Persian, falling back to the other language
function lab_ws_text($id, $key) {
    $en = lab_ws_get($id, $key);
    $fa = lab_ws_get($id, $key . '_fa');
    return lab_lang() === 'fa' ? ($fa ?: $en) : ($en ?: $fa);
}

function lab_digits($text) {
    return lab_lang() === 'fa'
        ? str_replace(range(0, 9), ['۰', '۱', '۲', '۳', '۴', '۵', '۶', '۷', '۸', '۹'], (string) $text)
        : (string) $text;
}

// Jalali in Persian (needs PHP intl), Gregorian in English
function lab_date($value, $short = false) {
    if ($value === '') return '';
    $date = date_create_immutable($value, new DateTimeZone('UTC'));
    if (!$date) return $value;
    if (lab_lang() === 'fa' && class_exists('IntlDateFormatter')) {
        $f = new IntlDateFormatter('fa_IR@calendar=persian', IntlDateFormatter::FULL, IntlDateFormatter::NONE,
            'UTC', IntlDateFormatter::TRADITIONAL, $short ? 'd MMMM' : 'EEEE d MMMM y، HH:mm');
        return $f->format($date);
    }
    return $date->format($short ? 'j M' : 'l, j F Y, H:i');
}

function lab_ws_fee($id) {
    return (int) lab_ws_get($id, 'fee');
}

function lab_ws_table() {
    global $wpdb;
    return $wpdb->prefix . 'lab_registrations';
}

// With Polylang, both language versions share one registration list
function lab_ws_id($id) {
    if (function_exists('pll_get_post') && function_exists('pll_default_language')) {
        return pll_get_post($id, pll_default_language()) ?: $id;
    }
    return $id;
}

add_action('init', function () {
    if (get_option('lab_db_version') === '2') return;
    global $wpdb;
    require_once ABSPATH . 'wp-admin/includes/upgrade.php';
    $table = lab_ws_table();
    dbDelta("CREATE TABLE $table (
        id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
        workshop_id bigint(20) unsigned NOT NULL,
        user_id bigint(20) unsigned NOT NULL,
        full_name varchar(190) NOT NULL,
        status varchar(20) NOT NULL,
        attended tinyint(1) NOT NULL DEFAULT 0,
        certificate varchar(40) NOT NULL DEFAULT '',
        created datetime NOT NULL,
        PRIMARY KEY  (id),
        UNIQUE KEY person (workshop_id,user_id)
    ) " . $wpdb->get_charset_collate() . ';');
    if ($wpdb->get_var("SHOW COLUMNS FROM $table LIKE 'certificate'")) {
        update_option('lab_db_version', '2');
    }
});

add_action('acf/init', function () {
    $f = fn($name, $label, $type, $extra = []) => ['key' => "field_lab_ws_$name",
        'name' => "workshop_$name", 'label' => $label, 'type' => $type] + $extra;
    $tab = fn($key, $label) => ['key' => "field_lab_ws_tab_$key", 'label' => $label, 'type' => 'tab'];
    $editor = ['toolbar' => 'basic', 'media_upload' => 0];
    $rtl = ['wrapper' => ['class' => 'lab-rtl']];

    acf_add_local_field_group(['key' => 'group_lab_workshop', 'title' => 'Workshop',
        'position' => 'acf_after_title',
        'location' => [[['param' => 'post_type', 'operator' => '==', 'value' => 'workshop']]],
        'fields' => [
            $tab('details', 'Details'),
            $f('start', 'Date and time', 'date_time_picker', ['return_format' => 'Y-m-d H:i:s']),
            $f('deadline', 'Last day to register', 'date_picker', ['instructions' => 'Empty = no deadline']),
            $f('capacity', 'Seats', 'number', ['instructions' => 'Empty = unlimited']),
            $f('fee', 'Fee (toman)', 'number', ['instructions' => 'Empty = free']),
            $f('certificates', 'Certificate page', 'url', ['instructions' => 'The address of find.html, once certificates are uploaded']),
            $tab('en', 'English'),
            $f('place', 'Location', 'text'),
            $f('about', 'Description', 'wysiwyg', $editor),
            $f('payment', 'Payment instructions', 'textarea'),
            $tab('fa', 'فارسی'),
            $f('title_fa', 'عنوان', 'text', $rtl),
            $f('place_fa', 'مکان', 'text', $rtl),
            $f('about_fa', 'توضیحات', 'wysiwyg', $editor),
            $f('payment_fa', 'راهنمای پرداخت', 'textarea', $rtl),
        ]]);
});

add_action('admin_head', function () {
    echo '<style>.lab-rtl input, .lab-rtl textarea { direction: rtl; }</style>';
});
add_filter('enter_title_here', fn($t, $post) => $post->post_type === 'workshop' ? 'Title (English)' : $t, 10, 2);

add_filter('the_title', function ($title, $id = 0) {
    if (is_admin() || get_post_type($id) !== 'workshop' || lab_lang() !== 'fa') return $title;
    return lab_ws_get(lab_ws_id($id), 'title_fa') ?: $title;
}, 10, 2);

function lab_ws_get($id, $key) {
    return trim((string) get_post_meta($id, "workshop_$key", true));
}

function lab_ws_taken($id) {
    global $wpdb;
    return (int) $wpdb->get_var($wpdb->prepare(
        'SELECT COUNT(*) FROM ' . lab_ws_table() . " WHERE workshop_id = %d AND status <> 'cancelled'", $id));
}

function lab_ws_row($id, $user) {
    global $wpdb;
    return $wpdb->get_row($wpdb->prepare(
        'SELECT * FROM ' . lab_ws_table() . ' WHERE workshop_id = %d AND user_id = %d', $id, $user));
}

function lab_ws_closed($id) {
    $start = lab_ws_get($id, 'start');
    if ($start !== '' && $start < current_time('mysql')) return true;
    $deadline = str_replace('-', '', lab_ws_get($id, 'deadline')); // stored as Ymd
    return $deadline !== '' && current_time('Ymd') > $deadline;
}

function lab_ws_mail($user_id, $workshop_id, $status) {
    $user = get_userdata($user_id);
    if (!$user) return;
    lab_lang(get_user_meta($user_id, 'lab_lang', true)); // the language they registered in
    $id = lab_ws_id($workshop_id);
    $title = (lab_lang() === 'fa' ? lab_ws_get($id, 'title_fa') : '')
        ?: wp_specialchars_decode(get_post_field('post_title', $workshop_id));
    $text = $status === 'confirmed'
        ? lab_t('Your registration is confirmed.', 'ثبت‌نام شما تأیید شد.')
        : lab_t('Your registration is waiting for payment confirmation.', 'ثبت‌نام شما در انتظار تأیید پرداخت است.')
            . "\n\n" . lab_ws_text($id, 'payment');
    wp_mail($user->user_email, $title, $title . "\n" . lab_date(lab_ws_get($id, 'start')) . "\n\n" . $text
        . "\n\n" . add_query_arg('wlang', lab_lang(), get_permalink($workshop_id)));
}

/* ---------- Workshop page ---------- */
add_filter('body_class', function ($classes) {
    if ((is_singular('workshop') || is_post_type_archive('workshop')) && lab_lang() === 'fa') $classes[] = 'lab-fa';
    return $classes;
});
add_action('template_redirect', function () {
    if (is_singular('workshop') || is_post_type_archive('workshop')) {
        do_action('litespeed_control_set_nocache', 'workshop registration');
    }
});

function lab_ws_fee_text($id) {
    $fee = lab_ws_fee($id);
    return $fee ? lab_digits(number_format($fee)) . lab_t(' toman', ' تومان') : lab_t('Free', 'رایگان');
}

function lab_ws_full($id) {
    $capacity = (int) lab_ws_get($id, 'capacity');
    return $capacity && lab_ws_taken($id) >= $capacity;
}

function lab_ws_open_tag($class) {
    return '<div class="lab-workshop ' . $class . '" lang="' . lab_lang() . '" dir="' . (lab_lang() === 'fa' ? 'rtl' : 'ltr') . '">';
}

function lab_ws_switch($url) {
    $other = lab_lang() === 'fa' ? 'en' : 'fa';
    return '<a lang="' . $other . '" href="' . esc_url(add_query_arg('wlang', $other, $url)) . '">'
        . ($other === 'fa' ? 'فارسی' : 'English') . '</a>';
}

function lab_ws_card($post) {
    $id = lab_ws_id($post->ID);
    $start = lab_ws_get($id, 'start');
    $capacity = (int) lab_ws_get($id, 'capacity');
    $closed = lab_ws_closed($id);
    $full = lab_ws_full($id);
    $status = $closed ? lab_t('Registration closed', 'پایان مهلت ثبت‌نام')
        : ($full ? lab_t('Full', 'تکمیل ظرفیت')
        : ($capacity ? lab_digits($capacity - lab_ws_taken($id)) . lab_t(' seats left', ' جای خالی') : lab_t('Open', 'در حال ثبت‌نام')));
    $title = get_the_title($post);
    $url = add_query_arg('wlang', lab_lang(), get_permalink($post));
    $image = get_the_post_thumbnail($post, 'medium_large', ['alt' => '']);
    $details = array_filter([lab_ws_text($id, 'place'), lab_ws_fee_text($id)]);

    return '<article class="lab-ws-card"><div class="lab-ws-photo">'
        . ($image ?: '<span>' . esc_html($start !== '' ? lab_date($start, true) : lab_t('Workshop', 'کارگاه')) . '</span>') . '</div>'
        . '<div class="lab-ws-text">'
        . ($start !== '' ? '<p class="lab-ws-date">' . esc_html(lab_date($start)) . '</p>' : '')
        . '<h3>' . esc_html($title) . '</h3><p>' . esc_html(implode(' · ', $details)) . '</p>'
        . '<div class="lab-ws-foot"><strong>' . esc_html($status) . '</strong><a class="button' . ($closed || $full ? ' button-style-outline' : '')
        . '" href="' . esc_url($url) . '" aria-label="' . esc_attr(($closed || $full ? lab_t('Details', 'جزئیات') : lab_t('Register', 'ثبت‌نام')) . ': ' . $title) . '">'
        . esc_html($closed || $full ? lab_t('Details', 'جزئیات') : lab_t('Register', 'ثبت‌نام')) . '</a></div></div></article>';
}

// The workshops list: upcoming by date, then past, newest first
add_action('template_redirect', function () {
    if (!is_post_type_archive('workshop') || is_feed()) return;
    $upcoming = $past = [];
    foreach (get_posts(['post_type' => 'workshop', 'numberposts' => -1]) as $post) {
        $start = lab_ws_get(lab_ws_id($post->ID), 'start');
        if ($start !== '' && $start < current_time('Y-m-d')) $past["$start $post->ID"] = $post;
        else $upcoming[($start ?: '9999') . " $post->ID"] = $post;
    }
    ksort($upcoming);
    krsort($past);

    get_header();
    echo lab_ws_open_tag('lab-ws-list') . '<p class="lab-ws-top">' . lab_ws_switch(get_post_type_archive_link('workshop')) . '</p>'
        . '<h1 class="page-title">' . esc_html(lab_t('Workshops', 'کارگاه‌ها')) . '</h1>'
        . '<h2>' . esc_html(lab_t('Upcoming', 'پیش رو')) . '</h2>'
        . ($upcoming ? '<div class="lab-ws-grid">' . implode('', array_map('lab_ws_card', $upcoming)) . '</div>'
            : '<p>' . esc_html(lab_t('No workshops are planned right now.', 'در حال حاضر کارگاهی برنامه‌ریزی نشده است.')) . '</p>');
    if ($past) {
        echo '<h2>' . esc_html(lab_t('Past workshops', 'کارگاه‌های گذشته')) . '</h2><ul class="lab-ws-past">';
        foreach ($past as $post) {
            echo '<li><a href="' . esc_url(add_query_arg('wlang', lab_lang(), get_permalink($post))) . '">' . esc_html(get_the_title($post))
                . '</a><span>' . esc_html(lab_date(lab_ws_get(lab_ws_id($post->ID), 'start'))) . '</span></li>';
        }
        echo '</ul>';
    }
    echo '</div>';
    get_footer();
    exit;
}, 20);

add_filter('the_content', function ($content) {
    if (!is_singular('workshop') || !in_the_loop() || !is_main_query() || post_password_required()) {
        return $content;
    }
    $id = lab_ws_id(get_the_ID());
    $fee = lab_ws_fee($id);
    $capacity = (int) lab_ws_get($id, 'capacity');

    $link = add_query_arg('wlang', lab_lang(), get_permalink());
    $about = lab_ws_text($id, 'about');
    if ($about !== '') $content = wp_kses_post($about);

    $image = get_the_post_thumbnail(null, 'large', ['alt' => '']);
    $all = add_query_arg('wlang', lab_lang(), get_post_type_archive_link('workshop'));

    // Most pictures are upright posters: shown whole beside the text, and the full size opens on tap
    [$full, $width, $height] = wp_get_attachment_image_src(get_post_thumbnail_id(), 'full') ?: ['', 0, 0];
    $text = ($image ? '<a class="lab-ws-photo' . ($height > $width ? ' is-tall' : '') . '" href="' . esc_url($full) . '" aria-label="'
        . esc_attr(lab_t('Open the full-size picture', 'دیدن تصویر در اندازهٔ کامل')) . '">' . $image . '</a>' : '')
        . (trim($content) !== '' ? '<h2>' . esc_html(lab_t('About', 'درباره')) . '</h2>' . $content : '');
    $top = lab_ws_open_tag('lab-ws-page') . '<p class="lab-ws-top"><a href="' . esc_url($all) . '">'
        . esc_html(lab_t('All workshops', 'همهٔ کارگاه‌ها')) . '</a>' . lab_ws_switch(get_permalink()) . '</p>'
        . '<h1 class="entry-title">' . esc_html(get_the_title()) . '</h1><div class="lab-ws-cols"><aside>';
    // The box comes first in the page, so phones show it above the description
    $end = '</aside><div class="lab-ws-about">' . $text . '</div></div></div>';

    $html = $top . '<dl>';
    foreach ([
        lab_t('Date', 'تاریخ') => lab_date(lab_ws_get($id, 'start')),
        lab_t('Location', 'مکان') => lab_ws_text($id, 'place'),
        lab_t('Fee', 'هزینه') => lab_ws_fee_text($id),
        lab_t('Seats left', 'ظرفیت باقی‌مانده') => $capacity && !lab_ws_closed($id) ? lab_digits(max(0, $capacity - lab_ws_taken($id))) : '',
    ] as $label => $value) {
        if ($value !== '') $html .= '<div><dt>' . esc_html($label) . '</dt><dd>' . esc_html($value) . '</dd></div>';
    }
    $html .= '</dl>';

    $certificates = lab_cert_base($id);
    if ($certificates) {
        $html .= '<p><a href="' . esc_url($certificates . 'find.html') . '">' . esc_html(lab_t('Find your certificate', 'گواهی خود را پیدا کنید')) . '</a></p>';
    }

    $messages = [
        'confirmed' => lab_t('You are registered.', 'ثبت‌نام انجام شد.'),
        'pending'   => lab_t('Registered. Please send your payment receipt.', 'ثبت‌نام شد. لطفاً رسید پرداخت را ارسال کنید.'),
        'cancelled' => lab_t('Registration cancelled.', 'ثبت‌نام لغو شد.'),
        'full'      => lab_t('This workshop is full.', 'ظرفیت کارگاه تکمیل است.'),
        'error'     => lab_t('Something went wrong. Please try again.', 'خطایی رخ داد. دوباره تلاش کنید.'),
    ];
    $msg = sanitize_key($_GET['lab_msg'] ?? '');
    if (isset($messages[$msg])) $html .= '<p role="status"><strong>' . esc_html($messages[$msg]) . '</strong></p>';

    $stopped = lab_ws_closed($id) ? lab_t('Registration is closed.', 'مهلت ثبت‌نام تمام شده است.')
        : (lab_ws_full($id) ? $messages['full'] : '');

    if (!is_user_logged_in()) {
        if ($stopped) return $html . '<p>' . esc_html($stopped) . '</p>' . $end;
        $html .= '<p><a class="button" href="' . esc_url(wp_login_url($link)) . '">' . esc_html(lab_t('Register', 'ثبت‌نام')) . '</a></p><p class="lab-ws-note">'
            . esc_html(lab_t('You need to sign in to register.', 'برای ثبت‌نام باید وارد شوید.'));
        if (get_option('users_can_register')) {
            $html .= ' <a href="' . esc_url(wp_registration_url()) . '">' . esc_html(lab_t('Create an account', 'ساخت حساب')) . '</a>';
        }
        return $html . '</p>' . $end;
    }

    $row = lab_ws_row($id, get_current_user_id());
    $form = '<form method="post" action="' . esc_url(admin_url('admin-post.php')) . '">'
        . '<input type="hidden" name="action" value="lab_register">'
        . '<input type="hidden" name="lang" value="' . lab_lang() . '">'
        . '<input type="hidden" name="workshop" value="' . (int) get_the_ID() . '">'
        . wp_nonce_field('lab_register_' . get_the_ID(), '_wpnonce', true, false);

    if ($row && $row->status !== 'cancelled') {
        $html .= '<p>' . esc_html($row->status === 'confirmed'
            ? lab_t('Your registration is confirmed.', 'ثبت‌نام شما تأیید شده است.')
            : lab_t('Waiting for payment confirmation.', 'در انتظار تأیید پرداخت.')) . '</p>';
        if ($row->status === 'pending') $html .= wpautop(esc_html(lab_ws_text($id, 'payment')));
        // Confirmed paid places need support, because of refunds
        if (!$row->attended && ($row->status === 'pending' || !$fee)) {
            $html .= $form . '<button type="submit" name="do" value="cancel">' . esc_html(lab_t('Cancel registration', 'لغو ثبت‌نام')) . '</button></form>';
        }
    } elseif ($stopped) {
        if ($msg !== 'full') $html .= '<p>' . esc_html($stopped) . '</p>';
    } else {
        $html .= $form . '<p><label>' . esc_html(lab_t('Full name (as it should appear on your certificate)', 'نام کامل (مطابق گواهی)'))
            . '<br><input type="text" name="full_name" required maxlength="190" value="' . esc_attr(wp_get_current_user()->display_name) . '"></label></p>'
            . '<button type="submit" name="do" value="register">' . esc_html(lab_t('Register', 'ثبت‌نام')) . '</button></form>';
    }
    return $html . $end;
}, 20);

add_action('admin_post_lab_register', function () {
    global $wpdb;
    $post = absint($_POST['workshop'] ?? 0);
    check_admin_referer('lab_register_' . $post);
    if (get_post_type($post) !== 'workshop' || get_post_status($post) !== 'publish') wp_die('Invalid workshop.');

    lab_lang(sanitize_key($_POST['lang'] ?? ''));
    $id = lab_ws_id($post);
    $user = get_current_user_id();
    $row = lab_ws_row($id, $user);
    update_user_meta($user, 'lab_lang', lab_lang());
    $fee = lab_ws_fee($id);
    $result = 'error';

    if (($_POST['do'] ?? '') === 'cancel') {
        if ($row && !$row->attended && ($row->status === 'pending' || !$fee)) {
            $wpdb->update(lab_ws_table(), ['status' => 'cancelled'], ['id' => $row->id]);
            $result = 'cancelled';
        }
    } else {
        $name = sanitize_text_field(wp_unslash($_POST['full_name'] ?? ''));
        $lock = "lab_ws_$id"; // stops two people taking the last seat
        if ($name !== '' && !lab_ws_closed($id)
            && $wpdb->get_var($wpdb->prepare('SELECT GET_LOCK(%s, 5)', $lock)) === '1') {
            $row = lab_ws_row($id, $user);
            $capacity = (int) lab_ws_get($id, 'capacity');
            if ($row && $row->status !== 'cancelled') {
                $result = $row->status;
            } elseif ($capacity && lab_ws_taken($id) >= $capacity) {
                $result = 'full';
            } else {
                $status = $fee ? 'pending' : 'confirmed';
                $data = ['workshop_id' => $id, 'user_id' => $user, 'full_name' => $name,
                    'status' => $status, 'attended' => 0, 'created' => current_time('mysql')];
                $ok = $row ? $wpdb->update(lab_ws_table(), $data, ['id' => $row->id])
                    : $wpdb->insert(lab_ws_table(), $data);
                if ($ok !== false) {
                    $result = $status;
                    lab_ws_mail($user, $post, $status);
                }
            }
            $wpdb->get_var($wpdb->prepare('SELECT RELEASE_LOCK(%s)', $lock));
        }
    }
    wp_safe_redirect(add_query_arg(['lab_msg' => $result, 'wlang' => lab_lang()], get_permalink($post)));
    exit;
});

/* ---------- Staff: registrations ---------- */
add_action('admin_menu', function () {
    add_submenu_page('edit.php?post_type=workshop', 'Registrations', 'Registrations',
        'edit_others_workshops', 'lab-registrations', 'lab_ws_admin');
});

function lab_ws_rows($id) {
    global $wpdb;
    return $wpdb->get_results($wpdb->prepare(
        'SELECT * FROM ' . lab_ws_table() . ' WHERE workshop_id = %d ORDER BY created', $id));
}

function lab_ws_admin() {
    global $wpdb;
    $id = absint($_GET['workshop'] ?? 0);
    $statuses = ['pending' => 'Pending', 'confirmed' => 'Confirmed', 'cancelled' => 'Cancelled'];

    if ($id && isset($_POST['rows']) && check_admin_referer('lab_rows_' . $id)) {
        foreach (lab_ws_rows($id) as $row) {
            if (!isset($_POST['rows'][$row->id])) continue;
            $data = (array) $_POST['rows'][$row->id];
            $status = sanitize_key($data['status'] ?? '');
            if (!isset($statuses[$status])) continue;
            $wpdb->update(lab_ws_table(), ['status' => $status, 'attended' => empty($data['attended']) ? 0 : 1], ['id' => $row->id]);
            if ($status === 'confirmed' && $row->status !== 'confirmed') lab_ws_mail($row->user_id, $id, $status);
        }
        echo '<div class="notice notice-success"><p>Saved.</p></div>';
    }

    $workshops = get_posts(['post_type' => 'workshop', 'numberposts' => -1, 'post_status' => ['publish', 'draft', 'private']]);
    echo '<div class="wrap"><h1>Registrations</h1><form method="get">'
        . '<input type="hidden" name="post_type" value="workshop"><input type="hidden" name="page" value="lab-registrations">'
        . '<select name="workshop"><option value="0">Choose a workshop</option>';
    foreach ($workshops as $w) {
        echo '<option value="' . (int) $w->ID . '" ' . selected($id, $w->ID, false) . '>' . esc_html($w->post_title) . '</option>';
    }
    echo '</select> <button class="button">Show</button></form>';

    if ($id) {
        $export = wp_nonce_url(admin_url('admin-post.php?action=lab_export&workshop=' . $id), 'lab_export');
        echo '<p>Seats taken: ' . (int) lab_ws_taken($id) . ' | <a href="' . esc_url($export) . '">Export CSV</a></p>' . lab_cert_admin($id) . '<form method="post">';
        wp_nonce_field('lab_rows_' . $id);
        echo '<table class="widefat striped"><thead><tr><th>Name</th><th>Email</th><th>Date</th><th>Status</th><th>Attended</th><th>Certificate</th></tr></thead><tbody>';
        foreach (lab_ws_rows($id) as $row) {
            $user = get_userdata($row->user_id);
            echo '<tr><td>' . esc_html($row->full_name) . '</td><td>' . esc_html($user ? $user->user_email : '') . '</td><td>'
                . esc_html($row->created) . '</td><td><select name="rows[' . (int) $row->id . '][status]">';
            foreach ($statuses as $key => $label) {
                echo '<option value="' . esc_attr($key) . '" ' . selected($row->status, $key, false) . '>' . esc_html($label) . '</option>';
            }
            echo '</select></td><td><input type="checkbox" value="1" name="rows[' . (int) $row->id . '][attended]" ' . checked($row->attended, 1, false) . '></td><td>'
                . esc_html($row->certificate ?: '—') . '</td></tr>';
        }
        echo '</tbody></table><p><button class="button button-primary">Save</button></p></form>';
    }
    echo '</div>';
}

add_action('admin_post_lab_export', function () {
    check_admin_referer('lab_export');
    if (!current_user_can('edit_others_workshops')) wp_die('Not allowed.');
    $id = absint($_GET['workshop'] ?? 0);
    nocache_headers();
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename=registrations-' . $id . '.csv');
    $out = fopen('php://output', 'w');
    fwrite($out, "\xEF\xBB\xBF"); // so Excel reads Persian
    fputcsv($out, ['name', 'email', 'status', 'attended', 'date'], ',', '"', '\\');
    foreach (lab_ws_rows($id) as $row) {
        $user = get_userdata($row->user_id);
        $line = [$row->full_name, $user ? $user->user_email : '', $row->status, $row->attended, $row->created];
        // stop spreadsheet formula injection
        $line = array_map(fn($v) => preg_match('/^[=+\-@]/', (string) $v) ? "'" . $v : $v, $line);
        fputcsv($out, $line, ',', '"', '\\');
    }
    exit;
});
