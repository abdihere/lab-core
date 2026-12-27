<?php
/* Lab: site-wide tweaks (search, 404, layout, header and footer) */

defined( 'ABSPATH' ) || exit;

// Disable front-end search: search URLs become 404.
add_action('template_redirect', function () {
    if (is_search()) {
        global $wp_query;
        $wp_query->set_404();
        status_header(404);
        nocache_headers();
    }
}, 1);
add_filter('get_search_form', '__return_empty_string');

// Show the "404" pattern on missing pages.
add_action('template_redirect', function () {
    if (!is_404()) {
        return;
    }
    $found = get_posts([
        'post_type'   => 'wp_block',
        'title'       => '404',
        'post_status' => 'publish',
        'numberposts' => 1,
    ]);
    if (!$found) {
        return; // No pattern: keep Kadence's default page.
    }
    get_header();
    echo '<div class="lab-404" style="text-align:center;padding:64px 24px">'
        . do_blocks($found[0]->post_content)
        . '</div>';
    get_footer();
    exit;
});

add_filter('kadence_post_layout', function ($layout) {
    $members = is_singular(['member', 'members'])
        || is_post_type_archive(['member', 'members']);

    if (!is_page() && !$members) {
        return $layout; // Leave news posts and other content alone.
    }

    $layout['title']       = 'hide';
    $layout['layout']      = 'fullwidth';
    $layout['boxed']       = 'boxed';
    $layout['transparent'] = 'disable';
    $layout['sidebar']     = 'disable';

    return $layout;
}, 20);

// Replace Kadence's header and footer with synced patterns (IDs from this database).
add_action('wp', function () {
    remove_action('kadence_header', 'Kadence\header_markup');
    remove_action('kadence_footer', 'Kadence\footer_markup');

    add_action('kadence_header', function () {
        echo '<div class="lab-header">' . do_blocks('<!-- wp:block {"ref":1263} /-->') . '</div>';
    });
    add_action('kadence_footer', function () {
        echo '<div class="lab-header">' . do_blocks('<!-- wp:block {"ref":1275} /-->') . '</div>';
    });
});
