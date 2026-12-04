<?php
/**
 * Menu-plugin shortcodes ([ubermenu], [maxmegamenu]) become this plugin's Menu block, which keeps the menu plugin's
 * design while it is active, backed by a core Navigation menu that takes over when it is not.
 *
 * UberMenu stores its menus as ordinary WordPress menus plus extra items that only it understands: rows, columns
 * and tab containers that lay out a mega menu, custom HTML content, widget areas, lists of posts or terms built on
 * the fly, and "segments" that pull in another menu. The links are kept; layout items are flattened; what a
 * Navigation block cannot hold is reported.
 */

defined('ABSPATH') || exit;

trait SWP_BB_Menus
{
    /** A module that is only a menu shortcode, or null when it is some other shortcode. */
    private function menu_shortcode(string $shortcode): ?string
    {
        if (!preg_match('/^\[(ubermenu|maxmegamenu)\b([^\]]*)\]$/i', trim($shortcode), $m)) {
            return null;
        }
        $atts = shortcode_parse_atts($m[2]);
        $atts = is_array($atts) ? $atts : [];
        $menu = false;
        if (!empty($atts['menu'])) {
            $menu = wp_get_nav_menu_object($atts['menu']);
        }
        $location = (string)($atts['theme_location'] ?? $atts['location'] ?? '');
        if (!$menu && $location !== '') {
            $locations = get_nav_menu_locations();
            $menu = !empty($locations[$location]) ? wp_get_nav_menu_object($locations[$location]) : false;
        }
        if (!$menu) {
            $this->report['unconverted'][] = strtolower($m[1]) . ' (menu "' . (string)($atts['menu'] ?? $location) . '" not found)';
            return $this->block('core/shortcode', [], trim($shortcode));
        }
        $ref = $this->navigation_from_menu_items($menu);
        if (!$ref) {
            $this->report['unconverted'][] = strtolower($m[1]) . ' (menu "' . $menu->name . '" has no links)';
            return $this->block('core/shortcode', [], trim($shortcode));
        }
        /**
         * What a menu-plugin shortcode becomes: "keep-look" (default) is this plugin's Menu block, which lets the
         * menu plugin keep drawing the menu while it is active and falls back to core Navigation; "navigation" is a
         * plain core Navigation block straight away.
         */
        if (apply_filters('swp_bb_menu_conversion', 'keep-look') === 'navigation') {
            return $this->block('core/navigation', ['ref' => $ref, 'overlayMenu' => 'mobile'], '', [], '', true);
        }
        $this->report['notes'][] = 'The menu keeps its ' . ($m[1] === 'ubermenu' || strtolower($m[1]) === 'ubermenu' ? 'UberMenu' : 'Max Mega Menu') . ' design while that plugin is active, and has a standard Navigation menu ready for when it is not.';
        return $this->block('starterwp/menu', array_filter([
            'provider' => strtolower($m[1]),
            'menu' => (int)$menu->term_id,
            'config' => sanitize_key((string)($atts['config_id'] ?? 'main')) ?: 'main',
            'location' => sanitize_key($location),
            'navigationRef' => $ref,
        ], static fn($v) => $v !== '' && $v !== 0), '', [], '', true);
    }

    /** Builds (once per menu) a Navigation menu from a classic menu, understanding UberMenu's special items. */
    private function navigation_from_menu_items(\WP_Term $menu): int
    {
        $existing = (int)get_term_meta($menu->term_id, '_swp_mega_navigation_id', true);
        if ($existing && get_post_status($existing) === 'publish') {
            return $existing;
        }
        $content = $this->menu_items_markup($menu, []);
        if (trim($content) === '') {
            return 0;
        }
        $id = wp_insert_post(wp_slash(['post_type' => 'wp_navigation', 'post_status' => 'publish', 'post_title' => $menu->name, 'post_content' => $content]), true);
        if (is_wp_error($id)) {
            return 0;
        }
        update_term_meta($menu->term_id, '_swp_mega_navigation_id', $id);
        return (int)$id;
    }

    /** @param int[] $seen menus already being expanded, to stop a segment from including itself */
    private function menu_items_markup(\WP_Term $menu, array $seen): string
    {
        if (in_array($menu->term_id, $seen, true)) {
            return '';
        }
        $seen[] = $menu->term_id;
        $byParent = [];
        foreach (wp_get_nav_menu_items($menu->term_id) ?: [] as $item) {
            $byParent[(int)$item->menu_item_parent][] = $item;
        }
        $lost = [];
        $icons = false;
        $render = function (int $parent, int $depth) use (&$render, $byParent, $seen, &$lost, &$icons): string {
            $out = [];
            foreach ($byParent[$parent] ?? [] as $item) {
                $settings = get_post_meta($item->ID, '_ubermenu_settings', true);
                $settings = is_array($settings) ? $settings : [];
                $kind = $item->object === 'ubermenu-custom' ? (string)get_post_meta($item->ID, '_ubermenu_custom_item_type', true) : '';
                if (in_array($kind, ['row', 'column', 'tabs', 'divider'], true)) {
                    // Layout only: keep what is inside, at this level.
                    $out[] = $render((int)$item->ID, $depth);
                    continue;
                }
                if ($kind === 'menu_segment') {
                    $segment = !empty($settings['menu_segment']) ? wp_get_nav_menu_object($settings['menu_segment']) : false;
                    $out[] = $segment ? $this->menu_items_markup($segment, $seen) : '';
                    continue;
                }
                if ($kind !== '') {
                    $lost[] = ['custom_content' => 'custom content', 'widget_area' => 'a widget area', 'dynamic_posts' => 'an automatic list of posts', 'dynamic_terms' => 'an automatic list of categories or tags'][$kind] ?? $kind;
                    $out[] = $render((int)$item->ID, $depth);
                    continue;
                }
                if (!empty($settings['widget_area']) || !empty($settings['auto_widget_area'])) {
                    $lost[] = 'a widget area';
                }
                if (!empty($settings['icon'])) {
                    $icons = true;
                }
                $label = trim(wp_strip_all_tags((string)$item->title)) ?: trim((string)$item->attr_title) ?: trim((string)($settings['icon_title'] ?? ''));
                $children = $render((int)$item->ID, $depth + 1);
                if ($label === '') {
                    $out[] = $children; // an item with no text (icon only, or a spacer): keep its children
                    continue;
                }
                $attrs = ['label' => $label];
                $url = ($settings['disable_link'] ?? '') === 'on' ? '' : (string)$item->url;
                if ($url !== '') {
                    $attrs['url'] = $url;
                }
                if ($item->type === 'post_type') {
                    $attrs += ['type' => (string)$item->object, 'id' => (int)$item->object_id, 'kind' => 'post-type'];
                } elseif ($item->type === 'taxonomy') {
                    $attrs += ['type' => $item->object === 'post_tag' ? 'tag' : (string)$item->object, 'id' => (int)$item->object_id, 'kind' => 'taxonomy'];
                } else {
                    $attrs['kind'] = 'custom';
                }
                if ($item->target === '_blank') {
                    $attrs['opensInNewTab'] = true;
                }
                if ($depth === 0) {
                    $attrs['isTopLevelLink'] = true;
                }
                if (trim($children) !== '') {
                    unset($attrs['isTopLevelLink']);
                    $out[] = '<!-- wp:navigation-submenu ' . serialize_block_attributes($attrs) . " -->\n" . $children . "\n<!-- /wp:navigation-submenu -->";
                } else {
                    $out[] = '<!-- wp:navigation-link ' . serialize_block_attributes($attrs) . ' /-->';
                }
            }
            return implode("\n\n", array_filter($out, static fn($b) => trim($b) !== ''));
        };
        $markup = $render(0, 0);
        foreach (array_count_values($lost) as $what => $count) {
            $this->report['unconverted'][] = sprintf('menu "%s": %s (%d) cannot be part of a Navigation block', $menu->name, $what, $count);
        }
        if ($icons) {
            $this->report['notes'][] = 'Menu item icons were not carried over.';
        }
        if (strpos($markup, 'wp:navigation-submenu') !== false) {
            $this->report['notes'][] = 'Mega menu panels became ordinary drop-down menus; rows, columns and tabs were flattened.';
        }
        return $markup;
    }
}
