<?php
/* Lab: links workshop registrations to certificates made with certqr (github.com/abdihere/certificate-qr-generator). */
defined('ABSPATH') || exit;

// The folder that holds find.html, index.html and certs/, whichever of those addresses staff pasted
function lab_cert_base($workshop) {
    $url = strtok(lab_ws_get($workshop, 'certificates'), '?#');
    return $url ? trailingslashit(preg_replace('~/[^/]+\.html?$~i', '', $url)) : '';
}

function lab_cert_links($row) {
    $base = $row->certificate !== '' && $row->attended ? lab_cert_base($row->workshop_id) : '';
    if (!$base) return '';
    return ' <a href="' . esc_url($base . '?id=' . $row->certificate) . '">View certificate</a>'
        . ' <a href="' . esc_url($base . 'certs/' . $row->certificate . '.png') . '" download>Download</a>';
}

function lab_cert_admin($id) {
    $notes = ['nofile' => 'That file could not be read. Upload the people.csv from the generator.',
        'columns' => 'Nothing was changed: the file needs the columns id and registration. Use the people.csv that was made from the certificate list below.'];
    $result = sanitize_key($_GET['certs'] ?? '');
    $note = $notes[$result] ?? '';
    if ($result === 'done') {
        $note = sprintf('%d certificates linked, %d rows skipped.', absint($_GET['linked'] ?? 0), absint($_GET['skipped'] ?? 0))
            . (absint($_GET['skipped'] ?? 0) ? ' Skipped rows have no certificate ID, or belong to someone who is not marked as attended here.' : '')
            . (lab_cert_base($id) ? '' : ' Now fill in Certificate page on the workshop, so people see their links.');
    }
    $list = wp_nonce_url(admin_url('admin-post.php?action=lab_cert_list&workshop=' . $id), 'lab_cert_list');
    return ($note ? '<div class="notice notice-info"><p>' . esc_html($note) . '</p></div>' : '')
        . '<details' . ($note ? ' open' : '') . '><summary><strong>Certificates</strong></summary><ol>'
        . '<li>Mark who attended and save. Then <a href="' . esc_url($list) . '">download the certificate list</a>.</li>'
        . '<li>Load it in the <a href="https://abdihere.github.io/certificate-qr-generator/">certificate generator</a>, make the certificates and upload the site folder.</li>'
        . '<li>Paste the address of find.html into <a href="' . esc_url((string) get_edit_post_link($id)) . '">Certificate page</a> on the workshop.</li>'
        . '<li><form method="post" enctype="multipart/form-data" action="' . esc_url(admin_url('admin-post.php')) . '">'
        . '<input type="hidden" name="action" value="lab_cert_import"><input type="hidden" name="workshop" value="' . (int) $id . '">'
        . wp_nonce_field('lab_cert_import_' . $id, '_wpnonce', true, false)
        . '<label>Upload the people.csv from the generator: <input type="file" name="people" accept=".csv" required></label> '
        . '<button class="button">Link certificates</button></form></li></ol></details>';
}

add_action('admin_post_lab_cert_list', function () {
    check_admin_referer('lab_cert_list');
    if (!current_user_can('edit_others_workshops')) wp_die('Not allowed.');
    $id = absint($_GET['workshop'] ?? 0);
    nocache_headers();
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename=certificate-list-' . $id . '.csv');
    $out = fopen('php://output', 'w');
    fwrite($out, "\xEF\xBB\xBF"); // so Excel reads Persian
    fputcsv($out, ['name', 'id', 'registration'], ',', '"', '\\');
    foreach (lab_ws_rows($id) as $row) {
        if (!$row->attended || $row->status !== 'confirmed') continue;
        // The name is printed as is, so drop a leading formula character instead of quoting it
        fputcsv($out, [ltrim($row->full_name, "=+-@ '"), $row->certificate, $row->id], ',', '"', '\\');
    }
    exit;
});

// [linked, skipped], or null when the needed columns are missing
function lab_cert_import($workshop, $csv) {
    global $wpdb;
    $csv = preg_replace('/^\xEF\xBB\xBF/', '', $csv);
    $first = strtok($csv, "\r\n");
    $sep = ',';
    foreach ([';', "\t"] as $s) if (substr_count($first, $s) > substr_count($first, $sep)) $sep = $s; // Excel in some languages
    $file = fopen('php://temp', 'r+');
    fwrite($file, $csv);
    rewind($file);
    $columns = array_flip(array_map(fn($h) => strtolower(trim((string) $h)), fgetcsv($file, null, $sep, '"', '\\') ?: []));
    if (!isset($columns['id'], $columns['registration'])) return null;
    $rows = array_column(lab_ws_rows($workshop), null, 'id');
    $linked = $skipped = 0;
    while (($line = fgetcsv($file, null, $sep, '"', '\\')) !== false) {
        if ($line === [null]) continue;
        $row = $rows[trim($line[$columns['registration']] ?? '')] ?? null;
        $cert = strtoupper(trim($line[$columns['id']] ?? ''));
        if (!$row || !$row->attended || $row->status !== 'confirmed' || !preg_match('/^[A-Z0-9-]{6,40}$/D', $cert)) {
            $skipped++;
            continue;
        }
        $wpdb->update(lab_ws_table(), ['certificate' => $cert], ['id' => $row->id]);
        $linked++;
    }
    return [$linked, $skipped];
}

add_action('admin_post_lab_cert_import', function () {
    $id = absint($_POST['workshop'] ?? 0);
    check_admin_referer('lab_cert_import_' . $id);
    if (!current_user_can('edit_others_workshops')) wp_die('Not allowed.');
    $tmp = $_FILES['people']['tmp_name'] ?? '';
    $args = ['certs' => 'nofile'];
    if (is_string($tmp) && is_uploaded_file($tmp)) {
        $result = lab_cert_import($id, (string) file_get_contents($tmp));
        $args = $result ? ['certs' => 'done', 'linked' => $result[0], 'skipped' => $result[1]] : ['certs' => 'columns'];
    }
    wp_safe_redirect(add_query_arg($args, admin_url('edit.php?post_type=workshop&page=lab-registrations&workshop=' . $id)));
    exit;
});
