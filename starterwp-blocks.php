<?php
/**
 * Plugin Name:       StarterWP Blocks
 * Description:       Content slider, icon and copyright blocks, plus a Beaver Builder → blocks converter (Tools → Beaver Builder to Blocks).
 * Version:           1.7.0
 * Requires at least: 6.6
 * Requires PHP:      7.4
 * Author:            Starter WP, Inc.
 * License:           GPL-2.0-or-later
 * Update URI:        https://github.com/ConvergeCore-Inc/starterwp-blocks
 * Text Domain:       starterwp-blocks
 */

defined('ABSPATH') || exit;

define('SWP_BLOCKS_VERSION', '1.7.0');
define('SWP_BLOCKS_FILE', __FILE__);
define('SWP_BLOCKS_DIR', __DIR__);
define('SWP_BLOCKS_URL', plugin_dir_url(__FILE__));

add_action('init', static function () {
    wp_register_script(
        'swp-blocks-editor',
        SWP_BLOCKS_URL . 'assets/editor.js',
        ['wp-blocks', 'wp-element', 'wp-block-editor', 'wp-components', 'wp-i18n', 'wp-server-side-render'],
        SWP_BLOCKS_VERSION,
        true
    );
    wp_add_inline_script('swp-blocks-editor', 'window.swpSiteName = ' . wp_json_encode(get_bloginfo('name')) . ';', 'before');
    foreach (['content-slider', 'icon', 'copyright'] as $block) {
        register_block_type(SWP_BLOCKS_DIR . '/blocks/' . $block);
    }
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

require_once SWP_BLOCKS_DIR . '/includes/updater.php';
require_once SWP_BLOCKS_DIR . '/includes/trait-swp-bb-extra-modules.php';
require_once SWP_BLOCKS_DIR . '/includes/trait-swp-bb-core-modules.php';
require_once SWP_BLOCKS_DIR . '/includes/trait-swp-bb-themer.php';
require_once SWP_BLOCKS_DIR . '/includes/class-swp-bb-converter.php';
require_once SWP_BLOCKS_DIR . '/includes/class-swp-bb-cleanup.php';
require_once SWP_BLOCKS_DIR . '/includes/class-swp-portable.php';
require_once SWP_BLOCKS_DIR . '/includes/rest-portable.php';
if (is_admin()) {
    require_once SWP_BLOCKS_DIR . '/includes/admin-converter.php';
}
if (defined('WP_CLI') && WP_CLI) {
    require_once SWP_BLOCKS_DIR . '/includes/cli-converter.php';
    require_once SWP_BLOCKS_DIR . '/includes/cli-portable.php';
}
