<?php
/**
 * Beaver Builder / Beaver Themer → block markup converter.
 *
 * Reads a layout from _fl_builder_data and produces block markup that matches what the block editor itself saves
 * (checked against WordPress 7.1). Beaver Builder data is never modified, so every conversion can be reverted.
 */

defined('ABSPATH') || exit;

final class SWP_BB_Converter
{
    use SWP_BB_Extra_Modules;
    use SWP_BB_Core_Modules;
    use SWP_BB_Themer;
    use SWP_BB_Html;
    use SWP_BB_Menus;

    public const META_CONVERTED = '_swp_bb_converted';
    public const META_PREV_CONTENT = '_swp_bb_previous_content';
    public const META_PREV_TEMPLATE = '_swp_bb_previous_template';

    /** @var array<string,string> hex => palette slug */
    private array $palette = [];
    /** @var array<string,array> per conversion: notes and unconverted modules */
    private array $report = [];
    private array $globals;
    private string $context = 'page';
    private array $faCache = [];
    /** @var array<string,array> children of each node in the layout being converted */
    private array $tree = [];
    private string $nodeId = '';

    public function __construct()
    {
        $settings = function_exists('wp_get_global_settings') ? wp_get_global_settings(['color', 'palette']) : [];
        foreach (['theme', 'custom', 'default'] as $origin) {
            foreach ((array)($settings[$origin] ?? []) as $p) {
                $hex = $this->hex((string)($p['color'] ?? ''));
                if ($hex && !isset($this->palette[$hex])) {
                    $this->palette[$hex] = (string)$p['slug'];
                }
            }
        }
        $bb = get_option('_fl_builder_settings');
        $this->globals = is_object($bb) ? (array)$bb : (array)$bb;
    }

    // ================================================================================================ public API

    /** Pages, posts and other content built with Beaver Builder (excluding Themer layouts and saved templates). */
    public static function builder_posts(): array
    {
        global $wpdb;
        $ids = $wpdb->get_col("SELECT DISTINCT pm.post_id FROM {$wpdb->postmeta} pm JOIN {$wpdb->posts} p ON p.ID = pm.post_id
            WHERE pm.meta_key = '_fl_builder_data' AND p.post_type NOT IN ('revision','fl-theme-layout','fl-builder-template','nav_menu_item')
            AND p.post_status IN ('publish','draft','private','pending','future') ORDER BY p.post_type, p.menu_order, p.ID");
        $out = [];
        foreach ($ids as $id) {
            $post = get_post((int)$id);
            $enabled = (bool)get_post_meta($post->ID, '_fl_builder_enabled', true);
            $converted = (bool)get_post_meta($post->ID, self::META_CONVERTED, true);
            if ($enabled || $converted) {
                $out[] = $post;
            }
        }
        return $out;
    }

    /** Themer layouts (headers, footers, parts, singular, archive, 404). */
    public static function themer_layouts(): array
    {
        return get_posts(['post_type' => 'fl-theme-layout', 'post_status' => ['publish', 'draft', 'private'], 'numberposts' => -1, 'orderby' => 'ID', 'order' => 'ASC']);
    }

    /**
     * Converts one post's layout. Returns ['markup' => string, 'report' => array].
     */
    public function convert_post(int $post_id, string $context = 'page'): array
    {
        $this->report = ['unconverted' => [], 'notes' => [], 'blocks' => 0];
        $this->context = $context;
        $nodes = $this->nodes(get_post_meta($post_id, '_fl_builder_data', true));
        $kids = $this->children_map($nodes);
        $this->tree = $kids;
        $blocks = [];
        foreach ($kids[''] ?? [] as $row) {
            if ($row['type'] === 'row') {
                $b = $this->row($row, $kids);
                if ($b !== '') {
                    $blocks[] = $b;
                } elseif (empty($kids[$row['node']])) {
                    // Often a leftover empty row, which Beaver Builder does not show either. Named in case the
                    // original page has content there that this copy of the site lost.
                    $this->report['notes'][] = 'A row with nothing in it was left out (Beaver Builder row ' . $row['node'] . '). If the original page shows content there, it is missing from this site\'s data.';
                }
            }
        }
        // Modules and columns whose parent is not in the layout: Beaver Builder does not show them, so they are not
        // converted, but they are named so that lost content is noticed.
        if (!empty($kids[''])) {
            $stranded = [];
            foreach ($nodes as $node) {
                if ($node['type'] !== 'row' && !isset($nodes[$node['parent']])) {
                    $stranded[] = $node['type'] === 'module' ? (string)($node['settings']['type'] ?? 'module') : $node['type'];
                }
            }
            if ($stranded) {
                $this->report['notes'][] = sprintf('%d items are not attached to any row (%s) and were left out; Beaver Builder does not show them either.', count($stranded), implode(', ', array_unique($stranded)));
            }
        }
        if (!$blocks && empty($kids[''])) {
            // A saved module or saved column has no row: its top node's parent is not part of the layout.
            $roots = array_filter($nodes, static fn($n) => !isset($nodes[$n['parent']]));
            usort($roots, static fn($a, $b) => $a['position'] <=> $b['position']);
            foreach ($roots as $node) {
                if ($node['type'] === 'module') {
                    $b = $this->module($node);
                } elseif ($node['type'] === 'column-group') {
                    $b = $this->column_group($node, $kids);
                } elseif ($node['type'] === 'column') {
                    $b = implode("\n\n", $this->column_content($node, $kids));
                } else {
                    continue;
                }
                if ($b !== '') {
                    $blocks[] = $b;
                }
            }
        }
        $markup = implode("\n\n", $blocks);
        // Themer shortcodes left in the text only work while Themer is active. Say so.
        if (preg_match_all('/\[wpbb(?:-if)? ([a-z_]+:[a-z_]+)/', $markup, $left)) {
            foreach (array_unique($left[1]) as $tag) {
                $this->report['unconverted'][] = 'field connection shortcode [wpbb ' . $tag . ']';
            }
        }
        $this->report['blocks'] = substr_count($markup, '<!-- wp:');
        $this->report['notes'] = array_values(array_unique($this->report['notes']));
        return ['markup' => $markup, 'report' => $this->report];
    }

    /**
     * Converts a single module from its settings, without a layout around it. Used by tests and tools.
     *
     * @param array $settings Module settings, including "type".
     * @return array{markup:string,report:array}
     */
    public function convert_module(array $settings): array
    {
        $this->report = ['unconverted' => [], 'notes' => [], 'blocks' => 0];
        $this->context = 'page';
        $markup = $this->module(['node' => 'swp-test', 'type' => 'module', 'parent' => '', 'position' => 0, 'settings' => json_decode(wp_json_encode($settings), true) ?: []]);
        $this->report['blocks'] = substr_count($markup, '<!-- wp:');
        $this->report['notes'] = array_values(array_unique($this->report['notes']));
        return ['markup' => $markup, 'report' => $this->report];
    }

    /** Whether there is a handler for a module type (as opposed to the "could not be converted" placeholder). */
    public function handles(string $type): bool
    {
        $result = $this->convert_module(['type' => $type]);
        return !in_array($type, $result['report']['unconverted'], true);
    }

    /** Converts and saves a post. Beaver Builder data is kept so it can be reverted. */
    public function apply(int $post_id): array
    {
        $post = get_post($post_id);
        if (!$post) {
            return ['ok' => false, 'error' => 'Post not found'];
        }
        $result = $this->convert_post($post_id, 'page');
        if (trim($result['markup']) === '') {
            return ['ok' => false, 'error' => 'The layout produced no content.'] + $result;
        }
        if (!get_post_meta($post_id, self::META_CONVERTED, true)) {
            update_post_meta($post_id, self::META_PREV_CONTENT, wp_slash($post->post_content));
            update_post_meta($post_id, self::META_PREV_TEMPLATE, (string)get_post_meta($post_id, '_wp_page_template', true));
        }
        $saved = wp_update_post(wp_slash(['ID' => $post_id, 'post_content' => $result['markup']]), true);
        if (is_wp_error($saved)) {
            return ['ok' => false, 'error' => $saved->get_error_message()] + $result;
        }
        update_post_meta($post_id, '_fl_builder_enabled', 0);
        update_post_meta($post_id, self::META_CONVERTED, time());
        // Beaver Builder pages carry their own hero/title, so use the theme's title-less page template if it has one.
        if ($post->post_type === 'page' && $this->theme_has_template('page-no-title')) {
            update_post_meta($post_id, '_wp_page_template', 'page-no-title');
        }
        return ['ok' => true] + $result;
    }

    /** Restores the content and Beaver Builder state from before conversion. */
    public static function revert(int $post_id): bool
    {
        if (!get_post_meta($post_id, self::META_CONVERTED, true)) {
            return false;
        }
        $prev = (string)get_post_meta($post_id, self::META_PREV_CONTENT, true);
        wp_update_post(wp_slash(['ID' => $post_id, 'post_content' => $prev]));
        update_post_meta($post_id, '_fl_builder_enabled', 1);
        $tpl = (string)get_post_meta($post_id, self::META_PREV_TEMPLATE, true);
        if ($tpl === '') {
            delete_post_meta($post_id, '_wp_page_template');
        } else {
            update_post_meta($post_id, '_wp_page_template', $tpl);
        }
        delete_post_meta($post_id, self::META_CONVERTED);
        delete_post_meta($post_id, self::META_PREV_CONTENT);
        delete_post_meta($post_id, self::META_PREV_TEMPLATE);
        return true;
    }

    /**
     * Converts a Themer header/footer/part into a template part for the active block theme (stored like a Site
     * Editor customization, so the theme's own file stays as the fallback). Returns the template part post ID.
     */
    public function apply_themer_part(int $layout_id, string $slug, string $area): array
    {
        if (!function_exists('wp_is_block_theme') || !wp_is_block_theme()) {
            return ['ok' => false, 'error' => 'Activate the block theme first: template parts belong to the active theme.'];
        }
        $result = $this->convert_post($layout_id, 'themer');
        $theme = get_stylesheet();
        $existing = get_posts(['post_type' => 'wp_template_part', 'name' => $slug, 'post_status' => ['publish', 'draft'], 'numberposts' => 1,
            'tax_query' => [['taxonomy' => 'wp_theme', 'field' => 'name', 'terms' => $theme]]]);
        $postarr = ['post_type' => 'wp_template_part', 'post_name' => $slug, 'post_title' => ucwords(str_replace('-', ' ', $slug)),
            'post_status' => 'publish', 'post_content' => $result['markup']];
        if ($existing) {
            $postarr['ID'] = $existing[0]->ID;
        }
        $id = wp_insert_post(wp_slash($postarr), true);
        if (is_wp_error($id)) {
            return ['ok' => false, 'error' => $id->get_error_message()] + $result;
        }
        wp_set_post_terms($id, [$theme], 'wp_theme');
        wp_set_post_terms($id, [$area], 'wp_template_part_area');
        update_post_meta($layout_id, '_swp_bb_template_part', $id);
        return ['ok' => true, 'id' => $id] + $result;
    }

    // ================================================================================================ layout tree

    private function nodes($data): array
    {
        if (is_string($data)) {
            $data = maybe_unserialize($data);
        }
        $out = [];
        foreach ((array)$data as $id => $node) {
            $n = json_decode(wp_json_encode($node), true);
            if (!is_array($n) || empty($n['type'])) {
                continue;
            }
            $n['node'] = $n['node'] ?? (string)$id;
            $n['parent'] = (string)($n['parent'] ?? '');
            $n['position'] = (int)($n['position'] ?? 0);
            $n['settings'] = is_array($n['settings'] ?? null) ? $n['settings'] : [];
            $out[$n['node']] = $n;
        }
        return $out;
    }

    private function children_map(array $nodes): array
    {
        $kids = [];
        foreach ($nodes as $n) {
            $parent = isset($nodes[$n['parent']]) ? $n['parent'] : '';
            if ($parent === '' && $n['type'] !== 'row') {
                continue; // orphaned node: not rendered by Beaver Builder either
            }
            $kids[$parent][] = $n;
        }
        foreach ($kids as &$list) {
            usort($list, static fn($a, $b) => $a['position'] <=> $b['position']);
        }
        return $kids;
    }

    // ================================================================================================ rows / columns

    private function row(array $row, array $kids): string
    {
        $s = $row['settings'];
        $inner = [];
        foreach ($kids[$row['node']] ?? [] as $group) {
            if ($group['type'] === 'column-group') {
                $b = $this->column_group($group, $kids);
                if ($b !== '') {
                    $inner[] = $b;
                }
            }
        }
        if (!$inner) {
            return '';
        }
        $attrs = [];
        $classes = [];
        $styles = [];
        if (($s['width'] ?? 'fixed') === 'full') {
            $attrs['align'] = 'full';
        }
        $attrs['layout'] = ['type' => ($s['content_width'] ?? 'fixed') === 'full' ? 'default' : 'constrained'];
        $padding = $this->spacing($s, 'padding', 'row');
        $margin = $this->spacing($s, 'margin', 'row');
        $spacing = ['margin' => ['top' => $margin['top'] ?? '0', 'bottom' => $margin['bottom'] ?? '0']];
        if ($padding) {
            $spacing['padding'] = $padding;
        }
        $this->extra_classes($s, $attrs, $classes);
        $minHeight = $this->min_height($s);

        $bgType = $s['bg_type'] ?? 'none';
        if ($bgType === 'photo' && (!empty($s['bg_image']) || !empty($s['bg_image_src']))) {
            return $this->cover((int)($s['bg_image'] ?? 0), (string)($s['bg_image_src'] ?? ''), $s, $attrs, $classes, $spacing, $minHeight, $inner);
        }
        if ($bgType === 'slideshow') {
            $slideshow = $this->slideshow_row($s, $attrs, $classes, $spacing, $minHeight, $inner);
            if ($slideshow !== '') {
                return $slideshow;
            }
        }
        if (in_array($bgType, ['video', 'slideshow', 'embed', 'parallax'], true)) {
            $this->report['notes'][] = "A row used a $bgType background; it was converted without it.";
        }
        if ($bgType === 'color' && !empty($s['bg_color'])) {
            $this->color($attrs, $classes, $styles, 'background', $s['bg_color']);
        }
        if (!empty($s['text_color'])) {
            $this->color($attrs, $classes, $styles, 'text', $s['text_color']);
        }
        if ($minHeight) {
            $attrs['style']['dimensions']['minHeight'] = $minHeight;
            $styles[] = 'min-height:' . $minHeight;
        }
        return $this->group($attrs, $classes, $styles, $spacing, $inner);
    }

    /**
     * A row whose background is a slideshow of photos from the media library: this plugin's Slideshow Background
     * block, holding a Group with the row's width, padding and text colour. '' when the row has no usable photos.
     */
    private function slideshow_row(array $s, array $attrs, array $classes, array $spacing, string $minHeight, array $inner): string
    {
        if (($s['ss_source'] ?? 'wordpress') !== 'wordpress') {
            return ''; // photos from a SmugMug feed: reported by the caller as a lost background
        }
        $images = [];
        $photos = $s['ss_photos'] ?? [];
        $photos = is_string($photos) ? (json_decode($photos, true) ?: []) : (array)$photos;
        foreach ($photos as $id) {
            $url = is_numeric($id) ? (string)wp_get_attachment_url((int)$id) : '';
            if ($url !== '') {
                $images[] = ['id' => (int)$id, 'url' => $url];
            }
        }
        if (!$images) {
            return '';
        }
        $transition = (string)($s['ss_transition'] ?? 'fade');
        if (!in_array($transition, ['fade', 'kenBurns', 'none'], true)) {
            $this->report['notes'][] = 'A background slideshow used the "' . $transition . '" transition; it now fades.';
        }
        $block = ['images' => $images];
        if ($transition === 'kenBurns') {
            $block['effect'] = 'zoom';
        }
        $seconds = (float)($s['ss_speed'] ?? 3);
        if ($seconds > 0 && $seconds != 3.0) {
            $block['seconds'] = $seconds;
        }
        $fade = (float)($s['ss_transitionDuration'] ?? $s['ss_transition_duration'] ?? 1);
        if ($fade > 0 && $fade != 1.0) {
            $block['fadeSeconds'] = $fade;
        }
        if (in_array($s['ss_randomize'] ?? 'false', ['true', '1', 1, true], true)) {
            $block['random'] = true;
        }
        $type = $s['bg_overlay_type'] ?? 'color';
        if ($type === 'color' && !empty($s['bg_overlay_color'])) {
            [$hex, $alpha] = $this->rgba((string)$s['bg_overlay_color']);
            if ($hex !== '' && $alpha > 0) {
                $block['overlayColor'] = $hex;
                $block['overlayOpacity'] = (int)round($alpha * 100);
            }
        } elseif ($type === 'gradient') {
            $block['overlayColor'] = '#000000';
            $block['overlayOpacity'] = 30;
            $this->report['notes'][] = 'A gradient background overlay became a 30% dark overlay.';
        }
        if ($minHeight !== '') {
            $block['minHeight'] = $minHeight;
        }
        // Last, where the editor writes them.
        foreach (['align', 'anchor'] as $key) {
            if (!empty($attrs[$key])) {
                $block[$key] = $attrs[$key];
            }
        }
        // The row's own box: its content width, padding, extra classes and text colour.
        $group = array_diff_key($attrs, ['align' => 1, 'anchor' => 1]);
        $styles = [];
        if (!empty($s['text_color'])) {
            $this->color($group, $classes, $styles, 'text', $s['text_color']);
        }
        unset($spacing['margin']);
        return $this->block('starterwp/slideshow', $block, '', [$this->group($group, $classes, $styles, $spacing, $inner)], '');
    }

    /** Wraps slides in this plugin's Carousel block. $o: autoplay, seconds, moveSeconds, effect, pauseOnHover, dots, arrows, label. */
    private function carousel(array $slides, array $o): string
    {
        $slides = array_values(array_filter($slides, static fn($b) => trim((string)$b) !== ''));
        if (count($slides) < 2) {
            return implode("\n\n", $slides);
        }
        $defaults = ['label' => 'Carousel', 'effect' => 'slide', 'autoplay' => true, 'seconds' => 10, 'moveSeconds' => 0.5, 'pauseOnHover' => true, 'dots' => true, 'arrows' => false];
        $attrs = [];
        foreach ($defaults as $key => $default) {
            if (array_key_exists($key, $o) && $o[$key] != $default) {
                $attrs[$key] = $o[$key];
            }
        }
        return $this->block('starterwp/carousel', $attrs, '', $slides, '');
    }

    private function column_group(array $group, array $kids): string
    {
        $cols = array_values(array_filter($kids[$group['node']] ?? [], static fn($c) => $c['type'] === 'column'));
        if (!$cols) {
            return '';
        }
        if (count($cols) === 1) {
            $col = $cols[0];
            $content = $this->column_content($col, $kids);
            $s = $col['settings'];
            $attrs = [];
            $classes = [];
            $styles = [];
            $hasBg = (($s['bg_type'] ?? '') === 'color' && !empty($s['bg_color'])) || !empty($s['text_color']);
            $padding = $this->spacing($s, 'padding', 'column');
            $this->extra_classes($s, $attrs, $classes);
            if (($s['bg_type'] ?? '') === 'photo' && (!empty($s['bg_image']) || !empty($s['bg_image_src']))) {
                return $this->cover((int)($s['bg_image'] ?? 0), (string)($s['bg_image_src'] ?? ''), $s, $attrs + ['layout' => ['type' => 'constrained']], $classes, $padding ? ['padding' => $padding] : [], '', $content);
            }
            if (!$hasBg && !$padding && !$classes && empty($attrs['anchor'])) {
                return implode("\n\n", $content);
            }
            if (!$content) {
                return '';
            }
            if (($s['bg_type'] ?? '') === 'color' && !empty($s['bg_color'])) {
                $this->color($attrs, $classes, $styles, 'background', $s['bg_color']);
            }
            if (!empty($s['text_color'])) {
                $this->color($attrs, $classes, $styles, 'text', $s['text_color']);
            }
            $attrs['layout'] = ['type' => 'constrained'];
            return $this->group($attrs, $classes, $styles, $padding ? ['padding' => $padding] : [], $content);
        }

        $columns = [];
        foreach ($cols as $col) {
            $columns[] = $this->column($col, $kids);
        }
        // Beaver Builder column margins are the gutters between columns; the Columns block has one gap setting instead.
        $gap = 0.0;
        foreach ($cols as $col) {
            $gap = max($gap, (float)($col['settings']['margin_left'] ?? 0) + (float)($col['settings']['margin_right'] ?? 0));
        }
        $attrs = [];
        if ($gap > 0) {
            $g = rtrim(rtrim(number_format($gap, 2, '.', ''), '0'), '.') . 'px';
            $attrs['style']['spacing']['blockGap'] = ['top' => $g, 'left' => $g];
        }
        return $this->block('core/columns', $attrs, '<div class="wp-block-columns">', $columns, '</div>');
    }

    private function column(array $col, array $kids): string
    {
        $s = $col['settings'];
        $content = $this->column_content($col, $kids);
        $attrs = [];
        $classes = ['wp-block-column'];
        $styles = [];
        $valign = ['middle' => 'center', 'center' => 'center', 'bottom' => 'bottom', 'top' => 'top'][$s['content_alignment'] ?? ''] ?? '';
        if ($valign && $valign !== 'top') {
            $attrs['verticalAlignment'] = $valign;
            $classes[] = 'is-vertically-aligned-' . $valign;
        }
        $width = (float)($s['size'] ?? 0);
        if ($width > 0) {
            $w = rtrim(rtrim(number_format($width, 2, '.', ''), '0'), '.') . '%';
            $attrs['width'] = $w;
        }
        $padding = $this->spacing($s, 'padding', 'column');
        if ($padding) {
            $attrs['style']['spacing']['padding'] = $padding;
            foreach ($padding as $side => $v) {
                $styles[] = "padding-$side:$v";
            }
        }
        $this->extra_classes($s, $attrs, $classes);
        $bgType = $s['bg_type'] ?? '';
        if ($bgType === 'photo' && (!empty($s['bg_image']) || !empty($s['bg_image_src']))) {
            // Photo background: a cover inside the column (stretched to the column height when it has no content).
            $content = [$this->cover((int)($s['bg_image'] ?? 0), (string)($s['bg_image_src'] ?? ''), $s, $content ? ['layout' => ['type' => 'constrained']] : [], $content ? [] : ['swp-fill'], [], $content ? '' : '100%', $content)];
        } elseif ($bgType === 'color' && !empty($s['bg_color'])) {
            $this->color($attrs, $classes, $styles, 'background', $s['bg_color']);
        }
        if (!empty($s['text_color'])) {
            $this->color($attrs, $classes, $styles, 'text', $s['text_color']);
        }
        if (isset($attrs['width'])) {
            $styles[] = 'flex-basis:' . $attrs['width'];
        }
        $open = '<div class="' . esc_attr(implode(' ', array_unique($classes))) . '"' . ($styles ? ' style="' . esc_attr(implode(';', $styles)) . '"' : '') . $this->anchor_attr($attrs) . '>';
        return $this->block('core/column', $attrs, $open, $content, '</div>');
    }

    /** @return string[] */
    private function column_content(array $col, array $kids): array
    {
        $out = [];
        foreach ($kids[$col['node']] ?? [] as $child) {
            if ($child['type'] === 'module') {
                $b = $this->module($child);
                if ($b !== '') {
                    $out[] = $b;
                }
            } elseif ($child['type'] === 'column-group') {
                $b = $this->column_group($child, $kids);
                if ($b !== '') {
                    $out[] = $b;
                }
            }
        }
        return $out;
    }

    // ================================================================================================ modules

    private function module(array $m): string
    {
        $s = $m['settings'];
        $type = (string)($s['type'] ?? '');
        $this->nodeId = (string)($m['node'] ?? '');
        $connected = $this->connected($type, $s);
        if ($connected !== null) {
            return !empty($s['responsive_display']) ? $this->wrap_visibility($connected, (string)$s['responsive_display']) : $connected;
        }
        $out = '';
        switch ($type) {
            case 'heading':
                $out = $this->heading_module($s);
                break;
            case 'rich-text':
                $out = $this->rich_text_module($s);
                break;
            case 'photo':
                $out = $this->photo_module($s);
                break;
            case 'button':
                $out = $this->button_module($s);
                break;
            case 'html':
                $out = $this->html_module($s);
                break;
            case 'icon':
                $out = $this->icon_module($s);
                break;
            case 'icon-group':
                $out = $this->icon_group_module($s);
                break;
            case 'photo-gallery':
            case 'gallery':
                $out = $this->gallery_module($s);
                break;
            case 'content-slider':
                $out = $this->slider_module($s);
                break;
            case 'advanced-accordion':
            case 'accordion':
                $out = $this->accordion_module($s);
                break;
            case 'uabb-faq':
                $out = $this->faq_module($s);
                break;
            case 'adv-testimonials':
                $out = $this->testimonials_module($s);
                break;
            case 'uabb-wp-forms-styler':
                $out = $this->wpforms_module($s);
                break;
            case 'uabb-advanced-menu':
            case 'menu':
                $out = $this->menu_module($s);
                break;
            case 'separator':
            case 'uabb-separator':
                $out = $this->block('core/separator', [], '<hr class="wp-block-separator has-alpha-channel-opacity"/>');
                break;
            default:
                $extra = $this->extra_module($type, $s);
                if ($extra !== null) {
                    $out = $extra;
                    break;
                }
                $this->report['unconverted'][] = $type ?: 'unknown';
                $out = $this->block('core/html', [], '<div class="swp-unconverted">' . esc_html(sprintf('Beaver Builder module "%s" could not be converted automatically. Rebuild this part with blocks.', $type)) . '</div>');
        }
        if ($out !== '' && !empty($s['responsive_display'])) {
            $out = $this->wrap_visibility($out, (string)$s['responsive_display']);
        }
        return $out;
    }

    private function heading_module(array $s): string
    {
        $level = (int)substr((string)($s['tag'] ?? 'h2'), 1) ?: 2;
        $text = (string)($s['heading'] ?? '');
        if (trim(wp_strip_all_tags(str_replace('&nbsp;', ' ', $text))) === '') {
            return '';
        }
        $text = preg_replace('/^(&nbsp;|\s)+/', '', $text);
        if (!empty($s['link'])) {
            $text = sprintf('<a href="%s"%s>%s</a>', esc_url($s['link']), ($s['link_target'] ?? '') === '_blank' ? ' target="_blank" rel="noreferrer noopener"' : '', $text);
        }
        $typo = $this->typography($s['typography'] ?? []);
        return $this->heading($text, $level, ['color' => $s['color'] ?? '', 'align' => $typo['align'] ?: ($s['alignment'] ?? $s['align'] ?? ''), 'fontSize' => $typo['size'], 'transform' => $typo['transform']]);
    }

    private function rich_text_module(array $s): string
    {
        $html = (string)($s['text'] ?? '');
        if ($this->context === 'themer' && strpos($html, '[wpbb site:year') !== false) {
            return $this->copyright($html, $s);
        }
        $typo = $this->typography($s['typography'] ?? []);
        return implode("\n\n", $this->html_to_blocks($html, ['color' => $s['color'] ?? '', 'align' => $typo['align']]));
    }

    private function copyright(string $html, array $s): string
    {
        $align = '';
        if (preg_match('/text-align:\s*(left|center|right)/i', $html, $m)) {
            $align = strtolower($m[1]);
        }
        $text = trim(html_entity_decode(wp_strip_all_tags($html), ENT_QUOTES, 'UTF-8'));
        $text = preg_replace('/\[wpbb site:year[^\]]*\]/', '{year}', $text);
        $text = preg_replace('/\[wpbb site:title[^\]]*\]/', '{site}', $text);
        $attrs = ['format' => $text];
        if ($align && $align !== 'left') {
            $attrs['style']['typography']['textAlign'] = $align;
        }
        if (!empty($s['color'])) {
            $hex = $this->hex((string)$s['color']);
            if (isset($this->palette[$hex])) {
                $attrs['textColor'] = $this->palette[$hex];
            } elseif ($hex) {
                $attrs['style']['color']['text'] = $hex;
            }
        }
        return $this->block('starterwp/copyright', $attrs, '', [], '', true);
    }

    private function photo_module(array $s): string
    {
        $id = (int)($s['photo'] ?? 0);
        $src = (string)($s['photo_src'] ?? ($s['photo_url'] ?? ''));
        if (($s['photo_source'] ?? 'library') === 'url' && !empty($s['photo_url'])) {
            $src = (string)$s['photo_url'];
            $id = 0;
        }
        if ($src === '' && $id) {
            $src = (string)wp_get_attachment_url($id);
        }
        if ($src === '') {
            return '';
        }
        // A Themer photo linked to the site's home page is the site logo.
        $link = $s['connections']['link_url'] ?? null;
        if ($this->context === 'themer' && is_array($link) && ($link['property'] ?? '') === 'url' && ($link['object'] ?? '') === 'site' && $id) {
            set_theme_mod('custom_logo', $id);
            $attrs = ['shouldSyncIcon' => false];
            if (!empty($s['width'])) {
                $attrs['width'] = (int)$s['width'];
            }
            return $this->block('core/site-logo', $attrs, '', [], '', true);
        }
        $href = '';
        $lightbox = false;
        switch ($s['link_type'] ?? '') {
            case 'url':
                $href = (string)($s['link_url'] ?? '');
                break;
            case 'lightbox':
                $lightbox = true;
                break;
            case 'file':
                $href = $id ? (string)wp_get_attachment_url($id) : $src;
                break;
            case 'page':
                $href = $id ? (string)get_attachment_link($id) : '';
                break;
        }
        $caption = '';
        if (($s['show_caption'] ?? '0') !== '0' && $id) {
            $caption = (string)wp_get_attachment_caption($id);
        }
        return $this->image($id, $src, [
            'align' => (string)($s['align'] ?? ''),
            'width' => !empty($s['width']) ? (int)$s['width'] : 0,
            'href' => $href,
            'target' => ($s['link_url_target'] ?? '') === '_blank',
            'lightbox' => $lightbox,
            'caption' => $caption,
        ]);
    }

    private function button_module(array $s): string
    {
        $text = trim((string)($s['text'] ?? ''));
        if ($text === '') {
            return '';
        }
        $bg = (string)($s['bg_color'] ?? '');
        $fg = (string)($s['text_color'] ?? '');
        if ($bg === '' && ($s['style'] ?? 'flat') !== 'transparent') {
            // Beaver Builder's own default button look.
            $bg = $bg ?: 'fafafa';
            $fg = $fg ?: '333333';
        }
        $button = $this->button($text, (string)($s['link'] ?? ''), ($s['link_target'] ?? '') === '_blank', $bg, $fg);
        $justify = ['center' => 'center', 'right' => 'right'][$s['align'] ?? ''] ?? '';
        $attrs = $justify ? ['layout' => ['type' => 'flex', 'justifyContent' => $justify]] : [];
        return $this->block('core/buttons', $attrs, '<div class="wp-block-buttons">', [$button], '</div>');
    }

    private function html_module(array $s): string
    {
        $html = trim((string)($s['html'] ?? ''));
        if ($html === '') {
            return '';
        }
        if ($html === wp_strip_all_tags($html) && !preg_match('/^\[[a-z][\w-]*(\s[^\]]*)?\]$/i', $html)) {
            return $this->paragraph(esc_html($html), []);
        }
        return $this->structured_html_module($html);
    }

    private function icon_module(array $s): string
    {
        $icon = $this->icon_block((string)($s['icon'] ?? ''), [
            'label' => (string)($s['sr_text'] ?? ''),
            'size' => (int)($s['size'] ?? 30),
            'color' => $s['color'] ?? '',
            'background' => $s['bg_color'] ?? '',
            'justify' => (string)($s['align'] ?? 'left'),
            'url' => (string)($s['link'] ?? ''),
            'newTab' => ($s['link_target'] ?? '') === '_blank',
        ]);
        $text = trim((string)($s['text'] ?? ''));
        if ($text === '' || trim(wp_strip_all_tags($text)) === '') {
            return $icon;
        }
        $content = array_merge([$icon], $this->html_to_blocks($text, []));
        return $this->group(['layout' => ['type' => 'flex', 'flexWrap' => 'nowrap', 'verticalAlignment' => 'center']], [], [], [], $content);
    }

    private function icon_group_module(array $s): string
    {
        $icons = $this->list_setting($s['icons'] ?? []);
        $services = ['instagram' => 'instagram', 'google' => 'google', 'yelp' => 'yelp', 'facebook' => 'facebook', 'facebook-f' => 'facebook',
            'facebook-square' => 'facebook', 'twitter' => 'x', 'x-twitter' => 'x', 'linkedin' => 'linkedin', 'linkedin-in' => 'linkedin',
            'youtube' => 'youtube', 'tiktok' => 'tiktok', 'pinterest' => 'pinterest', 'pinterest-p' => 'pinterest', 'whatsapp' => 'whatsapp',
            'threads' => 'threads', 'vimeo' => 'vimeo', 'github' => 'github', 'tumblr' => 'tumblr', 'snapchat' => 'snapchat', 'reddit' => 'reddit',
            'envelope' => 'mail', 'twitch' => 'twitch', 'spotify' => 'spotify', 'etsy' => 'etsy', 'amazon' => 'amazon', 'bandcamp' => 'bandcamp'];
        $links = [];
        $allSocial = true;
        $newTab = false;
        foreach ($icons as $it) {
            $name = $this->fa_name((string)($it['icon'] ?? ''))[1];
            $service = $services[$name] ?? null;
            if (!$service) {
                $allSocial = false;
            }
            $links[] = ['service' => $service, 'url' => (string)($it['link'] ?? ''), 'icon' => (string)($it['icon'] ?? ''), 'label' => (string)($it['sr_text'] ?? '')];
            $newTab = $newTab || ($it['link_target'] ?? '') === '_blank';
        }
        if (!$links) {
            return '';
        }
        $justify = ['center' => 'center', 'right' => 'right'][$s['align'] ?? ''] ?? '';
        if ($allSocial) {
            $size = (int)($s['size'] ?? 24);
            $sizeClass = $size <= 18 ? 'has-small-icon-size' : ($size <= 28 ? '' : ($size <= 40 ? 'has-large-icon-size' : 'has-huge-icon-size'));
            $attrs = [];
            $classes = ['wp-block-social-links'];
            if ($sizeClass) {
                $attrs['size'] = $sizeClass;
                $classes[] = $sizeClass;
            }
            $hex = $this->hex((string)($s['icons_color'] ?? ''));
            if ($hex) {
                if (isset($this->palette[$hex])) {
                    $attrs['iconColor'] = $this->palette[$hex];
                } else {
                    $attrs['customIconColor'] = $hex;
                }
                $attrs['iconColorValue'] = $hex;
                $classes[] = 'has-icon-color';
            }
            if ($newTab) {
                $attrs['openInNewTab'] = true;
            }
            $attrs['className'] = 'is-style-logos-only';
            $classes[] = 'is-style-logos-only';
            if ($justify) {
                $attrs['layout'] = ['type' => 'flex', 'justifyContent' => $justify];
            }
            $inner = [];
            foreach ($links as $l) {
                $inner[] = $this->block('core/social-link', ['url' => $l['url'], 'service' => $l['service']], '', [], '', true);
            }
            $open = '<ul class="' . esc_attr(implode(' ', $classes)) . '"' . (!empty($attrs['iconColorValue']) && empty($attrs['iconColor']) ? '' : '') . '>';
            return $this->block('core/social-links', $attrs, $open, $inner, '</ul>');
        }
        $inner = [];
        foreach ($links as $l) {
            $inner[] = $this->icon_block($l['icon'], ['size' => (int)($s['size'] ?? 24), 'color' => $s['icons_color'] ?? '', 'url' => $l['url'], 'newTab' => $newTab, 'label' => $l['label']]);
        }
        return $this->group(['layout' => ['type' => 'flex', 'flexWrap' => 'wrap'] + ($justify ? ['justifyContent' => $justify] : [])], [], [], [], $inner);
    }

    private function gallery_module(array $s): string
    {
        $ids = $s['photos'] ?? $s['gallery'] ?? [];
        if (is_string($ids)) {
            $decoded = json_decode($ids, true);
            $ids = is_array($decoded) ? $decoded : explode(',', $ids);
        }
        $ids = array_values(array_filter(array_map('intval', (array)$ids)));
        if (!$ids) {
            return '';
        }
        $lightbox = in_array($s['click_action'] ?? '', ['lightbox'], true);
        $images = [];
        foreach ($ids as $id) {
            $url = wp_get_attachment_image_url($id, 'large');
            if (!$url) {
                continue;
            }
            $images[] = $this->image($id, $url, ['sizeSlug' => 'large', 'lightbox' => $lightbox, 'linkDestination' => 'none']);
        }
        if (($s['layout'] ?? '') === 'masonary' || ($s['layout'] ?? '') === 'masonry') {
            $this->report['notes'][] = 'The masonry gallery became a regular grid gallery.';
        }
        if (($s['filterable_gallery_enable'] ?? '') === 'yes') {
            $this->report['notes'][] = 'Gallery filter buttons were dropped (core galleries have no filters).';
        }
        $cols = max(1, min(8, (int)($s['grid_column'] ?? $s['photo_columns'] ?? 3)));
        return $this->block('core/gallery', ['columns' => $cols, 'linkTo' => 'none'],
            '<figure class="wp-block-gallery has-nested-images columns-' . $cols . ' is-cropped">', $images, '</figure>');
    }

    private function slider_module(array $s): string
    {
        $slides = [];
        foreach ($this->list_setting($s['slides'] ?? []) as $sl) {
            $url = (string)($sl['bg_photo_src'] ?? '');
            $id = (int)($sl['bg_photo'] ?? 0);
            if ($url === '' && !$id) {
                continue;
            }
            $color = $this->hex((string)($sl['title_color'] ?? $sl['text_color'] ?? ''));
            $slides[] = array_filter([
                'id' => $id ?: null,
                'url' => $url ?: (string)wp_get_attachment_url($id),
                'alt' => $id ? (string)get_post_meta($id, '_wp_attachment_image_alt', true) : '',
                'label' => (string)($sl['label'] ?? ''),
                'title' => (string)($sl['title'] ?? ''),
                'titleTag' => (string)($sl['title_tag'] ?? 'h2'),
                'text' => (string)($sl['text'] ?? ''),
                'link' => (string)($sl['link'] ?? ''),
                'linkTarget' => ($sl['link_target'] ?? '') === '_blank' ? true : null,
                'textColor' => $color ?: '#ffffff',
                'position' => (string)($sl['text_position'] ?? 'left'),
            ], static fn($v) => $v !== null && $v !== '');
            if (($sl['cta_type'] ?? 'none') === 'button' && !empty($sl['cta_text'])) {
                $this->report['notes'][] = 'Slider buttons became whole-slide links.';
            }
        }
        if (!$slides) {
            return '';
        }
        $attrs = [
            'slides' => $slides,
            'height' => (int)($s['height'] ?? 600),
            'autoplay' => ($s['auto_play'] ?? '1') === '1',
            'delay' => (float)($s['delay'] ?? 5),
            'speed' => (float)($s['speed'] ?? 0.5),
            'loop' => ($s['loop'] ?? 'true') === 'true',
            'arrows' => ($s['arrows'] ?? '1') === '1',
            'dots' => ($s['dots'] ?? '0') === '1',
            'transition' => ($s['transition'] ?? '') === 'fade' ? 'fade' : 'slide',
            'align' => 'full',
        ];
        return $this->block('starterwp/content-slider', $attrs, '', [], '', true);
    }

    private function accordion_module(array $s): string
    {
        $items = $this->list_setting($s['acc_items'] ?? $s['items'] ?? []);
        $out = [];
        foreach ($items as $i => $it) {
            $title = (string)($it['acc_title'] ?? $it['label'] ?? '');
            $body = (string)($it['ct_content'] ?? $it['content'] ?? '');
            if (($it['content_type'] ?? 'content') === 'raw' && !empty($it['ct_raw'])) {
                $body = (string)$it['ct_raw'];
            }
            if (($it['content_type'] ?? 'content') !== 'content' && ($it['content_type'] ?? 'content') !== 'raw') {
                $this->report['notes'][] = 'An accordion item showed a saved row/module/photo; only its text was kept.';
            }
            $out[] = $this->details($title, $this->html_to_blocks($body, []), $i === 0 && ($s['enable_first'] ?? 'no') === 'yes');
        }
        return implode("\n\n", $out);
    }

    private function faq_module(array $s): string
    {
        $items = $this->list_setting($s['faq_items'] ?? []);
        $out = [];
        foreach ($items as $i => $it) {
            $out[] = $this->details((string)($it['faq_question'] ?? ''), $this->html_to_blocks((string)($it['faq_answer'] ?? ''), []), $i === 0 && ($s['faq_enable_first'] ?? 'no') === 'yes');
        }
        if (($s['enable_schema'] ?? '') === 'yes') {
            $this->report['notes'][] = 'The FAQ module added FAQ schema; core Details blocks do not. Use an SEO plugin if you need it.';
        }
        return implode("\n\n", $out);
    }

    private function testimonials_module(array $s): string
    {
        $items = [];
        // The module keeps both a single testimonial and a list; which one shows depends on its layout setting.
        $layout = (string)($s['tetimonial_layout'] ?? $s['testimonial_layout'] ?? '');
        $list = $this->list_setting($s['testimonials'] ?? []);
        $single = !empty($s['testimonial_author_no_slider']) || !empty($s['testimonial_description']);
        if ($single && ($layout === 'box' || ($layout === '' && !$list))) {
            $items[] = ['author' => (string)($s['testimonial_author_no_slider'] ?? ''), 'designation' => (string)($s['testimonial_designation_no_slider'] ?? ''),
                'text' => (string)($s['testimonial_description'] ?? ''), 'rating' => (int)($s['box_rating'] ?? 5)];
        } else {
            foreach ($this->list_setting($s['testimonials'] ?? []) as $t) {
                $items[] = ['author' => (string)($t['testimonial_author'] ?? ''), 'designation' => (string)($t['testimonial_designation'] ?? ''),
                    'text' => (string)($t['testimonial'] ?? ''), 'rating' => (int)($t['slider_rating'] ?? 5)];
            }
        }
        $out = [];
        $slider = $layout === 'slider' || ($layout === '' && count($list) > 1);
        $nameFirst = $slider && ($s['testimonial_image_position'] ?? '') === 'top';
        foreach ($items as $it) {
            $inner = [];
            if (($s['enable_rating'] ?? 'no') === 'yes' && $it['rating'] > 0) {
                $stars = str_repeat('★', min(5, $it['rating']));
                $inner[] = $this->paragraph('<span aria-hidden="true">' . $stars . '</span><span class="screen-reader-text">' . esc_html(sprintf('%d out of 5 stars', min(5, $it['rating']))) . '</span>', ['align' => 'center', 'color' => 'daa520', 'className' => 'swp-rating']);
            }
            $textColor = (string)($s['testimonial_description_opt_color'] ?? '');
            $text = $this->html_to_blocks($it['text'], ['color' => $textColor, 'align' => $nameFirst ? 'center' : '']);
            $who = [];
            if ($it['author'] !== '') {
                $level = (int)substr((string)($s['testimonial_heading_tag_selection'] ?? 'h3'), 1) ?: 3;
                $who[] = $this->heading(esc_html($it['author']), $level, ['color' => $s['testimonial_heading_color'] ?? '', 'align' => 'center']);
            }
            if (trim($it['designation']) !== '' && $it['designation'] !== 'Designation') {
                $who[] = $this->paragraph(esc_html($it['designation']), ['align' => 'center', 'color' => $s['testimonial_designation_color'] ?? '']);
            }
            // With the photo set to "top", the module shows the name above the text.
            foreach ($nameFirst ? array_merge($who, $text) : array_merge($text, $who) as $b) {
                $inner[] = $b;
            }
            // A slide uses the full width of its carousel, as the module's slider did.
            $attrs = ['className' => 'swp-testimonial'] + ($slider ? [] : ['layout' => ['type' => 'constrained']]);
            $classes = ['swp-testimonial'];
            $styles = [];
            if (!empty($s['layout_background'])) {
                $this->color($attrs, $classes, $styles, 'background', $s['layout_background']);
            }
            $out[] = $this->group($attrs, $classes, $styles, ['padding' => ['top' => '30px', 'right' => '30px', 'bottom' => '30px', 'left' => '30px']], $inner);
        }
        if ($slider && count($out) > 1) {
            $navigation = (string)($s['navigation'] ?? 'wide');
            return $this->carousel($out, [
                'label' => 'Testimonials',
                'effect' => ($s['transition'] ?? 'horizontal') === 'fade' ? 'fade' : 'slide',
                'autoplay' => !in_array($s['auto_play'] ?? '1', ['0', 0, 'false', false, ''], true),
                'seconds' => (float)(trim((string)($s['pause'] ?? '')) ?: 10),
                'moveSeconds' => (float)(trim((string)($s['speed'] ?? '')) ?: 0.5),
                'pauseOnHover' => !in_array($s['auto_hover'] ?? '1', ['0', 0, 'false', false, ''], true),
                'dots' => in_array($navigation, ['wide', 'compact-wide'], true),
                'arrows' => in_array($navigation, ['compact', 'compact-wide'], true),
            ]);
        }
        return implode("\n\n", $out);
    }

    private function wpforms_module(array $s): string
    {
        $id = (int)($s['wp_form_id'] ?? $s['form_id'] ?? 0);
        if (!$id) {
            return '';
        }
        if (!function_exists('wpforms')) {
            $this->report['notes'][] = 'WPForms is not active; the form block will show once it is.';
        }
        return $this->block('wpforms/form-selector', ['formId' => (string)$id], '', [], '', true);
    }

    private function menu_module(array $s): string
    {
        $slug = (string)($s['wp_menu'] ?? $s['menu'] ?? '');
        $menu = $slug !== '' ? wp_get_nav_menu_object($slug) : false;
        if (!$menu) {
            $this->report['unconverted'][] = 'menu (menu "' . $slug . '" not found)';
            return '';
        }
        $ref = $this->navigation_for_menu($menu);
        $attrs = $ref ? ['ref' => $ref] : [];
        $text = $this->hex((string)($s['creative_menu_link_color'] ?? ''));
        if ($text) {
            if (isset($this->palette[$text])) {
                $attrs['textColor'] = $this->palette[$text];
            } else {
                $attrs['customTextColor'] = $text;
            }
        }
        $obg = $this->hex((string)($s['creative_menu_responsive_overlay_bg_color'] ?? ''));
        if ($obg) {
            if (isset($this->palette[$obg])) {
                $attrs['overlayBackgroundColor'] = $this->palette[$obg];
            } else {
                $attrs['customOverlayBackgroundColor'] = $obg;
            }
        }
        $otx = $this->hex((string)($s['creative_menu_responsive_link_color'] ?? ''));
        if ($otx) {
            if (isset($this->palette[$otx])) {
                $attrs['overlayTextColor'] = $this->palette[$otx];
            } else {
                $attrs['customOverlayTextColor'] = $otx;
            }
        }
        $attrs['overlayMenu'] = ($s['creative_menu_mobile_toggle'] ?? 'hamburger') === 'expanded' ? 'never' : 'mobile';
        $justify = ['center' => 'center', 'right' => 'right'][$s['creative_menu_alignment'] ?? ''] ?? '';
        if ($justify) {
            $attrs['layout'] = ['type' => 'flex', 'justifyContent' => $justify];
        }
        return $this->block('core/navigation', $attrs, '', [], '', true);
    }

    /** Creates (once) a wp_navigation menu from a classic menu and returns its ID. */
    private function navigation_for_menu(\WP_Term $menu): int
    {
        $existing = (int)get_term_meta($menu->term_id, '_swp_wp_navigation_id', true);
        if ($existing && get_post_status($existing) === 'publish') {
            return $existing;
        }
        if (!class_exists('WP_Classic_To_Block_Menu_Converter')) {
            return 0;
        }
        $content = WP_Classic_To_Block_Menu_Converter::convert($menu);
        if (is_wp_error($content) || $content === '') {
            return 0;
        }
        $id = wp_insert_post(wp_slash(['post_type' => 'wp_navigation', 'post_status' => 'publish', 'post_title' => $menu->name, 'post_content' => $content]), true);
        if (is_wp_error($id)) {
            return 0;
        }
        update_term_meta($menu->term_id, '_swp_wp_navigation_id', $id);
        return (int)$id;
    }

    // ================================================================================================ HTML → blocks

    /** @return string[] */
    public function html_to_blocks(string $html, array $ctx): array
    {
        $html = trim($html);
        if ($html === '') {
            return [];
        }
        if (!preg_match('/<(p|div|h[1-6]|ul|ol|blockquote|table|figure|section|hr|iframe|pre)\b/i', $html)) {
            $html = wpautop($html);
        }
        $doc = new DOMDocument();
        libxml_use_internal_errors(true);
        $doc->loadHTML('<?xml encoding="utf-8"?><html><body><div id="swp-root">' . $html . '</div></body></html>', LIBXML_NOERROR | LIBXML_NOWARNING);
        libxml_clear_errors();
        $root = $doc->getElementById('swp-root');
        return $root ? $this->dom_blocks($root, $ctx) : [$this->paragraph($html, $ctx)];
    }

    /** @return string[] */
    private function dom_blocks(DOMNode $parent, array $ctx): array
    {
        $out = [];
        $inline = '';
        $flush = function () use (&$inline, &$out, $ctx) {
            $t = trim(preg_replace('/^(\s|&nbsp;|<br\s*\/?>)+|(\s|&nbsp;|<br\s*\/?>)+$/u', '', $inline));
            if ($t !== '') {
                $out[] = $this->paragraph($t, $ctx);
            }
            $inline = '';
        };
        foreach ($parent->childNodes as $node) {
            if ($node instanceof DOMText) {
                $inline .= htmlspecialchars($node->nodeValue, ENT_NOQUOTES, 'UTF-8');
                continue;
            }
            if (!$node instanceof DOMElement) {
                continue;
            }
            $tag = strtolower($node->nodeName);
            if (in_array($tag, ['a', 'strong', 'b', 'em', 'i', 'span', 'br', 'u', 'sup', 'sub', 'small', 'mark', 'code', 'abbr', 'img'], true)
                && !($tag === 'img' && trim($inline) === '' && $this->is_last_meaningful($node))) {
                $inline .= $node->ownerDocument->saveHTML($node);
                continue;
            }
            $flush();
            $align = '';
            if (preg_match('/text-align:\s*(left|center|right|justify)/i', (string)$node->getAttribute('style'), $m)) {
                $align = strtolower($m[1]);
            }
            $c = $align ? array_merge($ctx, ['align' => $align]) : $ctx;
            switch ($tag) {
                case 'p':
                    $inner = trim(preg_replace('/^(\s|&nbsp;|<br\s*\/?>)+|(\s|&nbsp;|<br\s*\/?>)+$/u', '', $this->inner_html($node)));
                    if ($inner !== '') {
                        $out[] = $this->paragraph($inner, $c);
                    }
                    break;
                case 'h1': case 'h2': case 'h3': case 'h4': case 'h5': case 'h6':
                    $inner = trim($this->inner_html($node));
                    if (trim(wp_strip_all_tags(str_replace('&nbsp;', '', $inner))) !== '') {
                        $out[] = $this->heading($inner, (int)$tag[1], $c);
                    }
                    break;
                case 'ul': case 'ol':
                    $out[] = $this->list_block($node, $c);
                    break;
                case 'blockquote':
                    $cite = '';
                    foreach ($node->getElementsByTagName('cite') as $ci) {
                        $cite = $this->inner_html($ci);
                        $ci->parentNode->removeChild($ci);
                        break;
                    }
                    $inner = $this->dom_blocks($node, []);
                    $attrs = $cite !== '' ? [] : [];
                    $out[] = $this->block('core/quote', $attrs, '<blockquote class="wp-block-quote">', $inner ?: [$this->paragraph('', [])], ($cite !== '' ? '<cite>' . $cite . '</cite>' : '') . '</blockquote>');
                    break;
                case 'hr':
                    $out[] = $this->block('core/separator', [], '<hr class="wp-block-separator has-alpha-channel-opacity"/>');
                    break;
                case 'img':
                    $id = preg_match('/wp-image-(\d+)/', (string)$node->getAttribute('class'), $mm) ? (int)$mm[1] : 0;
                    $out[] = $this->image($id, (string)$node->getAttribute('src'), ['alt' => (string)$node->getAttribute('alt')]);
                    break;
                case 'div': case 'section': case 'article': case 'header': case 'footer': case 'main': case 'aside': case 'center':
                    foreach ($this->dom_blocks($node, $tag === 'center' ? array_merge($c, ['align' => 'center']) : $c) as $b) {
                        $out[] = $b;
                    }
                    break;
                case 'script': case 'style':
                    $out[] = $this->block('core/html', [], $node->ownerDocument->saveHTML($node));
                    break;
                default:
                    // Tables, iframes, forms, figures and anything else: kept exactly as they were.
                    $out[] = $this->block('core/html', [], $node->ownerDocument->saveHTML($node));
            }
        }
        $flush();
        return $out;
    }

    private function is_last_meaningful(DOMNode $node): bool
    {
        for ($n = $node->nextSibling; $n; $n = $n->nextSibling) {
            if ($n instanceof DOMElement || ($n instanceof DOMText && trim($n->nodeValue) !== '')) {
                return false;
            }
        }
        return true;
    }

    private function inner_html(DOMNode $node): string
    {
        $h = '';
        foreach ($node->childNodes as $child) {
            $h .= $node->ownerDocument->saveHTML($child);
        }
        return $h;
    }

    private function list_block(DOMElement $list, array $ctx): string
    {
        $ordered = strtolower($list->nodeName) === 'ol';
        $items = [];
        foreach ($list->childNodes as $li) {
            if (!$li instanceof DOMElement || strtolower($li->nodeName) !== 'li') {
                continue;
            }
            $nested = [];
            $content = '';
            foreach ($li->childNodes as $child) {
                if ($child instanceof DOMElement && in_array(strtolower($child->nodeName), ['ul', 'ol'], true)) {
                    $nested[] = $this->list_block($child, []);
                } else {
                    $content .= $li->ownerDocument->saveHTML($child);
                }
            }
            $content = trim($content);
            $items[] = $this->block('core/list-item', [], '<li>' . $content, $nested, '</li>');
        }
        $attrs = $ordered ? ['ordered' => true] : [];
        $classes = ['wp-block-list'];
        $styles = [];
        if (!empty($ctx['color'])) {
            $this->color($attrs, $classes, $styles, 'text', $ctx['color']);
        }
        $tag = $ordered ? 'ol' : 'ul';
        return $this->block('core/list', $attrs, '<' . $tag . ' class="' . esc_attr(implode(' ', $classes)) . '"' . ($styles ? ' style="' . esc_attr(implode(';', $styles)) . '"' : '') . '>', $items, '</' . $tag . '>');
    }

    // ================================================================================================ block builders

    /** Serializes a block exactly as the editor does. */
    private function block(string $name, array $attrs, string $open, array $inner = [], string $close = '', bool $void = false): string
    {
        $n = strpos($name, 'core/') === 0 ? substr($name, 5) : $name;
        $a = $attrs ? ' ' . serialize_block_attributes($attrs) : '';
        if ($void) {
            return "<!-- wp:$n$a /-->";
        }
        return "<!-- wp:$n$a -->\n" . $open . implode("\n\n", $inner) . $close . "\n<!-- /wp:$n -->";
    }

    private function paragraph(string $html, array $ctx): string
    {
        $attrs = [];
        $classes = [];
        $styles = [];
        $align = $ctx['align'] ?? '';
        if ($align && $align !== 'left') {
            $attrs['style']['typography']['textAlign'] = $align;
            $classes[] = 'has-text-align-' . $align;
        }
        if (!empty($ctx['color'])) {
            $this->color($attrs, $classes, $styles, 'text', $ctx['color']);
        }
        if (!empty($ctx['className'])) {
            $attrs['className'] = $ctx['className'];
            $classes[] = $ctx['className'];
        }
        $open = '<p' . ($classes ? ' class="' . esc_attr(implode(' ', $classes)) . '"' : '') . ($styles ? ' style="' . esc_attr(implode(';', $styles)) . '"' : '') . '>';
        return $this->block('core/paragraph', $attrs, $open . $html . '</p>');
    }

    private function heading(string $html, int $level, array $o): string
    {
        $level = max(1, min(6, $level));
        $attrs = $level !== 2 ? ['level' => $level] : [];
        $classes = ['wp-block-heading'];
        $styles = [];
        $align = (string)($o['align'] ?? '');
        if ($align && !in_array($align, ['left', 'default'], true)) {
            $attrs['style']['typography']['textAlign'] = $align;
            $classes[] = 'has-text-align-' . $align;
        }
        if (!empty($o['fontSize'])) {
            $attrs['style']['typography']['fontSize'] = $o['fontSize'];
            $styles[] = 'font-size:' . $o['fontSize'];
        }
        if (!empty($o['transform'])) {
            $attrs['style']['typography']['textTransform'] = $o['transform'];
            $styles[] = 'text-transform:' . $o['transform'];
        }
        if (!empty($o['color'])) {
            $this->color($attrs, $classes, $styles, 'text', $o['color']);
        }
        $open = '<h' . $level . ' class="' . esc_attr(implode(' ', $classes)) . '"' . ($styles ? ' style="' . esc_attr(implode(';', $styles)) . '"' : '') . '>';
        return $this->block('core/heading', $attrs, $open . $html . '</h' . $level . '>');
    }

    private function image(int $id, string $src, array $o): string
    {
        $attrs = [];
        if (!empty($o['lightbox'])) {
            $attrs['lightbox'] = ['enabled' => true];
        }
        if ($id) {
            $attrs['id'] = $id;
        }
        $classes = ['wp-block-image'];
        $sizeSlug = $o['sizeSlug'] ?? ($id ? $this->size_slug($id, $src) : '');
        if (!empty($o['width'])) {
            $attrs['width'] = (int)$o['width'] . 'px';
        }
        if ($sizeSlug) {
            $attrs['sizeSlug'] = $sizeSlug;
        }
        $href = (string)($o['href'] ?? '');
        if ($href !== '') {
            $attrs['linkDestination'] = 'custom';
            if (!empty($o['target'])) {
                $attrs['linkTarget'] = '_blank';
            }
        } elseif (isset($o['linkDestination'])) {
            $attrs['linkDestination'] = $o['linkDestination'];
        }
        if (($o['align'] ?? '') === 'center') {
            $attrs['align'] = 'center';
            $classes[] = 'aligncenter';
        }
        if ($sizeSlug) {
            $classes[] = 'size-' . $sizeSlug;
        }
        if (!empty($o['width'])) {
            $classes[] = 'is-resized';
        }
        $alt = (string)($o['alt'] ?? ($id ? get_post_meta($id, '_wp_attachment_image_alt', true) : ''));
        $img = '<img src="' . esc_url($src) . '" alt="' . esc_attr($alt) . '"' . ($id ? ' class="wp-image-' . $id . '"' : '') . (!empty($o['width']) ? ' style="width:' . (int)$o['width'] . 'px;height:auto"' : '') . '/>';
        if ($href !== '') {
            $img = '<a href="' . esc_url($href) . '"' . (!empty($o['target']) ? ' target="_blank" rel="noreferrer noopener"' : '') . '>' . $img . '</a>';
        }
        $caption = !empty($o['caption']) ? '<figcaption class="wp-element-caption">' . wp_kses_post($o['caption']) . '</figcaption>' : '';
        return $this->block('core/image', $attrs, '<figure class="' . esc_attr(implode(' ', $classes)) . '">' . $img . $caption . '</figure>');
    }

    private function button(string $text, string $url, bool $newTab, string $bg, string $fg): string
    {
        $attrs = [];
        $classes = ['wp-block-button__link'];
        $styles = [];
        if ($fg !== '') {
            $this->color($attrs, $classes, $styles, 'text', $fg);
        }
        if ($bg !== '') {
            $this->color($attrs, $classes, $styles, 'background', $bg);
        }
        $classes[] = 'wp-element-button';
        if ($newTab) {
            $attrs['linkTarget'] = '_blank';
            $attrs['rel'] = 'noreferrer noopener';
        }
        $a = '<a class="' . esc_attr(implode(' ', $classes)) . '"' . ($url !== '' ? ' href="' . esc_url($url) . '"' : '')
            . ($newTab ? ' target="_blank" rel="noreferrer noopener"' : '') . ($styles ? ' style="' . esc_attr(implode(';', $styles)) . '"' : '') . '>' . $text . '</a>';
        return $this->block('core/button', $attrs, '<div class="wp-block-button">' . $a . '</div>');
    }

    private function group(array $attrs, array $classes, array $styles, array $spacing, array $inner): string
    {
        if (!$inner) {
            return '';
        }
        $classes = array_values(array_diff($classes, ['wp-block-group']));
        foreach (['margin', 'padding'] as $kind) {
            if (!empty($spacing[$kind])) {
                $attrs['style']['spacing'][$kind] = $spacing[$kind];
                foreach (['top', 'right', 'bottom', 'left'] as $side) {
                    if (isset($spacing[$kind][$side])) {
                        $styles[] = "$kind-$side:" . $spacing[$kind][$side];
                    }
                }
            }
        }
        if (!empty($attrs['align'])) {
            array_unshift($classes, 'align' . $attrs['align']);
        }
        $open = '<div class="' . esc_attr(implode(' ', array_unique(array_merge(['wp-block-group'], $classes)))) . '"' . $this->anchor_attr($attrs)
            . ($styles ? ' style="' . esc_attr(implode(';', $styles)) . '"' : '') . '>';
        return $this->block('core/group', $this->order_group_attrs($attrs), $open, $inner, '</div>');
    }

    private function order_group_attrs(array $attrs): array
    {
        // Same key order the editor uses (cosmetic; validation does not depend on it).
        $order = ['anchor', 'className', 'align', 'style', 'backgroundColor', 'textColor', 'layout'];
        $out = [];
        foreach ($order as $k) {
            if (array_key_exists($k, $attrs)) {
                $out[$k] = $attrs[$k];
            }
        }
        return $out + $attrs;
    }

    private function cover(int $id, string $url, array $s, array $attrs, array $classes, array $spacing, string $minHeight, array $inner): string
    {
        if ($url === '' && $id) {
            $url = (string)wp_get_attachment_url($id);
        }
        $attrs = ['url' => $url] + ($id ? ['id' => $id] : []) + $attrs;
        $dim = 0;
        $overlayHex = '';
        $type = $s['bg_overlay_type'] ?? 'color';
        if ($type === 'color' && !empty($s['bg_overlay_color'])) {
            [$overlayHex, $alpha] = $this->rgba($s['bg_overlay_color']);
            $dim = (int)(round($alpha * 10) * 10);
        } elseif ($type === 'gradient') {
            $overlayHex = '#000000';
            $dim = 30;
            $this->report['notes'][] = 'A gradient background overlay became a 30% dark overlay.';
        }
        $attrs['dimRatio'] = $dim;
        $spanClasses = ['wp-block-cover__background'];
        $spanStyle = '';
        if ($overlayHex !== '') {
            if (isset($this->palette[$overlayHex])) {
                $attrs['overlayColor'] = $this->palette[$overlayHex];
                $spanClasses[] = 'has-' . $this->palette[$overlayHex] . '-background-color';
            } else {
                $attrs['customOverlayColor'] = $overlayHex;
                $spanStyle = ' style="background-color:' . esc_attr($overlayHex) . '"';
            }
        }
        if ($dim !== 50) {
            $spanClasses[] = 'has-background-dim-' . $dim;
        }
        $spanClasses[] = 'has-background-dim';
        $styles = [];
        $wrapClasses = ['wp-block-cover'];
        if ($minHeight !== '') {
            if (preg_match('/^([\d.]+)(px|vh|%|em|rem|vw)$/', $minHeight, $m)) {
                $attrs['minHeight'] = (float)$m[1] == (int)$m[1] ? (int)$m[1] : (float)$m[1];
                $attrs['minHeightUnit'] = $m[2];
                $styles[] = 'min-height:' . $minHeight;
            }
        }
        if ($dim < 50 && $overlayHex === '') {
            $attrs['isDark'] = false;
            $wrapClasses[] = 'is-light';
        }
        foreach (['margin', 'padding'] as $kind) {
            if (!empty($spacing[$kind])) {
                $attrs['style']['spacing'][$kind] = $spacing[$kind];
                foreach (['top', 'right', 'bottom', 'left'] as $side) {
                    if (isset($spacing[$kind][$side])) {
                        $styles[] = "$kind-$side:" . $spacing[$kind][$side];
                    }
                }
            }
        }
        if (!empty($attrs['align'])) {
            $wrapClasses[] = 'align' . $attrs['align'];
        }
        if (!empty($attrs['className'])) {
            foreach (explode(' ', $attrs['className']) as $cn) {
                $wrapClasses[] = $cn;
            }
        }
        foreach ($classes as $cn) {
            if (!in_array($cn, $wrapClasses, true)) {
                $wrapClasses[] = $cn;
                $attrs['className'] = trim(($attrs['className'] ?? '') . ' ' . $cn);
            }
        }
        if (!empty($s['text_color'])) {
            $this->report['notes'][] = 'A photo-background row had a custom text color; check its text contrast.';
        }
        $img = $url !== '' ? '<img class="wp-block-cover__image-background' . ($id ? ' wp-image-' . $id : '') . '" alt="" src="' . esc_url($url) . '" data-object-fit="cover"/>' : '';
        $open = '<div class="' . esc_attr(implode(' ', $wrapClasses)) . '"' . $this->anchor_attr($attrs) . ($styles ? ' style="' . esc_attr(implode(';', $styles)) . '"' : '') . '>'
            . $img . '<span aria-hidden="true" class="' . esc_attr(implode(' ', $spanClasses)) . '"' . $spanStyle . '></span><div class="wp-block-cover__inner-container">';
        return $this->block('core/cover', $attrs, $open, $inner, '</div></div>');
    }

    private function details(string $summary, array $inner, bool $open): string
    {
        $attrs = $open ? ['showContent' => true] : [];
        return $this->block('core/details', $attrs, '<details class="wp-block-details"' . ($open ? ' open' : '') . '><summary>' . wp_kses_post($summary) . '</summary>', $inner ?: [$this->paragraph('', [])], '</details>');
    }

    private function icon_block(string $faClass, array $o): string
    {
        $svg = $this->svg_from_folders($faClass);
        if ($svg === '') {
            $faClass = $this->icon_class($faClass);
            $svg = $this->fa_svg($faClass);
        }
        if ($svg === '') {
            $this->report['unconverted'][] = 'icon ' . $faClass;
            return '';
        }
        $attrs = ['svg' => $svg, 'iconName' => $faClass, 'size' => max(8, (int)($o['size'] ?? 32))];
        if (!empty($o['color'])) {
            $attrs['color'] = $this->hex((string)$o['color']);
        }
        if (!empty($o['background'])) {
            $attrs['background'] = $this->hex((string)$o['background']);
            $attrs['shape'] = 'circle';
        }
        $j = (string)($o['justify'] ?? 'left');
        if (in_array($j, ['center', 'right'], true)) {
            $attrs['justify'] = $j;
        }
        if (trim((string)($o['label'] ?? '')) !== '') {
            $attrs['label'] = trim(wp_strip_all_tags((string)$o['label']));
        }
        $url = trim((string)($o['url'] ?? ''));
        if ($url !== '' && $url !== '#') {
            $attrs['url'] = $url;
            if (!empty($o['newTab'])) {
                $attrs['newTab'] = true;
            }
        }
        return $this->block('starterwp/icon', $attrs, '', [], '', true);
    }

    private function wrap_visibility(string $block, string $display): string
    {
        $show = array_map('trim', explode(',', $display));
        $classes = [];
        if (!in_array('mobile', $show, true)) {
            $classes[] = 'swp-hide-mobile';
        }
        if (!in_array('medium', $show, true)) {
            $classes[] = 'swp-hide-tablet';
        }
        if (!in_array('desktop', $show, true) && !in_array('large', $show, true)) {
            $classes[] = 'swp-hide-desktop';
        }
        if (!$classes) {
            return $block;
        }
        return $this->group(['className' => implode(' ', $classes), 'layout' => ['type' => 'default']], $classes, [], [], [$block]);
    }

    // ================================================================================================ helpers

    private function extra_classes(array $s, array &$attrs, array &$classes): void
    {
        $cls = trim((string)($s['class'] ?? ''));
        $display = (string)($s['responsive_display'] ?? '');
        if ($display !== '') {
            $show = array_map('trim', explode(',', $display));
            if (!in_array('mobile', $show, true)) {
                $cls .= ' swp-hide-mobile';
            }
            if (!in_array('medium', $show, true)) {
                $cls .= ' swp-hide-tablet';
            }
            if (!in_array('desktop', $show, true) && !in_array('large', $show, true)) {
                $cls .= ' swp-hide-desktop';
            }
        }
        $cls = trim(preg_replace('/\s+/', ' ', $cls));
        if ($cls !== '') {
            $attrs['className'] = trim(($attrs['className'] ?? '') . ' ' . $cls);
            foreach (explode(' ', $cls) as $c) {
                $classes[] = $c;
            }
        }
        if (!empty($s['id']) && preg_match('/^[A-Za-z][\w-]*$/', (string)$s['id'])) {
            $attrs['anchor'] = (string)$s['id'];
        }
    }

    private function anchor_attr(array $attrs): string
    {
        return !empty($attrs['anchor']) ? ' id="' . esc_attr($attrs['anchor']) . '"' : '';
    }

    /** Beaver Builder spacing → ['top' => '20px', ...]; falls back to the global defaults for rows. */
    private function spacing(array $s, string $kind, string $nodeType): array
    {
        $out = [];
        $unit = (string)($s[$kind . '_unit'] ?? 'px') ?: 'px';
        foreach (['top', 'right', 'bottom', 'left'] as $side) {
            $v = $s["{$kind}_{$side}"] ?? '';
            if ($v === '' || $v === null) {
                $g = $this->globals["{$nodeType}_{$kind}_{$side}"] ?? '';
                if ($g === '' || $g === null) {
                    continue;
                }
                $v = $g;
                $unit = (string)($this->globals["{$nodeType}_{$kind}_unit"] ?? 'px') ?: 'px';
            }
            $out[$side] = ((float)$v == 0 ? '0' : rtrim(rtrim(number_format((float)$v, 2, '.', ''), '0'), '.') . $unit);
        }
        return $out;
    }

    private function min_height(array $s): string
    {
        if (($s['full_height'] ?? '') === 'full') {
            return '100vh';
        }
        if (($s['full_height'] ?? '') === 'custom' && !empty($s['min_height'])) {
            return (int)$s['min_height'] . ($s['min_height_unit'] ?? 'px');
        }
        return '';
    }

    private function typography($t): array
    {
        $t = is_array($t) ? $t : [];
        $size = '';
        if (!empty($t['font_size']['length'])) {
            $size = $t['font_size']['length'] . ($t['font_size']['unit'] ?? 'px');
        }
        return ['size' => $size, 'align' => (string)($t['text_align'] ?? ''), 'transform' => (string)($t['text_transform'] ?? '')];
    }

    private function list_setting($v): array
    {
        if (is_string($v)) {
            $d = json_decode($v, true);
            $v = is_array($d) ? $d : [];
        }
        $out = [];
        foreach ((array)$v as $item) {
            $item = json_decode(wp_json_encode($item), true);
            if (is_array($item)) {
                $out[] = $item;
            }
        }
        return $out;
    }

    /** Adds a text/background color as a palette preset when it matches one, else as a custom color. */
    private function color(array &$attrs, array &$classes, array &$styles, string $type, $value): void
    {
        $hex = $this->hex((string)$value);
        if ($hex === '') {
            return;
        }
        $slug = $this->palette[$hex] ?? '';
        if ($slug !== '') {
            $attrs[$type === 'text' ? 'textColor' : 'backgroundColor'] = $slug;
            $classes[] = 'has-' . $slug . '-' . ($type === 'text' ? 'color' : 'background-color');
        } else {
            $attrs['style']['color'][$type] = $hex;
            $styles[] = ($type === 'text' ? 'color:' : 'background-color:') . $hex;
        }
        $classes[] = $type === 'text' ? 'has-text-color' : 'has-background';
    }

    /** Normalises '214364', '#214364', 'rgba(…)' → '#214364' / 'rgba(…)' ('' when empty). */
    private function hex(string $v): string
    {
        $v = strtolower(trim($v));
        if ($v === '') {
            return '';
        }
        if (strpos($v, 'rgb') === 0) {
            [$hex, $a] = $this->rgba($v);
            return $a >= 1 ? $hex : str_replace(' ', '', $v);
        }
        $v = ltrim($v, '#');
        if (preg_match('/^[0-9a-f]{3}$/', $v)) {
            $v = $v[0] . $v[0] . $v[1] . $v[1] . $v[2] . $v[2];
        }
        return preg_match('/^[0-9a-f]{6}([0-9a-f]{2})?$/', $v) ? '#' . $v : '';
    }

    /** @return array{0:string,1:float} hex and alpha */
    private function rgba(string $v): array
    {
        $v = strtolower(trim($v));
        if (preg_match('/rgba?\(\s*(\d+)\s*,\s*(\d+)\s*,\s*(\d+)\s*(?:,\s*([\d.]+))?\s*\)/', $v, $m)) {
            return [sprintf('#%02x%02x%02x', $m[1], $m[2], $m[3]), isset($m[4]) && $m[4] !== '' ? (float)$m[4] : 1.0];
        }
        return [$this->hex($v), 1.0];
    }

    private function size_slug(int $id, string $src): string
    {
        $file = basename(wp_parse_url($src, PHP_URL_PATH) ?: $src);
        $full = wp_get_attachment_url($id);
        if ($full && basename((string)wp_parse_url($full, PHP_URL_PATH)) === $file) {
            return 'full';
        }
        foreach (get_intermediate_image_sizes() as $size) {
            $img = wp_get_attachment_image_src($id, $size);
            if ($img && basename((string)wp_parse_url($img[0], PHP_URL_PATH)) === $file) {
                return $size;
            }
        }
        return 'full';
    }

    private function theme_has_template(string $slug): bool
    {
        if (!function_exists('get_block_template')) {
            return false;
        }
        return (bool)get_block_template(get_stylesheet() . '//' . $slug);
    }

    /** @return array{0:string,1:string} [style (solid|regular|brands), icon name] */
    private function fa_name(string $class): array
    {
        $style = 'solid';
        if (preg_match('/\b(fab|fa-brands)\b/', $class)) {
            $style = 'brands';
        } elseif (preg_match('/\b(far|fa-regular)\b/', $class)) {
            $style = 'regular';
        }
        $name = '';
        foreach (preg_split('/\s+/', trim($class)) as $part) {
            if (strpos($part, 'fa-') === 0 && !in_array($part, ['fa-brands', 'fa-solid', 'fa-regular', 'fa-light', 'fa-fw', 'fa-lg', 'fa-2x', 'fa-3x'], true)) {
                $name = substr($part, 3);
            }
        }
        return [$style, $name];
    }

    /** One named glyph of an SVG font file as a standalone SVG ('' when the file or glyph is missing). */
    private function font_glyph_svg(string $file, string $glyph): string
    {
        static $fonts = [];
        if (!isset($fonts[$file])) {
            $fonts[$file] = is_readable($file) ? (string)file_get_contents($file) : '';
        }
        $xml = $fonts[$file];
        if ($xml === '' || !preg_match('/<glyph\b[^>]*glyph-name="' . preg_quote($glyph, '/') . '"[^>]*>/', $xml, $g) || !preg_match('/\bd="([^"]+)"/', $g[0], $d)) {
            return '';
        }
        $units = preg_match('/units-per-em="(\d+)"/', $xml, $u) ? (int)$u[1] : 1024;
        $ascent = preg_match('/\bascent="(-?\d+)"/', $xml, $a) ? (int)$a[1] : $units;
        $width = preg_match('/horiz-adv-x="(\d+)"/', $g[0], $w) ? (int)$w[1] : (preg_match('/<font\b[^>]*horiz-adv-x="(\d+)"/', $xml, $fw) ? (int)$fw[1] : $units);
        return sprintf('<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 %d %d"><path transform="translate(0 %d) scale(1 -1)" d="%s"/></svg>', $width, $units, $ascent, esc_attr($d[1]));
    }

    /** Font Awesome icon → standalone SVG, from the copies of Font Awesome shipped with UABB or Beaver Builder. */
    /**
     * An icon from a folder of SVG files laid out like a Font Awesome download: <folder>/<style>/<name>.svg, for
     * example svgs/solid/server.svg or svgs/sharp-regular/gear-code.svg. This is how icons that exist only in a
     * newer or paid icon set (which this plugin cannot ship) are converted: put the set's "svgs" folder in
     * wp-content/uploads/fontawesome/, or name the folder with the swp_bb_icon_svg_folders filter.
     */
    private function svg_from_folders(string $class): string
    {
        static $folders = null;
        if ($folders === null) {
            $uploads = wp_get_upload_dir()['basedir'] ?? '';
            $folders = array_values(array_filter((array)apply_filters('swp_bb_icon_svg_folders', [$uploads . '/fontawesome/svgs', $uploads . '/fontawesome']), 'is_dir'));
        }
        if (!$folders || !preg_match_all('/\bfa-([a-z0-9-]+)/', $class, $m)) {
            return '';
        }
        $families = ['sharp-duotone', 'sharp', 'duotone'];
        $weights = ['solid', 'regular', 'light', 'thin', 'brands'];
        $words = array_merge($families, $weights, ['classic']);
        $names = array_values(array_diff($m[1], $words, ['fw', 'lg', 'xl', '2x', '3x', 'spin', 'pulse']));
        if (!$names) {
            return '';
        }
        $family = in_array('sharp', $m[1], true) && in_array('duotone', $m[1], true) ? 'sharp-duotone' : (current(array_intersect($families, $m[1])) ?: '');
        $weight = current(array_intersect($weights, $m[1])) ?: (preg_match('/\bfar\b/', $class) ? 'regular' : (preg_match('/\bfab\b/', $class) ? 'brands' : (preg_match('/\bfal\b/', $class) ? 'light' : 'solid')));
        $styles = array_unique(array_filter([$family !== '' ? $family . '-' . $weight : $weight, $family === 'duotone' ? 'duotone' : '', $family !== '' ? $family : '']));
        foreach ($folders as $folder) {
            foreach ($styles as $style) {
                $file = $folder . '/' . $style . '/' . $names[0] . '.svg';
                if (!is_readable($file)) {
                    continue;
                }
                $svg = (string)file_get_contents($file);
                if (!preg_match('/viewBox="([\d.\s-]+)"/i', $svg, $box) || !preg_match_all('/<path\b[^>]*>/i', $svg, $paths)) {
                    continue;
                }
                $out = '';
                foreach ($paths[0] as $path) {
                    if (preg_match('/\bd="([^"]+)"/', $path, $d)) {
                        // The lighter layer of a two-tone icon.
                        $out .= '<path' . (preg_match('/class="[^"]*fa-secondary/', $path) || preg_match('/\bopacity="/', $path) ? ' opacity=".4"' : '') . ' d="' . esc_attr($d[1]) . '"/>';
                    }
                }
                if ($out !== '') {
                    return '<svg xmlns="http://www.w3.org/2000/svg" viewBox="' . esc_attr(trim($box[1])) . '">' . $out . '</svg>';
                }
            }
        }
        return '';
    }

    public function fa_svg(string $class): string
    {
        // Ultimate Addons' own icon font and WordPress Dashicons ship as SVG fonts with named glyphs.
        if (preg_match('/\b(ua-icon|dashicons)-(?!before\b)([\w-]+)/', $class, $m)) {
            $key = $m[1] . '/' . $m[2];
            if (!isset($this->faCache[$key])) {
                $file = $m[1] === 'ua-icon' ? WP_PLUGIN_DIR . '/bb-ultimate-addon/includes/icons/ultimate-icons/fonts/Ultimate-Icons.svg' : ABSPATH . WPINC . '/fonts/dashicons.svg';
                $this->faCache[$key] = $this->font_glyph_svg($file, $m[2]);
            }
            return $this->faCache[$key];
        }
        [$style, $name] = $this->fa_name($class);
        if ($name === '') {
            return '';
        }
        $key = "$style/$name";
        if (isset($this->faCache[$key])) {
            return $this->faCache[$key];
        }
        $svg = '';
        $json = WP_PLUGIN_DIR . "/bb-ultimate-addon/modules/uabb-svg-animator/assets/lib/svg-icons/$style.json";
        if (is_readable($json)) {
            static $sets = [];
            $sets[$style] = $sets[$style] ?? (json_decode((string)file_get_contents($json), true)['icons'] ?? []);
            $i = $sets[$style][$name] ?? null;
            if (is_array($i) && isset($i[0], $i[1], $i[4])) {
                $path = is_array($i[4]) ? implode(' ', $i[4]) : $i[4];
                $svg = sprintf('<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 %d %d"><path d="%s"/></svg>', $i[0], $i[1], esc_attr($path));
            }
        }
        if ($svg === '') {
            $font = ['solid' => 'fa-solid-900', 'regular' => 'fa-regular-400', 'brands' => 'fa-brands-400'][$style];
            foreach (glob(WP_PLUGIN_DIR . "/bb-plugin/fonts/fontawesome/*/webfonts/$font.svg") ?: [] as $f) {
                $xml = (string)file_get_contents($f);
                if (preg_match('/<glyph[^>]*glyph-name="' . preg_quote($name, '/') . '"[^>]*>/', $xml, $g)
                    && preg_match('/\bd="([^"]+)"/', $g[0], $d) && preg_match('/horiz-adv-x="(\d+)"/', $g[0], $w)) {
                    $svg = sprintf('<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 %d 512"><path transform="translate(0 448) scale(1 -1)" d="%s"/></svg>', $w[1], esc_attr($d[1]));
                    break;
                }
            }
        }
        return $this->faCache[$key] = $svg;
    }
}
