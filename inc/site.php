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

// A synced pattern (Appearance > Patterns) found by its title, so it works on any site
function lab_pattern($title) {
    $found = get_posts(['post_type' => 'wp_block', 'title' => $title, 'post_status' => 'publish', 'numberposts' => 1]);
    return $found ? '<!-- wp:block {"ref":' . $found[0]->ID . '} /-->' : '';
}

// Show the "404" pattern on missing pages.
add_action('template_redirect', function () {
    if (!is_404()) {
        return;
    }
    $pattern = lab_pattern('404');
    if (!$pattern) {
        return; // No pattern: keep Kadence's default page.
    }
    get_header();
    echo '<div class="lab-404">'
        . do_blocks($pattern)
        . '</div>';
    get_footer();
    exit;
});

// Replace Kadence's header and footer with the synced patterns "Header" and "Footer", if they exist.
add_action('wp', function () {
    foreach (['header' => 'Header', 'footer' => 'Footer'] as $part => $title) {
        $pattern = lab_pattern($title);
        if (!$pattern) continue;
        remove_action("kadence_$part", "Kadence\\{$part}_markup");
        add_action("kadence_$part", function () use ($pattern) {
            echo '<div class="lab-header">' . do_blocks($pattern) . '</div>';
        });
    }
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
