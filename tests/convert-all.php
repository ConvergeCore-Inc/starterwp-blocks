<?php
/**
 * Converts every imported layout without saving, and writes the markup and a report per layout.
 *
 *   wp eval-file tests/convert-all.php /path/to/output-dir
 *
 * Writes <id>.html per layout and summary.json. Nothing in the database is changed.
 */

defined('ABSPATH') || exit;

$out = rtrim($args[0] ?? '', '/');
if ($out === '' || !wp_mkdir_p($out)) {
    WP_CLI::error('Usage: wp eval-file tests/convert-all.php <output-dir>');
}
array_map('unlink', glob($out . '/*.html') ?: []);

$converter = new SWP_BB_Converter();
$summary = ['layouts' => 0, 'blocks' => 0, 'unconverted' => [], 'notes' => [], 'empty' => [], 'errors' => [], 'per_layout' => []];
$posts = array_merge(SWP_BB_Converter::builder_posts(), SWP_BB_Converter::themer_layouts(), get_posts(['post_type' => 'fl-builder-template', 'post_status' => 'any', 'numberposts' => -1]));
foreach ($posts as $post) {
    $context = $post->post_type === 'fl-theme-layout' ? 'themer' : 'page';
    try {
        $r = $converter->convert_post($post->ID, $context);
    } catch (Throwable $e) {
        $summary['errors'][] = sprintf('#%d %s: %s (%s:%d)', $post->ID, $post->post_name, $e->getMessage(), basename($e->getFile()), $e->getLine());
        continue;
    }
    $summary['layouts']++;
    $summary['blocks'] += $r['report']['blocks'];
    foreach ($r['report']['unconverted'] as $type) {
        $summary['unconverted'][$type] = ($summary['unconverted'][$type] ?? 0) + 1;
    }
    foreach ($r['report']['notes'] as $note) {
        $summary['notes'][$note] = ($summary['notes'][$note] ?? 0) + 1;
    }
    if (trim($r['markup']) === '') {
        $summary['empty'][] = $post->ID;
    }
    $summary['per_layout'][$post->ID] = ['type' => $post->post_type, 'status' => $post->post_status, 'slug' => $post->post_name, 'blocks' => $r['report']['blocks'], 'unconverted' => array_values(array_unique($r['report']['unconverted']))];
    file_put_contents($out . '/' . $post->ID . '.html', $r['markup']);
}
arsort($summary['unconverted']);
arsort($summary['notes']);
file_put_contents($out . '/summary.json', wp_json_encode($summary, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES));
WP_CLI::log(sprintf('%d layouts, %d blocks, %d empty, %d errors', $summary['layouts'], $summary['blocks'], count($summary['empty']), count($summary['errors'])));
WP_CLI::log('unconverted modules: ' . ($summary['unconverted'] ? wp_json_encode($summary['unconverted']) : 'none'));
foreach (array_slice($summary['errors'], 0, 10) as $e) {
    WP_CLI::warning($e);
}
