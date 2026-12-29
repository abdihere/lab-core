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

    if (!is_page() && !$members && !is_singular('workshop')) {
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

// Search is off, so Kadence's empty-page text must not suggest it.
add_filter('gettext_kadence', function ($translation, $text) {
    return str_ends_with($text, 'Perhaps searching can help.') ? 'Nothing has been published here yet.' : $translation;
}, 10, 2);

// Title, text and image that Telegram, LinkedIn and search engines show for a link.
add_action('wp_head', function () {
    if (is_404()) return;
    $id = is_singular() ? get_queried_object_id() : 0;
    $text = '';
    if (is_singular('members')) {
        $text = lab_p_meta($id, 'bio') ?: lab_p_meta($id, 'position');
    } elseif (is_singular('workshop')) {
        $text = lab_ws_text($id, 'about');
    } elseif ($id && preg_match_all('~<p[^>]*>(.+?)</p>~s', get_post_field('post_content', $id), $found)) {
        $text = $found[1][0];
    }
    $text = wp_trim_words(strip_shortcodes(wp_strip_all_tags(str_replace('<', ' <', $text))), 30) ?: get_bloginfo('description') ?: get_bloginfo('name');
    [$image, $width, $height] = wp_get_attachment_image_src(($id ? get_post_thumbnail_id($id) : 0) ?: get_theme_mod('custom_logo'), 'large') ?: ['', 0, 0];
    $url = $id ? get_permalink($id) : (is_post_type_archive() ? get_post_type_archive_link(get_query_var('post_type')) : '');

    printf('<meta name="description" content="%s">' . "\n", esc_attr($text));
    $tags = ['type' => 'website', 'site_name' => get_bloginfo('name'), 'title' => wp_get_document_title(),
        'description' => $text, 'image' => $image, 'image:width' => $width, 'image:height' => $height, 'url' => $url];
    foreach (array_filter($tags) as $name => $value) {
        printf('<meta property="og:%s" content="%s">' . "\n", $name, esc_attr($value));
    }
}, 5);
