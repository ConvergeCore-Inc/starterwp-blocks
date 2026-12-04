<?php
/**
 * Compares, module by module, what Beaver Builder shows with what the converter produces.
 *
 *   wp eval-file tests/module-parity.php <output-dir> [module-slug ...]
 *
 * Needs Beaver Builder (and any add-ons to test) active on a throwaway site. For every registered module it
 * builds settings from the module's defaults, fills each text field with a unique marker word, renders the
 * module with Beaver Builder, converts the same settings to blocks and renders those. Any marker Beaver Builder
 * shows that the blocks do not is content the conversion lost. Writes <slug>.html per module (for
 * validate-blocks.cjs) and parity.json.
 */

defined('ABSPATH') || exit;

if (!class_exists('FLBuilderModel')) {
    WP_CLI::error('Beaver Builder is not active on this site.');
}
$out = rtrim($args[0] ?? '', '/');
if ($out === '' || !wp_mkdir_p($out)) {
    WP_CLI::error('Usage: wp eval-file tests/module-parity.php <output-dir> [module-slug ...]');
}
$only = array_slice($args, 1);
array_map('unlink', glob($out . '/*.html') ?: []);

$counter = 0;
$markers = [];
$photo = (int)(get_posts(['post_type' => 'attachment', 'post_mime_type' => 'image', 'numberposts' => 1, 'fields' => 'ids'])[0] ?? 0);
$skipName = '/(^link$|size|width|height|padding|margin|spacing|speed|delay|duration|opacity|radius|class|(^|_)id$|css|offset|colou?r|count|number|columns|limit|date|time|year|month|day|hour|minute|lat|lng|zoom|key|api|font|border|shadow|gradient|animation|tabindex|max|min|step|ratio|rows|cols|length|interval|threshold|priority|index|position|shortcode|form_id|type$|target|rel$|nofollow|action|layout|style|align)/i';

$fill = function (array $tabs, array $settings, string $path) use (&$fill, &$counter, &$markers, $photo, $skipName): array {
    foreach ($tabs as $tab) {
        foreach ((array)($tab['sections'] ?? []) as $section) {
            foreach ((array)($section['fields'] ?? []) as $name => $field) {
                $type = $field['type'] ?? '';
                $current = $settings[$name] ?? '';
                if (in_array($type, ['text', 'textarea', 'editor', 'code'], true)) {
                    // Replace empty values and worded defaults ("Click Here"); leave numbers, colours and CSS values.
                    $worded = is_string($current) && preg_match('/[a-z]{3}/i', $current) && !preg_match('/^(#?[0-9a-f]{3,8}|rgba?\(.*|[\d.]+(px|em|rem|%|vh|vw|s|ms)?|https?:.*|[a-z0-9_-]+)$/i', trim($current));
                    if (($current === '' || $current === null || $worded || $type === 'editor') && !is_array($current) && !preg_match($skipName, (string)$name)) {
                        $marker = 'Smp' . (++$counter) . 'x';
                        $markers[$marker] = $path . $name;
                        $settings[$name] = $type === 'editor' ? '<p>' . $marker . ' text</p>' : $marker;
                    }
                } elseif ($type === 'link' && $current === '') {
                    $settings[$name] = 'https://example.org/' . $name;
                } elseif ($type === 'photo' && !$current && $photo) {
                    $settings[$name] = $photo;
                    $settings[$name . '_src'] = wp_get_attachment_url($photo);
                } elseif (($type === 'icon' || (string)$name === 'icon') && ($current === '' || strpos((string)$current, 'dashicons') !== false)) {
                    $settings[$name] = 'fas fa-star';
                } elseif ($type === 'form' && !empty($field['form']) && isset(FLBuilderModel::$settings_forms[$field['form']]['tabs'])) {
                    $base = (array)FLBuilderModel::get_settings_form_defaults($field['form']);
                    $subTabs = FLBuilderModel::$settings_forms[$field['form']]['tabs'];
                    if (!empty($field['multiple'])) {
                        $settings[$name] = [(object)$fill($subTabs, $base, $path . $name . '[0].'), (object)$fill($subTabs, $base, $path . $name . '[1].')];
                    } else {
                        $settings[$name] = (object)$fill($subTabs, $base, $path . $name . '.');
                    }
                }
            }
        }
    }
    return $settings;
};
$found = static function (string $html) use (&$markers): array {
    $text = wp_strip_all_tags(preg_replace('#<(script|style)\b.*?</\1>#is', '', $html));
    preg_match_all('/Smp\d+x/', $text, $m);
    return array_values(array_unique($m[0]));
};

// Text a conversion is known not to keep, with the reason. Anything else that is lost fails the run.
$accepted = [
    'login-form' => 'becomes the WordPress login block, which has its own labels',
    'uabb-login-form' => 'becomes the WordPress login block, which has its own labels',
    'uabb-table-of-contents' => 'the table of contents is built from the page it is on; this test renders it without a page',
];
$converter = new SWP_BB_Converter();
$summary = ['modules' => 0, 'handled' => 0, 'unhandled' => [], 'lost_text' => [], 'errors' => [], 'notes' => [], 'per_module' => []];
$slugs = array_keys(FLBuilderModel::$modules);
sort($slugs);
foreach ($slugs as $slug) {
    if ($only && !in_array($slug, $only, true)) {
        continue;
    }
    $module = FLBuilderModel::$modules[$slug];
    $row = ['slug' => $slug, 'name' => (string)$module->name, 'handled' => false, 'bb_markers' => 0, 'lost' => [], 'blocks' => 0];
    try {
        $settings = (array)FLBuilderModel::get_module_defaults($slug);
        $settings = $fill((array)($module->form ?? []), $settings, '');
        $settings['type'] = $slug;
        ob_start();
        try {
            FLBuilder::render_module_html($slug, (object)$settings);
        } catch (Throwable $e) {
            $row['bb_error'] = $e->getMessage();
        }
        $bb = $found((string)ob_get_clean());
        $result = $converter->convert_module($settings);
        $row['handled'] = !$result['report']['unconverted'];
        $row['blocks'] = $result['report']['blocks'];
        $row['notes'] = $result['report']['notes'];
        file_put_contents($out . '/' . $slug . '.html', $result['markup']);
        $rendered = do_blocks($result['markup']);
        $ours = array_values(array_unique(array_merge($found($rendered), preg_match_all('/(?:aria-label|alt|title)="[^"]*?(Smp\d+x)/', $rendered, $am) ? $am[1] : [])));
        $row['bb_markers'] = count($bb);
        foreach (array_diff($bb, $ours) as $marker) {
            $row['lost'][] = $markers[$marker] ?? $marker;
        }
    } catch (Throwable $e) {
        $row['error'] = $e->getMessage() . ' (' . basename($e->getFile()) . ':' . $e->getLine() . ')';
        $summary['errors'][$slug] = $row['error'];
        while (ob_get_level() > 1) {
            ob_end_clean();
        }
    }
    $summary['modules']++;
    if ($row['handled']) {
        $summary['handled']++;
        if ($row['lost'] && !isset($accepted[$slug])) {
            $summary['lost_text'][$slug] = $row['lost'];
        }
    } else {
        $summary['unhandled'][] = $slug;
    }
    $summary['per_module'][$slug] = $row;
}
file_put_contents($out . '/parity.json', wp_json_encode($summary, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES));
WP_CLI::log(sprintf('%d modules: %d handled, %d not handled, %d handled but losing text, %d errors', $summary['modules'], $summary['handled'], count($summary['unhandled']), count($summary['lost_text']), count($summary['errors'])));
foreach ($summary['lost_text'] as $slug => $lost) {
    WP_CLI::log('  loses text: ' . $slug . ' -> ' . implode(', ', array_slice($lost, 0, 8)));
}
foreach ($summary['errors'] as $slug => $error) {
    WP_CLI::log('  error: ' . $slug . ' -> ' . $error);
}
WP_CLI::log('not handled: ' . implode(' ', $summary['unhandled']));
if ($summary['lost_text'] || $summary['errors']) {
    WP_CLI::halt(1);
}
