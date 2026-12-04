<?php
/**
 * Converts every Beaver Builder HTML module on the site and checks that no text was lost or reordered.
 *
 *   wp eval-file tests/check-html-modules.php <output-dir> [lossless|content]
 *   node tests/validate-blocks.cjs --wp=/path/to/wordpress <output-dir>
 *
 * Prints how many modules became blocks entirely, partly, or stayed as Custom HTML.
 */

defined('ABSPATH') || exit;

$out = rtrim($args[0] ?? '', '/');
if ($out === '' || !wp_mkdir_p($out)) {
    WP_CLI::error('Usage: wp eval-file tests/check-html-modules.php <output-dir> [lossless|content]');
}
$mode = $args[1] ?? 'lossless';
add_filter('swp_bb_html_conversion', static fn() => $mode);
array_map('unlink', glob($out . '/*.html') ?: []);
global $wpdb;
$text = static function (string $html): string {
    $html = preg_replace('#<(script|style)\b.*?</\1>|<!--.*?-->#is', ' ', $html);
    return trim(preg_replace('/\s+/u', '', html_entity_decode(wp_strip_all_tags($html), ENT_QUOTES | ENT_HTML5, 'UTF-8')));
};
$converter = new SWP_BB_Converter();
$stat = ['modules' => 0, 'all blocks' => 0, 'partly blocks' => 0, 'unchanged' => 0, 'text changed' => 0];
$ids = $wpdb->get_col("SELECT pm.post_id FROM {$wpdb->postmeta} pm JOIN {$wpdb->posts} p ON p.ID = pm.post_id WHERE pm.meta_key = '_fl_builder_data' AND p.post_type <> 'revision'");
foreach ($ids as $id) {
    foreach ((array)get_post_meta((int)$id, '_fl_builder_data', true) as $node) {
        $node = json_decode(wp_json_encode($node), true);
        $settings = $node['settings'] ?? [];
        $html = trim((string)($settings['html'] ?? ''));
        if (($node['type'] ?? '') !== 'module' || ($settings['type'] ?? '') !== 'html' || $html === '') {
            continue;
        }
        $markup = $converter->convert_module($settings)['markup'];
        $stat['modules']++;
        file_put_contents($out . '/html-' . $stat['modules'] . '.html', $markup);
        $raw = preg_match_all('/<!-- wp:(html|shortcode) -->\s*(?!<style|<link)/', $markup);
        $real = substr_count($markup, '<!-- wp:') - substr_count($markup, '<!-- wp:html -->') - substr_count($markup, '<!-- wp:shortcode -->');
        $stat[!$raw ? 'all blocks' : ($real ? 'partly blocks' : 'unchanged')]++;
        $after = preg_replace('/<!--.*?-->/s', '', $markup);
        if ($text($html) !== $text($after)) {
            $stat['text changed']++;
            WP_CLI::log(sprintf('TEXT CHANGED in a module of #%d: "%s" vs "%s"', $id, mb_substr($text($html), 0, 60), mb_substr($text($after), 0, 60)));
        }
    }
}
WP_CLI::log(wp_json_encode($stat));
$stat['text changed'] ? WP_CLI::error('Text was lost or reordered.') : WP_CLI::success('Text is identical before and after in every module.');
