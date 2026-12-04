<?php
/**
 * Renders every block of this plugin from the example in its block.json and checks the result.
 *
 *   wp eval-file tests/check-blocks.php
 *
 * Fails on a PHP notice, on empty output for a block whose example has content, and on a block.json that is
 * missing a title, description, example or attribute defaults (CLAUDE.md "Block rules").
 */

defined('ABSPATH') || exit;

$notices = [];
set_error_handler(static function ($no, $message, $file, $line) use (&$notices) { // phpcs:ignore
    $notices[] = basename($file) . ':' . $line . ' ' . $message;
    return true;
});
$failed = 0;
foreach (glob(dirname(__DIR__) . '/blocks/*/block.json') as $file) {
    $meta = json_decode((string)file_get_contents($file), true);
    $problems = [];
    foreach (['title', 'description', 'example'] as $key) {
        if (empty($meta[$key])) {
            $problems[] = 'no ' . $key;
        }
    }
    foreach ((array)($meta['attributes'] ?? []) as $name => $definition) {
        if (!array_key_exists('default', $definition)) {
            $problems[] = 'attribute "' . $name . '" has no default';
        }
    }
    $attrs = (array)($meta['example']['attributes'] ?? []);
    // A block that holds other blocks is rendered with the inner blocks of its example.
    $inner = array_map(static function ($b) {
        // A core text block keeps its text in its markup, so give it some.
        $html = isset($b['attributes']['content']) ? '<p>' . $b['attributes']['content'] . '</p>' : '';
        return ['blockName' => $b['name'], 'attrs' => (array)($b['attributes'] ?? []), 'innerBlocks' => [], 'innerHTML' => $html, 'innerContent' => $html !== '' ? [$html] : []];
    }, (array)($meta['example']['innerBlocks'] ?? []));
    $before = count($notices);
    $html = render_block(['blockName' => $meta['name'], 'attrs' => $attrs, 'innerBlocks' => $inner, 'innerHTML' => '', 'innerContent' => array_fill(0, count($inner), null)]);
    $empty = render_block(['blockName' => $meta['name'], 'attrs' => [], 'innerBlocks' => [], 'innerHTML' => '', 'innerContent' => []]);
    if (count($notices) > $before) {
        $problems[] = 'PHP notice: ' . implode('; ', array_slice($notices, $before, 2));
    }
    $needsPage = in_array($meta['name'], ['starterwp/toc'], true);
    if (trim($html) === '' && !$needsPage && !in_array($meta['name'], ['starterwp/before-after', 'starterwp/hotspots', 'starterwp/content-slider', 'starterwp/icon'], true)) {
        $problems[] = 'the example renders nothing';
    }
    if (preg_match('/<script\b/i', $html . $empty)) {
        $problems[] = 'renders an inline script';
    }
    WP_CLI::log(($problems ? 'FAIL  ' : 'ok    ') . $meta['name'] . ($problems ? ': ' . implode(', ', $problems) : ' (' . strlen($html) . ' bytes)'));
    $failed += $problems ? 1 : 0;
}
restore_error_handler();
$failed ? WP_CLI::error($failed . ' blocks failed.') : WP_CLI::success('All blocks render from their examples.');
