<?php
/**
 * Builds a mega menu the way UberMenu stores one and checks its conversion to the Mega Menu block.
 *
 *   wp eval-file tests/check-menu-shortcode.php <output-dir>
 *   node tests/validate-blocks.cjs --wp=/path/to/wordpress <output-dir>
 *
 * UberMenu does not need to be installed: the menu is read from the database, not drawn by it. Everything the test
 * creates (menus, a category, posts, a Navigation menu, two temporary files) is removed at the end.
 */

defined('ABSPATH') || exit;

$out = rtrim($args[0] ?? '', '/');
if ($out === '' || !wp_mkdir_p($out)) {
    WP_CLI::error('Usage: wp eval-file tests/check-menu-shortcode.php <output-dir>');
}
// An icon folder and a stylesheet standing in for the site's own.
$tmp = trailingslashit(get_temp_dir()) . 'swp-menu-test-' . wp_rand();
wp_mkdir_p($tmp . '/svgs/solid');
file_put_contents($tmp . '/svgs/solid/box.svg', '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 448 512"><!-- a comment --><path d="M0 0H448V512H0Z"/></svg>');
file_put_contents($tmp . '/menu.css', '/* old menu */ .ubermenu .ubermenu-item-level-0 > .ubermenu-target { color: #123456 !important; text-transform: uppercase; font-weight: bold }
.ubermenu .ubermenu-item-level-0:hover > .ubermenu-target, .ubermenu .ubermenu-item-level-0.ubermenu-active > .ubermenu-target { background: #000; color: #fff }
@media (max-width: 600px) { .ubermenu .ubermenu-item-level-0 > .ubermenu-target { color: red } }
li.ubermenu-item-level-0 > .ubermenu-submenu { background: linear-gradient(to right, #d9693b, #a2451f) !important; border-radius: 0 20px 20px 20px; padding-bottom: 20px }
li.ubermenu-item-level-1 .ubermenu-target-title { font-size: 16px; font-weight: bold }
.ubermenu-submenu .fa-solid, .ubermenu-submenu .fas { color: #d9693b }
.ubermenu-custom-content { padding: 0 20px !important; background: url(javascript:alert(1)) }
.ubermenu .ubermenu-submenu .ubermenu-target > .ubermenu-target-description { color: #aaa }
.ubermenu .ubermenu-submenu .ubermenu-active > .ubermenu-target > .ubermenu-target-description { color: #666 }
.ubermenu .ubermenu-item-view-all { text-align: center; font-weight: bold; text-decoration: underline; color: #ff0001 }');
add_filter('swp_bb_icon_svg_folders', static fn($folders) => array_merge([$tmp . '/svgs'], (array)$folders));
// Only this stylesheet, whatever theme or menu plugin the test site has.
add_filter('swp_bb_menu_css_files', static fn() => ['the test stylesheet' => $tmp . '/menu.css']);

$add = static function (int $menu, string $title, int $parent = 0, string $uber = '', array $settings = [], string $url = 'https://example.org/', string $description = '') {
    $id = wp_update_nav_menu_item($menu, 0, ['menu-item-title' => $title, 'menu-item-url' => $url === '#' ? '#' : $url . sanitize_title(wp_strip_all_tags($title)), 'menu-item-status' => 'publish', 'menu-item-type' => 'custom', 'menu-item-parent-id' => $parent, 'menu-item-description' => $description]);
    if ($uber !== '') {
        update_post_meta($id, '_menu_item_object', 'ubermenu-custom');
        update_post_meta($id, '_ubermenu_custom_item_type', $uber);
    }
    if ($settings) {
        update_post_meta($id, '_ubermenu_settings', $settings);
    }
    return $id;
};
$category = wp_insert_term('SWP menu test ' . wp_rand(), 'category');
$category = (int)$category['term_id'];
$posts = [];
foreach (['First menu post', 'Second menu post'] as $title) {
    $posts[] = wp_insert_post(['post_type' => 'post', 'post_status' => 'publish', 'post_title' => $title, 'post_excerpt' => 'Excerpt of ' . $title, 'post_content' => '', 'post_category' => [$category]]);
}
$segment = wp_create_nav_menu('SWP test segment ' . wp_rand());
$add($segment, 'Segment link');
$menu = wp_create_nav_menu('SWP test mega ' . wp_rand());
$add($menu, 'Home');
$products = $add($menu, 'Products', 0, '', ['submenu_column_default' => '1-3'], '#');
$add($menu, '<i class="fa-solid fa-box"></i> Compute', $products, '', ['custom_content' => "Run virtual machines\nand containers.", 'pad_custom_content' => 'on']);
$add($menu, 'Storage', $products, '', ['icon' => 'fas fa-box'], 'https://example.org/', 'Keep every byte');
$network = $add($menu, 'Network', $products);
$add($menu, 'Firewall', $network);
$add($menu, 'Routing', $network);
$add($menu, 'Wide note', $products, 'custom_content', ['custom_content' => '<p>Talk to <a href="https://example.org/sales">sales</a></p>', 'columns' => 'full']);
$blog = $add($menu, 'Blog', 0, '', [], 'https://example.org/');
$add($menu, '[Dynamic Posts]', $blog, 'dynamic_posts', ['dp_posts_per_page' => 2, 'dp_category' => $category, 'dp_subcontent' => 'excerpt', 'dp_view_all' => 'category', 'dp_view_all_text' => 'All posts', 'dp_autocolumns' => 2]);
$more = $add($menu, 'More', 0, '', [], '#');
$row = $add($menu, 'Row', $more, 'row');
$col = $add($menu, 'Column', $row, 'column', ['columns' => '1-2']);
$add($menu, 'In a column', $col);
$add($menu, 'Widgets', $more, 'widget_area');
$tabs = $add($menu, 'Tabs', $more, 'tabs');
$add($menu, 'Tab one', $tabs);
$add($menu, 'Included', 0, 'menu_segment', ['menu_segment' => $segment]);
$add($menu, 'Docs (no link)', 0, '', ['disable_link' => 'on']);

$shortcode = '[ubermenu config_id="main" menu="' . $menu . '"]';
$converter = new SWP_BB_Converter();
$result = $converter->convert_module(['type' => 'html', 'html' => $shortcode]);
$markup = $result['markup'];
file_put_contents($out . '/mega-menu.html', $markup);
$rendered = do_blocks($markup);
$text = wp_strip_all_tags($rendered);
$ejected = (new SWP_Eject())->convert_content($markup);
file_put_contents($out . '/mega-menu-ejected.html', $ejected['content']);
$tree = json_decode(wp_json_encode((new SWP_Portable())->blocks($markup)), true)[0] ?? [];
$mode = static function (string $value, string $code) {
    add_filter('swp_bb_menu_conversion', $f = static fn() => $value);
    $r = (new SWP_BB_Converter())->convert_module(['type' => 'html', 'html' => $code]);
    remove_filter('swp_bb_menu_conversion', $f);
    return $r['markup'];
};
$asNavigation = $mode('navigation', $shortcode);
file_put_contents($out . '/navigation-block.html', $asNavigation);
$ref = preg_match('/"ref":(\d+)/', $asNavigation, $m) ? (int)$m[1] : 0;
$nav = $ref ? (string)get_post_field('post_content', $ref) : '';
file_put_contents($out . '/navigation-menu.html', $nav);
$itemLabels = preg_match_all('/<!-- wp:starterwp\/menu-item \{"label":"([^"]+)"/', $markup, $m) ? $m[1] : [];

$checks = [
    'the shortcode became a Mega Menu block' => strpos($markup, '<!-- wp:starterwp/menu ') === 0 && strpos($markup, '[ubermenu') === false,
    'its items are the top-level links, with the segment in place and no layout items' => $itemLabels === ['Home', 'Products', 'Blog', 'More', 'Segment link', 'Docs (no link)'],
    'an item whose address was "#" or turned off has no link' => (bool)preg_match('/menu-item \{"label":"Products"\} -->/', $markup) && (bool)preg_match('/menu-item \{"label":"Docs \(no link\)"\} \/-->/', $markup),
    'a panel is a grid with the menu\'s column count' => (bool)preg_match('/menu-item \{"label":"Products"\} -->\s*<!-- wp:group \{[^>]*"layout":\{"type":"grid","columnCount":3\}/', $markup),
    'an icon typed into the label, and one set in UberMenu, became Icon blocks' => substr_count($markup, '<!-- wp:starterwp/icon {"svg":"' . chr(92) . 'u003csvg') === 2 && strpos($markup, '<i class') === false && strpos($markup, 'a comment') === false,
    'a link keeps its address and its custom content' => strpos($markup, '<a href="https://example.org/compute">Compute</a>') !== false && strpos($markup, '<p>Run virtual machines and containers.</p>') !== false,
    'a link keeps its description and the links under it' => strpos($markup, 'Keep every byte') !== false && strpos($markup, '<a href="https://example.org/firewall">Firewall</a>') !== false && strpos($markup, '>Routing</a>') !== false,
    'full-width custom content spans the grid' => (bool)preg_match('/"layout":\{"columnSpan":3\}.*Talk to <a href="https:\/\/example.org\/sales">sales<\/a>/s', $markup),
    'the automatic post list became a Query Loop for that category' => (bool)preg_match('/<!-- wp:query \{"queryId":\d+,"query":\{"perPage":2,[^>]*"taxQuery":\{(?:"include":\{)?"category":\[' . $category . '\]\}/', $markup) && strpos($markup, '"layout":{"type":"grid","columnCount":2}') !== false && strpos($markup, 'wp:post-excerpt') !== false,
    'with its "view all" link, styled as the old one was (a colour set on the list item never reached the link)' => strpos($markup, '<p class="has-text-align-center" style="font-weight:700;text-decoration:underline"><a href="' . esc_url(get_term_link($category, 'category')) . '">All posts</a></p>') !== false && strpos($markup, '#ff0001') === false,
    'excerpts and descriptions are small and take the old description colour, not its hover colour' => (bool)preg_match('/wp:post-excerpt \{"excerptLength":100,"style":\{"color":\{"text":"#aaaaaa"\},"typography":\{"fontSize":"0.8em","lineHeight":"1.625"\}\}\}/', $markup)
        && (bool)preg_match('/<p class="has-text-color" style="color:#aaaaaa;font-size:0.8em">Keep every byte<\/p>/', $markup) && strpos($markup, '#666') === false,
    'items inside a row and column are kept' => strpos($markup, '>In a column</a>') !== false && strpos($markup, '>Tab one</a>') !== false,
    'a widget area and a tab group are reported, and nothing else' => count($result['report']['unconverted']) === 2 && count(preg_grep('/widget area|tab group/', $result['report']['unconverted'])) === 2,
    'the look was read from the stylesheet' => strpos($markup, '"fontWeight":"700","uppercase":true,"textColor":"#123456","activeTextColor":"#fff","activeBackground":"#000"') !== false
        && strpos($markup, '"panelBackground":"linear-gradient(to right, #d9693b, #a2451f)"') !== false && strpos($markup, '"panelRadius":"0 20px 20px 20px","panelPadding":"0 0 20px","accentColor":"#d9693b"') !== false
        && strpos($markup, 'font-size:16px;font-weight:700') !== false && count(preg_grep('/read from the test stylesheet/', $result['report']['notes'])) === 1,
    'a rule inside @media and an unsafe value are ignored' => strpos($markup, 'red') === false && strpos($markup, 'javascript') === false,
    'it renders as a nav with every link, without the menu plugin\'s markup or a script' => (bool)preg_match('/<nav [^>]*class="swp-menu /', $rendered) && strpos($rendered, 'class="ubermenu') === false && !preg_match('/<script\b/i', $rendered)
        && !array_filter(['Home', 'Products', 'Compute', 'Run virtual machines', 'Storage', 'Keep every byte', 'Firewall', 'Routing', 'sales', 'First menu post', 'Excerpt of Second menu post', 'All posts', 'In a column', 'Tab one', 'Segment link', 'Docs (no link)'], static fn($t) => strpos($text, $t) === false),
    'a label without a link that opens a panel is a button; one with a link is a link' => (bool)preg_match('/<button type="button" class="swp-menu__link" aria-expanded="false">Products</', $rendered) && (bool)preg_match('/<a class="swp-menu__link" href="https:\/\/example.org\/blog">Blog</', $rendered),
    'the style settings reach the page as custom properties' => strpos($rendered, '--swp-menu-color:#123456;') !== false && strpos($rendered, '--swp-menu-panel-radius:0 20px 20px 20px;') !== false,
    'the export carries items, panels and rendered HTML' => ($tree['name'] ?? '') === 'starterwp/menu' && ($tree['children'][1]['attrs']['label'] ?? '') === 'Products' && !empty($tree['children'][1]['children'][0]['children']) && strpos($tree['html'] ?? '', 'Firewall') !== false,
    'eject gives a Navigation block with the links and their descriptions' => strpos($ejected['content'], '<!-- wp:navigation {"overlayMenu":"mobile"} -->') === 0 && strpos($ejected['content'], 'wp:starterwp/') === false
        && (bool)preg_match('/navigation-submenu \{"label":"Products","kind":"custom"\}.*\{"label":"Compute","url":"https:\/\/example.org\/compute","description":"Run virtual machines and containers.","kind":"custom"\}.*"label":"Firewall"/s', $ejected['content'])
        && strpos($ejected['content'], '{"label":"Home","url":"https://example.org/home","kind":"custom","isTopLevelLink":true}') !== false,
    'the "navigation" mode gives a core Navigation block' => strpos($asNavigation, '<!-- wp:navigation {"ref":') === 0 && strpos($nav, '"label":"Virtual machines"') === false && strpos($nav, '"label":"Firewall"') !== false,
    'the "keep" mode leaves the shortcode' => strpos($mode('keep', $shortcode), '<!-- wp:shortcode -->') === 0,
    'an unknown menu keeps the shortcode and is reported' => strpos($converter->convert_module(['type' => 'html', 'html' => '[ubermenu menu="999999"]'])['markup'], '<!-- wp:shortcode -->') === 0,
    'other shortcodes are untouched' => strpos($converter->convert_module(['type' => 'html', 'html' => '[videopress abc]'])['markup'], '[videopress abc]') !== false,
];
wp_delete_nav_menu($menu);
wp_delete_nav_menu($segment);
foreach ($posts as $id) {
    wp_delete_post($id, true);
}
wp_delete_term($category, 'category');
if ($ref) {
    wp_delete_post($ref, true);
}
foreach ([$tmp . '/svgs/solid/box.svg', $tmp . '/menu.css'] as $file) {
    unlink($file);
}
rmdir($tmp . '/svgs/solid');
rmdir($tmp . '/svgs');
rmdir($tmp);
$failed = 0;
foreach ($checks as $label => $ok) {
    WP_CLI::log(($ok ? 'ok    ' : 'FAIL  ') . $label);
    $failed += $ok ? 0 : 1;
}
$failed ? WP_CLI::error($failed . ' checks failed.') : WP_CLI::success(count($checks) . ' checks passed.');
