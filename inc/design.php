<?php
/* Lab: the "Lab design" section in Customize. Values are theme mods, so Kadence's own Import/Export carries them too. */
defined('ABSPATH') || exit;

// CSS variable => [label, default, min, max, step, unit, hint]
const LAB_DESIGN = [
    'gutter-wide'    => ['Page side margins', 32, 0, 120, 1, 'px', ''],
    'gutter-phone'   => ['Page side margins on phones', 12, 0, 40, 1, 'px', ''],
    'logo'           => ['Header logo size', 56, 24, 120, 1, 'px', ''],
    'title-width'    => ['Header lab name width', 149, 80, 500, 1, 'px', 'Narrower breaks the name over more lines. The name itself is in Site Identity.'],
    'icon'           => ['Header icon size on computers', 36, 24, 60, 1, 'px', 'Phones keep 44 px, which is easy to tap.'],
    'heading'        => ['Section heading size', 1.2, 0.8, 3, 0.05, 'rem', 'On member pages, the members list and workshops.'],
    'corner'         => ['Corners of cards and photos', 0, 0, 40, 1, 'px', '0 is square.'],
    'card'           => ['Member card width, at least', 240, 140, 500, 5, 'px', 'Smaller fits more cards in a row. Phones always show two.'],
    'cv-width'       => ['Member page width', 1440, 700, 2000, 10, 'px', ''],
    'photo'          => ['Member page photo width', 310, 160, 500, 5, 'px', 'On computers. Tablets use a smaller one.'],
    'name'           => ['Member page name size', 1.25, 0.8, 3, 0.05, 'rem', ''],
    'section-gap'    => ['Space between CV sections', 28, 0, 100, 1, 'px', ''],
    'workshop-width' => ['Workshop pages width', 1200, 700, 2000, 10, 'px', ''],
];

function lab_design_clean($value, $key) {
    [, $default, $min, $max] = LAB_DESIGN[$key];
    return is_numeric($value) ? min($max, max($min, $value + 0)) : $default;
}

function lab_design_css() {
    $css = '';
    foreach (LAB_DESIGN as $key => [, $default, , , , $unit]) {
        $css .= "--lab-$key:" . lab_design_clean(get_theme_mod("lab_$key", $default), $key) . "$unit;";
    }
    return ":root{{$css}}";
}

add_action('customize_register', function ($customize) {
    $customize->add_section('lab_design', ['title' => 'Lab design', 'priority' => 1,
        'description' => 'Sizes and spacing of the member and workshop pages and the header. Colors and fonts are in Colors & Fonts. Empty a box to get its original value back.']);
    foreach (LAB_DESIGN as $key => [$label, $default, $min, $max, $step, $unit, $hint]) {
        $customize->add_setting("lab_$key", ['default' => $default, 'sanitize_callback' => fn($value) => lab_design_clean($value, $key)]);
        $customize->add_control("lab_$key", ['section' => 'lab_design', 'type' => 'number', 'label' => "$label ($unit)", 'description' => $hint,
            'input_attrs' => ['min' => $min, 'max' => $max, 'step' => $step]]);
    }
});

// Runs once per site: puts what this plugin used to force into Kadence's own settings, so they can be changed there.
// The settings from before are kept in the option lab_design_before.
add_action('init', function () {
    if (get_option('lab_design_version') === '1' || !function_exists('Kadence\kadence')) return;
    $mods = get_theme_mods() ?: [];
    add_option('lab_design_before', $mods, '', false);

    foreach (['page', 'members', 'workshop'] as $type) {
        set_theme_mod("{$type}_title", false);
        set_theme_mod("{$type}_layout", 'fullwidth');
        set_theme_mod("{$type}_content_style", 'boxed');
    }
    // Transparent, not "disabled": Kadence leaves its own default shadow on when the setting is disabled
    $none = ['color' => 'rgba(0,0,0,0)', 'hOffset' => 0, 'vOffset' => 0, 'blur' => 0, 'spread' => 0, 'inset' => false, 'disabled' => false];
    set_theme_mod('boxed_shadow', $none);
    set_theme_mod('boxed_grid_shadow', $none);
    // Button colors typed in as fixed values follow the palette when they are the same color
    $palette = json_decode((string) get_option('kadence_global_palette'), true);
    $slugs = array_change_key_case(array_column($palette[$palette['active'] ?? 'palette'] ?? [], 'slug', 'color'));
    foreach ($mods as $key => $colors) {
        if (!str_starts_with($key, 'buttons_') || !is_array($colors)) continue;
        $linked = array_map(fn($c) => is_string($c) ? ($slugs[strtolower($c)] ?? $c) : $c, $colors);
        if ($linked !== $colors) set_theme_mod($key, $linked);
    }
    update_option('lab_design_version', '1');
});
