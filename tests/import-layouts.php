<?php
/**
 * Loads a layout export into a throwaway WordPress install so the converter can be run against real data.
 *
 *   wp eval-file tests/import-layouts.php /path/to/_bundle.json.gz
 *
 * The bundle is a gzipped JSON object: file name => { id, type, status, slug, title, meta, layout_settings, data }.
 * Never run this against a real site: it creates posts with fixed IDs.
 */

defined('ABSPATH') || exit;

$path = $args[0] ?? '';
if (!is_readable($path)) {
    WP_CLI::error('Usage: wp eval-file tests/import-layouts.php <bundle.json.gz>');
}
if (!defined('SWP_TEST_SITE') && get_option('home') !== 'http://example.test') {
    WP_CLI::error('Refusing to import: this does not look like the throwaway test site.');
}

$raw = file_get_contents($path);
$bundle = json_decode(substr($path, -3) === '.gz' ? gzdecode($raw) : $raw);
if (!is_object($bundle)) {
    WP_CLI::error('Could not read the bundle.');
}

foreach (['fl-theme-layout', 'fl-builder-template'] as $type) {
    if (!post_type_exists($type)) {
        register_post_type($type, ['public' => false]);
    }
}

$count = 0;
$skipped = 0;
foreach ($bundle as $file => $item) {
    if ($file === '_site.json' || empty($item->id)) {
        if ($file === '_site.json' && isset($item->builder_options->_fl_builder_settings)) {
            update_option('_fl_builder_settings', $item->builder_options->_fl_builder_settings);
        }
        continue;
    }
    if (!is_object($item->data ?? null) && !is_array($item->data ?? null)) {
        $skipped++;
        continue;
    }
    $existing = get_post((int)$item->id);
    $postarr = [
        'post_type' => (string)$item->type,
        'post_status' => (string)$item->status,
        'post_name' => (string)$item->slug,
        'post_title' => (string)$item->title,
        'post_content' => '',
    ];
    if ($existing) {
        $postarr['ID'] = (int)$item->id;
    } else {
        $postarr['import_id'] = (int)$item->id;
    }
    $id = wp_insert_post(wp_slash($postarr), true);
    if (is_wp_error($id)) {
        WP_CLI::warning($file . ': ' . $id->get_error_message());
        continue;
    }
    update_post_meta($id, '_fl_builder_data', (array)$item->data);
    update_post_meta($id, '_fl_builder_data_settings', $item->layout_settings ?? new stdClass());
    update_post_meta($id, '_fl_builder_enabled', 1);
    update_post_meta($id, '_swp_test_source', $file);
    foreach ((array)($item->meta ?? []) as $key => $values) {
        delete_post_meta($id, $key);
        foreach ((array)$values as $value) {
            add_post_meta($id, $key, is_object($value) ? (array)$value : $value);
        }
    }
    $count++;
}
WP_CLI::success(sprintf('%d layouts imported, %d without layout data skipped.', $count, $skipped));
