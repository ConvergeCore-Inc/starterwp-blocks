<?php
/**
 * Plugin Name:       StarterWP Blocks
 * Description:       Server-rendered blocks, a portable content export, plus a Beaver Builder → blocks converter (Tools → Beaver Builder to Blocks).
 * Version:           1.12.0
 * Requires at least: 6.6
 * Requires PHP:      7.4
 * Author:            Starter WP, Inc.
 * License:           GPL-2.0-or-later
 * Update URI:        https://github.com/ConvergeCore-Inc/starterwp-blocks
 * Text Domain:       starterwp-blocks
 */

defined('ABSPATH') || exit;

define('SWP_BLOCKS_VERSION', '1.12.0');
define('SWP_BLOCKS_FILE', __FILE__);
define('SWP_BLOCKS_DIR', __DIR__);
define('SWP_BLOCKS_URL', plugin_dir_url(__FILE__));

add_action('init', static function () {
    wp_register_script(
        'swp-blocks-editor',
        SWP_BLOCKS_URL . 'assets/editor.js',
        ['wp-blocks', 'wp-element', 'wp-block-editor', 'wp-components', 'wp-data', 'wp-i18n', 'wp-server-side-render'],
        SWP_BLOCKS_VERSION,
        true
    );
    wp_add_inline_script('swp-blocks-editor', 'window.swpSiteName = ' . wp_json_encode(get_bloginfo('name')) . ';', 'before');
    // Blocks with their own editor code in assets/editor.js. Every other folder in blocks/ gets a generated editor:
    // a live preview plus a settings panel built from the attributes in its block.json.
    $handWritten = ['content-slider', 'icon', 'copyright', 'menu', 'menu-item', 'slideshow', 'carousel'];
    $generic = [];
    foreach (glob(SWP_BLOCKS_DIR . '/blocks/*/block.json') ?: [] as $file) {
        $type = register_block_type(dirname($file));
        if ($type && !in_array(basename(dirname($file)), $handWritten, true)) {
            $meta = json_decode((string)file_get_contents($file), true);
            $generic[] = ['name' => $type->name, 'attributes' => $meta['attributes'] ?? []];
        }
    }
    wp_add_inline_script('swp-blocks-editor', 'window.swpGenericBlocks = ' . wp_json_encode($generic) . ';', 'before');
});

// Visibility helper classes (hide on mobile/tablet/desktop) used by converted content, on the front end and in the editor.
add_action('enqueue_block_assets', static function () {
    wp_enqueue_style('swp-utilities', SWP_BLOCKS_URL . 'assets/utilities.css', [], SWP_BLOCKS_VERSION);
});

/** Allowed markup for stored SVG icons. */
function swp_blocks_kses_svg(string $svg): string
{
    $allowed = [
        'svg' => ['xmlns' => true, 'viewbox' => true, 'width' => true, 'height' => true, 'fill' => true, 'aria-hidden' => true, 'focusable' => true, 'role' => true, 'class' => true],
        'path' => ['d' => true, 'fill' => true, 'fill-rule' => true, 'clip-rule' => true, 'opacity' => true, 'transform' => true],
        'g' => ['fill' => true, 'opacity' => true],
        'circle' => ['cx' => true, 'cy' => true, 'r' => true, 'fill' => true],
        'rect' => ['x' => true, 'y' => true, 'width' => true, 'height' => true, 'rx' => true, 'fill' => true],
        'title' => [],
    ];
    return wp_kses($svg, $allowed);
}

/**
 * The headings of a post's block content, each with the id it has (or will be given) on the page.
 *
 * @return array<int,array{level:int,text:string,id:string}>
 */
function swp_blocks_headings(string $content): array
{
    $out = [];
    $seen = [];
    $walk = static function (array $blocks) use (&$walk, &$out, &$seen): void {
        foreach ($blocks as $block) {
            if (($block['blockName'] ?? '') === 'core/heading') {
                $html = (string)($block['innerHTML'] ?? '');
                $text = trim(wp_strip_all_tags($html));
                if ($text !== '') {
                    $id = preg_match('/<h[1-6][^>]*\sid="([^"]+)"/i', $html, $m) ? $m[1] : '';
                    if ($id === '') {
                        $base = 'h-' . (sanitize_title($text) ?: 'section');
                        $id = $base;
                        for ($i = 2; isset($seen[$id]); $i++) {
                            $id = $base . '-' . $i;
                        }
                    }
                    $seen[$id] = true;
                    $out[] = ['level' => (int)($block['attrs']['level'] ?? 2), 'text' => $text, 'id' => $id];
                }
            }
            if (!empty($block['innerBlocks'])) {
                $walk($block['innerBlocks']);
            }
        }
    };
    $walk(parse_blocks($content));
    return $out;
}

// On pages with a table of contents, give headings without an id the id the table links to.
add_filter('render_block_core/heading', static function ($html) {
    static $queue = null;
    $post = get_post();
    if (!$post || !has_block('starterwp/toc', $post) || preg_match('/<h[1-6][^>]*\sid=/i', (string)$html)) {
        return $html;
    }
    if ($queue === null || ($queue['post'] ?? 0) !== $post->ID) {
        $queue = ['post' => $post->ID, 'ids' => []];
        foreach (swp_blocks_headings($post->post_content) as $heading) {
            $queue['ids'][$heading['text']][] = $heading['id'];
        }
    }
    $text = trim(wp_strip_all_tags((string)$html));
    $id = isset($queue['ids'][$text]) ? array_shift($queue['ids'][$text]) : null;
    return $id ? preg_replace('/<(h[1-6])\b/i', '<$1 id="' . esc_attr($id) . '"', (string)$html, 1) : $html;
});

require_once SWP_BLOCKS_DIR . '/includes/updater.php';
require_once SWP_BLOCKS_DIR . '/includes/trait-swp-bb-extra-modules.php';
require_once SWP_BLOCKS_DIR . '/includes/trait-swp-bb-core-modules.php';
require_once SWP_BLOCKS_DIR . '/includes/trait-swp-bb-themer.php';
require_once SWP_BLOCKS_DIR . '/includes/trait-swp-bb-html.php';
require_once SWP_BLOCKS_DIR . '/includes/trait-swp-bb-menus.php';
require_once SWP_BLOCKS_DIR . '/includes/class-swp-bb-converter.php';
require_once SWP_BLOCKS_DIR . '/includes/class-swp-bb-cleanup.php';
require_once SWP_BLOCKS_DIR . '/includes/class-swp-portable.php';
require_once SWP_BLOCKS_DIR . '/includes/rest-portable.php';
require_once SWP_BLOCKS_DIR . '/includes/class-swp-eject.php';
if (is_admin()) {
    require_once SWP_BLOCKS_DIR . '/includes/admin-converter.php';
}
if (defined('WP_CLI') && WP_CLI) {
    require_once SWP_BLOCKS_DIR . '/includes/cli-converter.php';
    require_once SWP_BLOCKS_DIR . '/includes/cli-portable.php';
}
