<?php
/**
 * Builds a mega menu the way UberMenu stores one and checks its conversion to a Navigation block.
 *
 *   wp eval-file tests/check-menu-shortcode.php <output-dir>
 *   node tests/validate-blocks.cjs --wp=/path/to/wordpress <output-dir>
 *
 * Creates two temporary menus and removes them, and the Navigation menu made from them, at the end.
 */

defined('ABSPATH') || exit;

$out = rtrim($args[0] ?? '', '/');
if ($out === '' || !wp_mkdir_p($out)) {
    WP_CLI::error('Usage: wp eval-file tests/check-menu-shortcode.php <output-dir>');
}
$add = static function (int $menu, string $title, int $parent = 0, string $uber = '', array $settings = [], string $url = 'https://example.org/') {
    $id = wp_update_nav_menu_item($menu, 0, ['menu-item-title' => $title, 'menu-item-url' => $url . sanitize_title($title), 'menu-item-status' => 'publish', 'menu-item-type' => 'custom', 'menu-item-parent-id' => $parent]);
    if ($uber !== '') {
        update_post_meta($id, '_menu_item_object', 'ubermenu-custom');
        update_post_meta($id, '_ubermenu_custom_item_type', $uber);
    }
    if ($settings) {
        update_post_meta($id, '_ubermenu_settings', $settings);
    }
    return $id;
};
$segment = wp_create_nav_menu('SWP test segment ' . wp_rand());
$add($segment, 'Segment link');
$menu = wp_create_nav_menu('SWP test mega ' . wp_rand());
$add($menu, 'Home');
$products = $add($menu, 'Products', 0, '', ['icon' => 'fas fa-box']);
$row = $add($menu, 'Row', $products, 'row');
$col1 = $add($menu, 'Column', $row, 'column');
$heading = $add($menu, 'Compute', $col1);
$add($menu, 'Virtual machines', $heading);
$add($menu, 'Containers', $heading);
$col2 = $add($menu, 'Column', $row, 'column');
$add($menu, 'Promo', $col2, 'custom_content', ['custom_content' => '<p>Promo text</p>']);
$add($menu, 'Latest', $col2, 'dynamic_posts');
$add($menu, 'Included', 0, 'menu_segment', ['menu_segment' => $segment]);
$add($menu, 'Docs (no link)', 0, '', ['disable_link' => 'on']);

$converter = new SWP_BB_Converter();
$result = $converter->convert_module(['type' => 'html', 'html' => '[ubermenu config_id="main" menu="' . $menu . '"]']);
$ref = preg_match('/"(?:navigationRef|ref)":(\d+)/', $result['markup'], $m) ? (int)$m[1] : 0;
$nav = $ref ? (string)get_post_field('post_content', $ref) : '';
file_put_contents($out . '/navigation-block.html', $result['markup']);
file_put_contents($out . '/navigation-menu.html', $nav);
$rendered = do_blocks($result['markup']);

// UberMenu numbers each menu it draws, so two renderings differ in their ids and nothing else.
$sameApartFromIds = static fn(string $html): string => preg_replace('/\s+/', ' ', preg_replace('/(id|aria-controls|data-ubermenu-target|for)="[^"]*"/', '', $html));
$checks = [
    'the shortcode became the Menu block with a Navigation menu behind it' => strpos($result['markup'], '<!-- wp:starterwp/menu ') === 0 && $ref > 0 && strpos($result['markup'], '"menu":' . $menu) !== false,
    'with the menu plugin active the block shows that plugin\'s menu; without it, core Navigation' => shortcode_exists('ubermenu')
        ? strpos($rendered, 'is-provider-ubermenu') !== false && strpos($sameApartFromIds($rendered), trim($sameApartFromIds(do_shortcode('[ubermenu config_id="main" menu="' . $menu . '"]')))) !== false
        : strpos($rendered, 'is-fallback') !== false && strpos($rendered, 'wp-block-navigation') !== false,
    'the "navigation" mode gives a plain Navigation block' => (static function () use ($menu) { add_filter('swp_bb_menu_conversion', $f = static fn() => 'navigation'); $r = (new SWP_BB_Converter())->convert_module(['type' => 'html', 'html' => '[ubermenu menu="' . $menu . '"]']); remove_filter('swp_bb_menu_conversion', $f); return strpos($r['markup'], '<!-- wp:navigation ') === 0; })(),
    'every link label is in the Navigation menu' => !array_filter(['Home', 'Products', 'Compute', 'Virtual machines', 'Containers', 'Segment link', 'Docs (no link)'], static fn($t) => strpos($nav, '"label":"' . $t . '"') === false),
    'the rendered menu shows the links' => !array_filter(['Home', 'Products', 'Virtual machines', 'Containers'], static fn($t) => strpos($rendered, $t) === false),
    'rows and columns are not links' => strpos($nav, '"label":"Row"') === false && strpos($nav, '"label":"Column"') === false,
    'Products is a submenu holding Compute, which holds its two links' => (bool)preg_match('/navigation-submenu \{"label":"Products".*navigation-submenu \{"label":"Compute".*"label":"Virtual machines".*"label":"Containers"/s', $nav),
    'the segment menu was included' => strpos($nav, '"label":"Segment link"') !== false && strpos($nav, '"label":"Included"') === false,
    'an item with its link turned off has no url' => (bool)preg_match('/\{"label":"Docs \(no link\)","kind":"custom"/', $nav),
    'custom content and the automatic post list are reported' => count(preg_grep('/custom content|automatic list of posts/', $result['report']['unconverted'])) === 2,
    'icons and flattening are noted' => count(preg_grep('/icons|drop-down/', $result['report']['notes'])) === 2 && count(preg_grep('/keeps its UberMenu design/', $result['report']['notes'])) === 1,
    'an unknown menu keeps the shortcode and is reported' => strpos($converter->convert_module(['type' => 'html', 'html' => '[ubermenu menu="999999"]'])['markup'], '<!-- wp:shortcode -->') === 0,
    'other shortcodes are untouched' => strpos($converter->convert_module(['type' => 'html', 'html' => '[videopress abc]'])['markup'], '[videopress abc]') !== false,
];
wp_delete_nav_menu($menu);
wp_delete_nav_menu($segment);
if ($ref) {
    wp_delete_post($ref, true);
}
$failed = 0;
foreach ($checks as $label => $ok) {
    WP_CLI::log(($ok ? 'ok    ' : 'FAIL  ') . $label);
    $failed += $ok ? 0 : 1;
}
$failed ? WP_CLI::error($failed . ' checks failed.') : WP_CLI::success(count($checks) . ' checks passed.');
