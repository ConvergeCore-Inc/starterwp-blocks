<?php
/**
 * Checks the portable resolver against tests/fixtures/core-blocks.html, where the right answers are known.
 *
 *   wp eval-file tests/check-portable-fixture.php
 */

defined('ABSPATH') || exit;

$tree = json_decode(wp_json_encode((new SWP_Portable())->blocks((string)file_get_contents(__DIR__ . '/fixtures/core-blocks.html'))), true);
$by = [];
$walk = function (array $nodes) use (&$walk, &$by) {
    foreach ($nodes as $n) {
        $by[$n['name']][] = $n;
        $walk($n['children'] ?? []);
    }
};
$walk($tree);
$get = static fn(string $name, int $i = 0) => $by[$name][$i] ?? ['attrs' => [], 'flags' => []];

$checks = [
    'heading level from the comment' => $get('core/heading')['attrs']['level'] === 3,
    'heading text with inline markup' => $get('core/heading')['attrs']['content'] === 'Plans <em>compared</em>',
    'paragraph text keeps its link' => strpos($get('core/paragraph')['attrs']['content'], '<a href="http://example.test/about/">about page</a>') !== false,
    'image url, alt, link and caption' => $get('core/image')['attrs']['url'] === 'https://example.org/photo.jpg' && $get('core/image')['attrs']['alt'] === 'A red barn'
        && $get('core/image')['attrs']['href'] === 'https://example.org/full.jpg' && $get('core/image')['attrs']['caption'] === 'The barn in <strong>June</strong>',
    'ordered list with a nested list' => $get('core/list')['attrs']['ordered'] === true && count($by['core/list']) === 2 && count($by['core/list-item']) === 3,
    'list item text' => $get('core/list-item', 2)['attrs']['content'] === 'Second',
    'table head and body cells' => ($get('core/table')['attrs']['head'][0]['cells'][1]['content'] ?? '') === 'Price'
        && ($get('core/table')['attrs']['body'][1]['cells'][1]['content'] ?? '') === '<strong>$25</strong>' && $get('core/table')['attrs']['caption'] === 'Monthly prices',
    'quote citation and inner paragraph' => $get('core/quote')['attrs']['citation'] === 'A customer' && ($get('core/quote')['children'][0]['attrs']['content'] ?? '') === 'It just works.',
    'button text, url and target' => $get('core/button')['attrs']['text'] === 'Buy now' && $get('core/button')['attrs']['url'] === 'https://example.org/buy' && $get('core/button')['attrs']['linkTarget'] === '_blank',
    'details summary' => $get('core/details')['attrs']['summary'] === 'What is included?',
    'code content' => $get('core/code')['attrs']['content'] === 'wp swp export ~/out',
    'video source and poster' => $get('core/video')['attrs']['src'] === 'https://example.org/clip.mp4' && $get('core/video')['attrs']['poster'] === 'https://example.org/poster.jpg',
    'file link and label' => $get('core/file')['attrs']['href'] === 'https://example.org/guide.pdf' && $get('core/file')['attrs']['fileName'] === 'Setup guide',
    'raw HTML is kept and flagged' => strpos($get('core/html')['attrs']['content'], 'custom-widget') !== false && in_array('raw-html', $get('core/html')['flags'], true),
    'form shortcode is flagged as behaviour' => $get('core/shortcode')['attrs']['shortcode'] === 'gravityform' && in_array('behaviour:form', $get('core/shortcode')['flags'], true),
    'plugin block carries attributes and rendered html' => $get('starterwp/copyright')['attrs']['format'] === '© {year} Example Co.' && strpos($get('starterwp/copyright')['html'] ?? '', gmdate('Y') . ' Example Co.') !== false,
    'unknown block keeps stored data and is flagged' => $get('acme/not-installed')['attrs']['count'] === 3 && in_array('unknown-block', $get('acme/not-installed')['flags'], true)
        && strpos($get('acme/not-installed')['html'], 'Stored fallback') !== false,
    'defaults are filled in (columns-style defaults)' => $get('core/button')['attrs']['tagName'] === 'a',
];
$md = SWP_Portable::markdown(do_blocks((string)file_get_contents(__DIR__ . '/fixtures/core-blocks.html')));
$checks['markdown: heading, link, image, lists, table, quote, code'] = strpos($md, '### Plans _compared_') !== false && strpos($md, '[about page](http://example.test/about/)') !== false
    && strpos($md, '![A red barn](https://example.org/photo.jpg)') !== false && strpos($md, "1. First\n  - Nested\n2. Second") !== false
    && strpos($md, "| Plan | Price |\n| --- | --- |\n| Basic | $10 |") !== false && strpos($md, '> It just works.') !== false && strpos($md, "```\nwp swp export ~/out\n```") !== false;

$failed = 0;
foreach ($checks as $label => $ok) {
    WP_CLI::log(($ok ? 'ok    ' : 'FAIL  ') . $label);
    $failed += $ok ? 0 : 1;
}
$failed ? WP_CLI::error($failed . ' of ' . count($checks) . ' checks failed.') : WP_CLI::success(count($checks) . ' checks passed.');
