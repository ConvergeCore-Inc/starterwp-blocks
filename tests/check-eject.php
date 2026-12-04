<?php
/**
 * Ejects tests/fixtures/own-blocks.html (one of every block of this plugin) and checks the result.
 *
 *   wp eval-file tests/check-eject.php <output-dir>
 *   node tests/validate-blocks.cjs --wp=/path/to/wordpress <output-dir>
 *
 * Fails if a block of this plugin has no core-block equivalent, or if its text is missing afterwards. Run the
 * validator on the output folder to confirm the result is markup the editor accepts.
 */

defined('ABSPATH') || exit;

$out = rtrim($args[0] ?? '', '/');
if ($out === '' || !wp_mkdir_p($out)) {
    WP_CLI::error('Usage: wp eval-file tests/check-eject.php <output-dir>');
}
$source = (string)file_get_contents(__DIR__ . '/fixtures/own-blocks.html');
$result = (new SWP_Eject())->convert_content($source);
file_put_contents($out . '/ejected.html', $result['content']);

$problems = [];
foreach (glob(dirname(__DIR__) . '/blocks/*/block.json') as $file) {
    $name = json_decode((string)file_get_contents($file), true)['name'];
    if (strpos($source, '<!-- wp:' . $name . ' ') === false) {
        $problems[] = $name . ' is not in tests/fixtures/own-blocks.html';
    }
}
if (strpos($result['content'], 'wp:starterwp/') !== false) {
    $problems[] = 'plugin blocks are left after ejecting';
}
foreach (['Example Co.', 'Slide title', 'Slide text', '1,500+', 'Design: 80%', '1 Main Street, Springfield', 'Rating', 'Front title', 'Back text', 'Old', 'New', 'Front door', 'We build websites, stores for you', 'First part', 'Detail', 'On this page', 'Plain link', 'With a panel', 'Panel link', 'Panel description', 'Over the slideshow', 'Slide one text', 'Slide two text'] as $text) {
    // Text is in the markup, or (for Navigation links, which have no markup of their own) in a block's attributes.
    if (strpos(wp_strip_all_tags($result['content']), $text) === false && strpos($result['content'], '"' . $text . '"') === false) {
        $problems[] = 'text missing after eject: ' . $text;
    }
}
if (!preg_match('/<h2 class="wp-block-heading" id="h-first-part">/', $result['content']) || strpos($result['content'], 'href="#h-first-part"') === false) {
    $problems[] = 'table of contents links do not match heading ids';
}
foreach ($problems as $problem) {
    WP_CLI::log('FAIL  ' . $problem);
}
$problems ? WP_CLI::error(count($problems) . ' problems.') : WP_CLI::success(sprintf('%d blocks ejected to core blocks; all text present.', $result['changed']));
