<?php
/**
 * Menu-plugin shortcodes ([ubermenu], [maxmegamenu]).
 *
 * An UberMenu menu becomes this plugin's Mega Menu block: a bar of items, each with a panel made of ordinary blocks
 * (a grid of links with icons and descriptions, a Query Loop for a list of posts). Nothing in it needs UberMenu, so
 * the menu keeps its design after UberMenu is removed, and the panels travel as blocks.
 *
 * UberMenu stores its menus as ordinary WordPress menus plus extra items that only it understands: rows, columns
 * and tab containers that lay out a mega menu, custom HTML content, widget areas, lists of posts or terms built on
 * the fly, and "segments" that pull in another menu. Each item's settings are in the `_ubermenu_settings` meta.
 *
 * The look (colours, sizes, the panel's background) is read from the CSS that styled the UberMenu: its skin, the
 * styles it generated from its settings, the theme's stylesheet and the site's Additional CSS.
 *
 * A Max Mega Menu shortcode, whose item settings are not read, becomes a core Navigation block.
 */

defined('ABSPATH') || exit;

trait SWP_BB_Menus
{
    /** @var array<string,int> what a menu held that could not be converted */
    private array $menuLost = [];

    /** A module that is only a menu shortcode, or null when it is some other shortcode. */
    private function menu_shortcode(string $shortcode): ?string
    {
        if (!preg_match('/^\[(ubermenu|maxmegamenu)\b([^\]]*)\]$/i', trim($shortcode), $m)) {
            return null;
        }
        $kind = strtolower($m[1]);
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
            $this->report['unconverted'][] = $kind . ' (menu "' . (string)($atts['menu'] ?? $location) . '" not found)';
            return $this->block('core/shortcode', [], trim($shortcode));
        }
        /**
         * What a menu-plugin shortcode becomes:
         *   "mega"       this plugin's Mega Menu block, with the panels as blocks (default for UberMenu)
         *   "navigation" a core Navigation block; panels become plain drop-down menus (default for Max Mega Menu)
         *   "keep"       the shortcode, untouched, for a site that keeps the menu plugin for now
         */
        $mode = (string)apply_filters('swp_bb_menu_conversion', $kind === 'ubermenu' ? 'mega' : 'navigation', $kind, $menu);
        if ($mode === 'keep') {
            $this->report['notes'][] = 'The ' . $kind . ' shortcode was kept as it is; the menu still needs that plugin.';
            return $this->block('core/shortcode', [], trim($shortcode));
        }
        if ($mode === 'mega') {
            $markup = $this->mega_menu($menu, sanitize_key((string)($atts['config_id'] ?? 'main')) ?: 'main');
            if ($markup !== '') {
                return $markup;
            }
        }
        $ref = $this->navigation_from_menu_items($menu);
        if (!$ref) {
            $this->report['unconverted'][] = $kind . ' (menu "' . $menu->name . '" has no links)';
            return $this->block('core/shortcode', [], trim($shortcode));
        }
        return $this->block('core/navigation', ['ref' => $ref, 'overlayMenu' => 'mobile'], '', [], '', true);
    }

    // ---------------------------------------------------------------- mega menu

    /**
     * The menu as a tree. Each node: the menu item, its UberMenu settings, the kind of UberMenu item ('' for an
     * ordinary link) and its children. A "menu segment" is replaced by the items of the menu it points to.
     *
     * @param int[] $seen menus already being expanded, to stop a segment from including itself
     * @return array<int,array{item:object,settings:array,kind:string,children:array}>
     */
    private function menu_tree(\WP_Term $menu, array $seen = []): array
    {
        if (in_array($menu->term_id, $seen, true)) {
            return [];
        }
        $seen[] = $menu->term_id;
        $byParent = [];
        foreach (wp_get_nav_menu_items($menu->term_id) ?: [] as $item) {
            $byParent[(int)$item->menu_item_parent][] = $item;
        }
        $build = function (int $parent) use (&$build, $byParent, $seen): array {
            $out = [];
            foreach ($byParent[$parent] ?? [] as $item) {
                $settings = get_post_meta($item->ID, '_ubermenu_settings', true);
                $settings = is_array($settings) ? $settings : [];
                $kind = $item->object === 'ubermenu-custom' ? (string)get_post_meta($item->ID, '_ubermenu_custom_item_type', true) : '';
                if ($kind === 'menu_segment') {
                    $segment = !empty($settings['menu_segment']) ? wp_get_nav_menu_object($settings['menu_segment']) : false;
                    foreach ($segment ? $this->menu_tree($segment, $seen) : [] as $node) {
                        $out[] = $node;
                    }
                    continue;
                }
                $out[] = ['item' => $item, 'settings' => $settings, 'kind' => $kind, 'children' => $build((int)$item->ID)];
            }
            return $out;
        };
        return $build(0);
    }

    private function mega_menu(\WP_Term $menu, string $config): string
    {
        $look = $this->menu_look($config);
        $this->menuLost = [];
        // At the top level, rows, columns and tab groups only arrange items: use what is inside them.
        $top = [];
        $collect = function (array $nodes) use (&$collect, &$top): void {
            foreach ($nodes as $node) {
                if (in_array($node['kind'], ['row', 'column', 'tabs'], true)) {
                    $collect($node['children']);
                } elseif ($node['kind'] === '') {
                    $top[] = $node;
                } else {
                    $this->menu_lost($node['kind']);
                }
            }
        };
        $collect($this->menu_tree($menu));
        $items = [];
        foreach ($top as $node) {
            $label = $this->menu_label($node);
            if ($label === '') {
                $this->menu_lost('an item with no text');
                continue;
            }
            $attrs = ['label' => $label];
            $url = $this->menu_url($node);
            if ($url !== '') {
                $attrs['url'] = $url;
            }
            if ($node['item']->target === '_blank') {
                $attrs['newTab'] = true;
            }
            $panel = $node['children'] ? $this->menu_panel($node, $look) : [];
            $items[] = $panel ? $this->block('starterwp/menu-item', $attrs, '', $panel, '') : $this->block('starterwp/menu-item', $attrs, '', [], '', true);
        }
        if (!$items) {
            return '';
        }
        foreach ($this->menuLost as $what => $count) {
            $this->report['unconverted'][] = sprintf('menu "%s": %s (%d)', $menu->name, $what, $count);
        }
        $this->report['notes'][] = 'The menu became a Mega Menu block that no longer needs the menu plugin. Its look was read from '
            . ($look['sources'] ? implode(', ', $look['sources']) : 'no stylesheet, so it has the default look') . '; compare it with the old menu.';
        return $this->block('starterwp/menu', ['label' => $menu->name] + $look['menu'], '', $items, '');
    }

    private function menu_lost(string $kind): void
    {
        $what = ['widget_area' => 'a widget area', 'dynamic_terms' => 'an automatic list of categories or tags', 'tabs' => 'a tab group (its items were laid out side by side)'][$kind] ?? $kind;
        $this->menuLost[$what] = ($this->menuLost[$what] ?? 0) + 1;
    }

    private function menu_label(array $node): string
    {
        $item = $node['item'];
        $label = trim(html_entity_decode(wp_strip_all_tags((string)$item->title), ENT_QUOTES, 'UTF-8'));
        if ($label !== '') {
            return $label;
        }
        return trim((string)$item->attr_title) ?: trim((string)($node['settings']['icon_title'] ?? ''));
    }

    private function menu_url(array $node): string
    {
        $url = ($node['settings']['disable_link'] ?? '') === 'on' ? '' : trim((string)$node['item']->url);
        return $url === '#' ? '' : $url;
    }

    /** The icon of a menu item: UberMenu's icon setting, or an icon typed into the label as <i class="fa-…">. */
    private function menu_icon(array $node): string
    {
        $icon = trim((string)($node['settings']['icon'] ?? ''));
        if ($icon === '' && preg_match('/<i\b[^>]*\bclass=["\']([^"\']*\bfa[^"\']*)["\']/i', (string)$node['item']->title, $m)) {
            $icon = trim($m[1]);
        }
        return $icon;
    }

    /**
     * The blocks of one panel: what is under a top-level item.
     *
     * @return string[]
     */
    private function menu_panel(array $parent, array $look): array
    {
        $default = (string)($parent['settings']['submenu_column_default'] ?? 'auto');
        $width = static function (array $node) use ($default): string {
            $w = (string)($node['settings']['columns'] ?? 'auto');
            return $w === 'auto' ? $default : $w;
        };
        $out = [];
        $cells = [];
        $flush = function () use (&$out, &$cells): void {
            if ($cells) {
                $out[] = $this->menu_grid($cells);
                $cells = [];
            }
        };
        foreach ($parent['children'] as $node) {
            switch ($node['kind']) {
                case 'row':
                    $flush();
                    foreach ($this->menu_panel(['settings' => $node['settings'] + $parent['settings'], 'children' => $node['children']], $look) as $block) {
                        $out[] = $block;
                    }
                    break;
                case 'tabs':
                    $this->menu_lost('tabs');
                    // no break: a tab group's tabs are laid out like a column's items
                case 'column':
                    $blocks = [];
                    foreach ($node['children'] as $child) {
                        foreach ($child['kind'] === '' ? [$this->menu_card($child, $look)] : $this->menu_panel(['settings' => $node['settings'], 'children' => [$child]], $look) as $block) {
                            $blocks[] = $block;
                        }
                    }
                    if ($blocks) {
                        $cells[] = ['width' => $width($node), 'blocks' => $blocks];
                    }
                    break;
                case 'divider':
                    $flush();
                    $out[] = $this->block('core/separator', [], '<hr class="wp-block-separator has-alpha-channel-opacity"/>');
                    break;
                case 'dynamic_posts':
                    $flush();
                    foreach ($this->menu_posts($node, $look) as $block) {
                        $out[] = $block;
                    }
                    break;
                case 'custom_content':
                    $blocks = $this->html_to_blocks($this->menu_content((string)($node['settings']['custom_content'] ?? '')), []);
                    if ($blocks) {
                        $cells[] = ['width' => $width($node) === 'auto' ? 'full' : $width($node), 'blocks' => [$this->menu_box($blocks)]];
                    }
                    break;
                case '':
                    if (!empty($node['settings']['widget_area']) || !empty($node['settings']['auto_widget_area'])) {
                        $this->menu_lost('widget_area');
                    }
                    $cells[] = ['width' => $width($node), 'blocks' => [$this->menu_card($node, $look)]];
                    break;
                default:
                    $this->menu_lost($node['kind']);
                    if ($node['children']) {
                        foreach ($this->menu_panel(['settings' => $parent['settings'], 'children' => $node['children']], $look) as $block) {
                            $flush();
                            $out[] = $block;
                        }
                    }
            }
        }
        $flush();
        return array_values(array_filter($out, static fn($b) => trim((string)$b) !== ''));
    }

    /**
     * Lays cells out side by side in a core grid. UberMenu widths are fractions ("1-3", "2-3"), "full", or
     * "auto"/"natural" for items that simply share the row.
     *
     * @param array<int,array{width:string,blocks:string[]}> $cells
     */
    private function menu_grid(array $cells): string
    {
        $columns = 1;
        $fractions = [];
        foreach ($cells as $i => $cell) {
            if (preg_match('/^(\d+)-(\d+)$/', $cell['width'], $m) && (int)$m[2] > 0) {
                $fractions[$i] = [(int)$m[1], (int)$m[2]];
                // Lowest common multiple of the denominators, so "1-2" and "1-3" can share a grid.
                $a = $columns;
                $b = (int)$m[2];
                while ($b) {
                    [$a, $b] = [$b, $a % $b];
                }
                $columns = min(12, (int)($columns * (int)$m[2] / $a));
            }
        }
        if (!$fractions) {
            $columns = min(6, count(array_filter($cells, static fn($c) => $c['width'] !== 'full')) ?: 1);
        }
        $inner = [];
        foreach ($cells as $i => $cell) {
            $span = $cell['width'] === 'full' ? $columns : (isset($fractions[$i]) ? max(1, (int)round($columns * $fractions[$i][0] / $fractions[$i][1])) : 1);
            $block = count($cell['blocks']) === 1 ? $cell['blocks'][0] : $this->group([], [], [], [], $cell['blocks']);
            if ($span > 1 && $columns > 1) {
                // A cell wider than one column: wrap it so the width is an attribute of a block of its own.
                $block = $this->group(['style' => ['layout' => ['columnSpan' => min($span, $columns)]]], [], [], [], [$block]);
            }
            $inner[] = $block;
        }
        if ($columns < 2) {
            return implode("\n\n", $inner);
        }
        return $this->group(['style' => ['spacing' => ['blockGap' => '0']], 'layout' => ['type' => 'grid', 'columnCount' => $columns]], [], [], [], $inner);
    }

    /**
     * A box with the spacing UberMenu gives a menu item: 15px above and below its link, 20px at the sides. Custom
     * content under the link brings its own padding, read from the old menu's CSS (UberMenu's default is 20px).
     *
     * @param array{0:string,1:string}|null $content top and bottom padding of the custom content, when the box has some
     */
    private function menu_box(array $blocks, ?array $content = null): string
    {
        $px = static fn(string $v): int => (int)round((float)$v);
        $padding = ['top' => '15px', 'right' => '20px', 'bottom' => ($content ? $px($content[1]) : 15) . 'px', 'left' => '20px'];
        $gap = ($content ? 13 + $px($content[0]) : 6) . 'px';
        return $this->group(['className' => 'swp-menu-card', 'style' => ['spacing' => ['blockGap' => $gap]]], ['swp-menu-card'], [], ['padding' => $padding], $blocks);
    }

    private function menu_paragraph(string $html, string $fontSize = '', string $align = '', bool $bold = false, string $color = '', bool $underline = false): string
    {
        $attrs = [];
        $classes = [];
        $styles = [];
        if ($align === 'center') {
            $attrs['style']['typography']['textAlign'] = 'center';
            $classes[] = 'has-text-align-center';
        }
        if ($color !== '') {
            $this->color($attrs, $classes, $styles, 'text', $color);
        }
        if ($fontSize !== '') {
            $attrs['style']['typography']['fontSize'] = $fontSize;
            $styles[] = 'font-size:' . $fontSize;
        }
        if ($bold) {
            // A set weight, not <strong>: "bolder" than a theme's light body text is only regular.
            $attrs['style']['typography']['fontWeight'] = '700';
            $styles[] = 'font-weight:700';
        }
        if ($underline) {
            $attrs['style']['typography']['textDecoration'] = 'underline';
            $styles[] = 'text-decoration:underline';
        }
        return $this->block('core/paragraph', $attrs, '<p' . ($classes ? ' class="' . implode(' ', $classes) . '"' : '') . ($styles ? ' style="' . esc_attr(implode(';', $styles)) . '"' : '') . '>' . $html . '</p>');
    }

    private function menu_link(array $node): string
    {
        $text = esc_html($this->menu_label($node));
        if ($text === '') {
            return '';
        }
        $url = $this->menu_url($node);
        if ($url === '') {
            return $text;
        }
        return '<a href="' . esc_url($url) . '"' . ($node['item']->target === '_blank' ? ' target="_blank" rel="noreferrer noopener"' : '') . '>' . $text . '</a>';
    }

    /** UberMenu prints custom content as typed: a line break in plain text is only a space. */
    private function menu_content(string $html): string
    {
        return preg_match('/<(p|div|h[1-6]|ul|ol|br|table|blockquote)\b/i', $html) ? $html : trim(preg_replace('/\s*[\r\n]+\s*/', ' ', $html));
    }

    /** One link of a panel: its icon and title, its description or custom content, and the links under it. */
    private function menu_card(array $node, array $look): string
    {
        $blocks = [];
        $title = $this->menu_link($node);
        if ($title !== '') {
            $title = $this->menu_paragraph($title, $look['titleSize'], '', $look['titleBold']);
            $icon = $this->menu_icon($node);
            $svg = $icon !== '' ? $this->icon_block($icon, ['size' => 16, 'color' => $look['accent']]) : '';
            $blocks[] = $svg !== ''
                ? $this->group(['style' => ['spacing' => ['blockGap' => '8px']], 'layout' => ['type' => 'flex', 'flexWrap' => 'nowrap']], [], [], [], [$svg, $title])
                : $title;
        }
        $description = trim((string)$node['item']->description);
        if ($description !== '') {
            $blocks[] = $this->menu_paragraph($this->inline_html($description), '0.8em', '', false, $look['descriptionColor']);
        }
        $custom = $this->html_to_blocks($this->menu_content((string)($node['settings']['custom_content'] ?? '')), []);
        foreach ($custom as $block) {
            $blocks[] = $block;
        }
        foreach ($node['children'] as $child) {
            if ($child['kind'] === '') {
                $link = $this->menu_link($child);
                if ($link !== '') {
                    $blocks[] = $this->menu_paragraph($link);
                }
                foreach ($child['children'] as $grandchild) {
                    $deeper = $grandchild['kind'] === '' ? $this->menu_link($grandchild) : '';
                    if ($deeper !== '') {
                        $blocks[] = $this->menu_paragraph($deeper);
                    }
                }
                continue;
            }
            foreach ($this->menu_panel(['settings' => $node['settings'], 'children' => [$child]], $look) as $block) {
                $blocks[] = $block;
            }
        }
        return $this->menu_box($blocks, $custom ? $look['contentPadding'] : null);
    }

    /**
     * UberMenu's automatic list of posts becomes a Query Loop.
     *
     * @return string[]
     */
    private function menu_posts(array $node, array $look): array
    {
        $s = $node['settings'];
        $query = [
            'perPage' => max(1, (int)($s['dp_posts_per_page'] ?? 5)),
            'pages' => 0,
            'offset' => 0,
            'postType' => sanitize_key((string)($s['dp_post_type'] ?? 'post')) ?: 'post',
            'order' => strtolower((string)($s['dp_order'] ?? 'DESC')) === 'asc' ? 'asc' : 'desc',
            'orderBy' => in_array((string)($s['dp_orderby'] ?? ''), ['date', 'title', 'modified'], true) ? (string)$s['dp_orderby'] : 'date',
            'author' => '',
            'search' => '',
            'exclude' => [],
            'sticky' => '',
            'inherit' => false,
        ];
        foreach (['category' => 'dp_category', 'post_tag' => 'dp_tag'] as $taxonomy => $key) {
            $term = (int)($s[$key] ?? 0);
            if ($term > 0) {
                // WordPress 7.0 changed how a Query Loop stores its term filter; write the form this site's editor saves.
                if (version_compare(get_bloginfo('version'), '7.0', '>=')) {
                    $query['taxQuery']['include'][$taxonomy] = [$term];
                } else {
                    $query['taxQuery'][$taxonomy] = [$term];
                }
            } elseif ($term === -1) {
                $this->report['notes'][] = 'A menu post list took its category from the menu item above it; set the category on the Query Loop.';
            }
        }
        // As UberMenu draws a post: a tight bold title, then smaller, lighter text directly under it.
        $card = [$this->block('core/post-title', ['level' => 3, 'isLink' => true, 'style' => ['typography' => array_filter(['fontSize' => $look['titleSize'], 'fontWeight' => $look['titleBold'] ? '700' : '', 'lineHeight' => '1']), 'spacing' => ['margin' => ['top' => '0', 'bottom' => '0']]]], '', [], '', true)];
        $small = array_filter(['color' => $look['descriptionColor'] !== '' ? ['text' => $this->hex($look['descriptionColor'])] : null, 'typography' => ['fontSize' => '0.8em', 'lineHeight' => '1.625']]); // 80% of the menu's size on the menu's own line spacing
        $sub = (string)($s['dp_subcontent'] ?? 'none');
        if ($sub === 'excerpt') {
            $card[] = $this->block('core/post-excerpt', ['excerptLength' => 100, 'style' => $small], '', [], '', true);
            $this->report['notes'][] = 'The menu showed each post\'s hand-written excerpt; the Query Loop also makes one from the post\'s text when there is none.';
        } elseif ($sub === 'date') {
            $card[] = $this->block('core/post-date', ['style' => $small], '', [], '', true);
        } elseif ($sub === 'author') {
            $card[] = $this->block('core/post-author-name', ['style' => $small], '', [], '', true);
        } elseif ($sub !== 'none' && $sub !== '') {
            $this->report['notes'][] = 'A menu post list showed custom text under each title; it is not part of the Query Loop.';
        }
        $columns = (int)($s['dp_autocolumns'] ?? 0);
        $box = $this->group(['className' => 'swp-menu-card', 'style' => ['spacing' => ['blockGap' => '2px']]], ['swp-menu-card'], [], ['padding' => ['top' => '5px', 'right' => '20px', 'bottom' => '5px', 'left' => '20px']], $card);
        $template = $this->block('core/post-template', $columns > 1 ? ['style' => ['spacing' => ['blockGap' => '0']], 'layout' => ['type' => 'grid', 'columnCount' => min(6, $columns)]] : [], '', [$box], '');
        $this->queryId++;
        $query = $this->block('core/query', ['queryId' => $this->queryId, 'query' => $query], '<div class="wp-block-query">', [$template], '</div>');
        // UberMenu leaves 20px above a list of posts and 10px below it.
        $out = [$this->group([], [], [], ['padding' => ['top' => '20px', 'bottom' => '10px']], [$query])];
        $taxonomy = (string)($s['dp_view_all'] ?? 'none');
        $term = $taxonomy !== '' && $taxonomy !== 'none' ? (int)($s['dp_' . $taxonomy] ?? 0) : 0;
        $link = $term > 0 ? get_term_link($term, $taxonomy) : '';
        if (is_string($link) && $link !== '') {
            $text = trim(wp_strip_all_tags((string)($s['dp_view_all_text'] ?? ''))) ?: __('View all', 'starterwp-blocks');
            $out[] = $this->menu_box([$this->menu_paragraph('<a href="' . esc_url($link) . '">' . esc_html($text) . '</a>', '', $look['viewAll']['align'], $look['viewAll']['bold'], $look['viewAll']['color'], $look['viewAll']['underline'])]);
        }
        return $out;
    }

    // ---------------------------------------------------------------- the menu's look

    /**
     * Reads how the UberMenu was styled, from CSS. Returns the Mega Menu block's attributes plus the sizes and
     * colours used for the blocks inside its panels.
     *
     * @return array{menu:array<string,mixed>,titleSize:string,titleBold:bool,contentPadding:array{0:string,1:string},viewAll:array{align:string,bold:bool,color:string,underline:bool},descriptionColor:string,accent:string,sources:string[]}
     */
    private function menu_look(string $config): array
    {
        $files = [];
        $inline = [];
        $skin = function_exists('ubermenu_op') ? (string)ubermenu_op('skin', $config) : '';
        if ($skin !== '' && function_exists('_UBERMENU')) {
            $skins = (array)_UBERMENU()->get_skins();
            $url = (string)($skins[$skin]['src'] ?? $skins[$skin]['path'] ?? '');
            $path = $url !== '' ? str_replace(content_url(), WP_CONTENT_DIR, (string)strtok($url, '?')) : '';
            if ($path !== '' && is_readable($path)) {
                $files['the UberMenu skin "' . $skin . '"'] = $path;
            }
        }
        $generated = defined('UBERMENU_GENERATED_STYLE_TRANSIENT') ? get_transient(UBERMENU_GENERATED_STYLE_TRANSIENT) : '';
        if (is_string($generated) && trim($generated) !== '') {
            $inline['UberMenu\'s own style settings'] = $generated;
        }
        $themeFiles = array_unique([get_template_directory() . '/style.css', get_stylesheet_directory() . '/style.css']);
        $mentions = static fn(string $file): bool => is_readable($file) && strpos((string)file_get_contents($file), '.ubermenu') !== false;
        $styled = array_filter($themeFiles, $mentions);
        if (!$styled) {
            // The site may already have switched to its new theme: the menu's styles are then in the old one.
            foreach (wp_get_themes(['errors' => null]) as $theme) {
                $file = $theme->get_stylesheet_directory() . '/style.css';
                if ($mentions($file)) {
                    $styled[] = $file;
                }
            }
        }
        foreach ($styled as $file) {
            $files['the "' . basename(dirname($file)) . '" theme\'s stylesheet'] = $file;
        }
        $custom = (string)wp_get_custom_css();
        if (strpos($custom, '.ubermenu') !== false) {
            $inline['Additional CSS'] = $custom;
        }
        /** Stylesheet files to read the menu's look from, keyed by a description used in the conversion notes. */
        $files = (array)apply_filters('swp_bb_menu_css_files', $files, $config);

        $rules = [];
        $sources = [];
        foreach ($files as $what => $file) {
            if (is_string($file) && is_readable($file)) {
                $inline[is_string($what) ? $what : basename($file)] = (string)file_get_contents($file);
            }
        }
        // Skin first, then UberMenu's generated styles, then the theme and Additional CSS: the order they load in.
        uksort($inline, static fn($a, $b) => (strpos($a, 'skin') !== false ? 0 : (strpos($a, 'own style') !== false ? 1 : (strpos($a, 'Additional') !== false ? 3 : 2)))
            <=> (strpos($b, 'skin') !== false ? 0 : (strpos($b, 'own style') !== false ? 1 : (strpos($b, 'Additional') !== false ? 3 : 2))));
        $roles = [];
        foreach ($inline as $what => $css) {
            $before = $roles;
            $this->menu_css_roles($css, $skin, $roles);
            if ($roles !== $before) {
                $sources[] = $what;
            }
        }
        $get = static function (string $role, string ...$properties) use ($roles): string {
            foreach ($properties as $property) {
                $v = $roles[$role][$property][0] ?? '';
                if ($v !== '') {
                    return $v;
                }
            }
            return '';
        };
        $none = static fn(string $v): string => preg_match('/^(none|transparent|0|0 0|initial|inherit|unset)$/i', $v) ? '' : $v;
        $weight = static fn(string $v): string => ['bold' => '700', 'bolder' => '700', 'normal' => '400'][$v] ?? (in_array($v, ['400', '500', '600', '700'], true) ? $v : '');
        $bottom = $get('panel', 'padding-bottom');
        $menu = array_filter([
            'fontSize' => $get('top', 'font-size') ?: $get('bar', 'font-size'),
            'fontWeight' => $weight($get('top', 'font-weight')),
            'uppercase' => $get('top', 'text-transform') === 'uppercase',
            'textColor' => $get('top', 'color'),
            'activeTextColor' => $get('topActive', 'color'),
            'activeBackground' => $none($get('topActive', 'background', 'background-color')),
            'barBackground' => $none($get('bar', 'background', 'background-color')),
            'panelBackground' => $none($get('panel', 'background', 'background-color')),
            'panelTextColor' => $get('panelText', 'color'),
            'panelBorder' => $none($get('panel', 'border')),
            'panelRadius' => $none($get('panel', 'border-radius')),
            'panelPadding' => $get('panel', 'padding') ?: ($bottom !== '' ? '0 0 ' . $bottom : ''),
            'accentColor' => $get('icon', 'color'),
        ]);
        $titleWeight = $get('title', 'font-weight');
        // "padding: 0 20px" → top and bottom; UberMenu's own default for padded custom content is 20px all round.
        $parts = preg_split('/\s+/', $get('content', 'padding'), -1, PREG_SPLIT_NO_EMPTY) ?: [];
        $contentPadding = $parts ? [$parts[0], $parts[2] ?? $parts[0]] : ['20px', '20px'];
        return [
            'menu' => $menu,
            'titleSize' => $get('title', 'font-size'),
            'titleBold' => $titleWeight === '' || in_array($titleWeight, ['bold', 'bolder', '600', '700', '800', '900'], true),
            'contentPadding' => $contentPadding,
            // Colour only when a rule names the link itself: one set on the list item does not reach the link.
            'viewAll' => ['align' => $get('viewAll', 'text-align') === 'center' ? 'center' : '', 'bold' => in_array($get('viewAll', 'font-weight'), ['bold', '600', '700', '800', '900'], true),
                'color' => $get('viewAllLink', 'color'), 'underline' => $get('viewAll', 'text-decoration') === 'underline' || $get('viewAllLink', 'text-decoration') === 'underline'],
            'descriptionColor' => $get('description', 'color'),
            'accent' => $get('icon', 'color'),
            'sources' => $sources,
        ];
    }

    /**
     * Collects, from one stylesheet, the declarations of the few UberMenu selectors that decide the menu's look.
     * A later declaration replaces an earlier one unless the earlier one is !important and the later one is not.
     *
     * @param array<string,array<string,array{0:string,1:bool}>> $roles
     */
    private function menu_css_roles(string $css, string $skin, array &$roles): void
    {
        $css = preg_replace('#/\*.*?\*/#s', '', $css);
        // Leave out @media and other nested blocks: only the rules that always apply.
        $flat = '';
        $depth = 0;
        $start = 0;
        $skipFrom = -1;
        for ($i = 0, $n = strlen($css); $i < $n; $i++) {
            if ($css[$i] === '{') {
                if ($depth === 0 && preg_match('/@[\w-]+[^{};]*$/', substr($css, $start, $i - $start))) {
                    $skipFrom = $start;
                }
                $depth++;
            } elseif ($css[$i] === '}') {
                $depth = max(0, $depth - 1);
                if ($depth === 0) {
                    if ($skipFrom < 0) {
                        $flat .= substr($css, $start, $i - $start + 1);
                    }
                    $skipFrom = -1;
                    $start = $i + 1;
                }
            }
        }
        $patterns = [
            'top' => '/\.ubermenu-item-level-0>\.ubermenu-target$/',
            'topActive' => '/\.ubermenu-item-level-0(?::hover|\.ubermenu-active)>\.ubermenu-target$/',
            'bar' => '/^\.ubermenu-skin-[\w-]+$/',
            'panel' => '/(?:\.ubermenu-submenu\.ubermenu-submenu-drop|\.ubermenu-item-level-0>\.ubermenu-submenu(?:-drop)?)$/',
            'panelText' => '/\.ubermenu-skin-[\w-]+ \.ubermenu-submenu$/',
            'title' => '/(?:\.ubermenu-item-level-1 \.ubermenu-target-title|\.ubermenu-submenu \.ubermenu-item-header>\.ubermenu-target)$/',
            'icon' => '/\.ubermenu-submenu \.(?:fa[srlbdt]?|fa-[\w-]+|ubermenu-icon)$/',
            'content' => '/\.ubermenu-custom-content(?:-padded)?$/',
            'viewAll' => '/\.ubermenu-item-view-all$/',
            'viewAllLink' => '/\.ubermenu-item-view-all[> ](?:a|\.ubermenu-target)$/',
            'description' => '/\.ubermenu-target-description$/',
        ];
        $clean = static function (string $v): string {
            $v = trim(preg_replace('/\s+/', ' ', $v));
            return (strlen($v) < 300 && preg_match('/^[#\w\s.,%()\/+-]+$/', $v) && !preg_match('/url\s*\(|expression|javascript/i', $v)) ? $v : '';
        };
        preg_match_all('/([^{}]+)\{([^{}]*)\}/', $flat, $found, PREG_SET_ORDER);
        foreach ($found as $rule) {
            foreach (explode(',', $rule[1]) as $selector) {
                $selector = preg_replace('/\s*>\s*/', '>', trim(preg_replace('/\s+/', ' ', $selector)));
                if (strpos($selector, 'ubermenu') === false || preg_match('/ubermenu-(vertical|responsive-toggle|tab\b|tabs)|\.rtl|:first-child|:not\(/', $selector)) {
                    continue;
                }
                if (preg_match('/\.ubermenu-skin-([\w-]+)/', $selector, $m) && $skin !== '' && $m[1] !== $skin) {
                    continue; // a rule for another skin
                }
                $state = (bool)preg_match('/:hover|:focus|\.ubermenu-active|\.ubermenu-current/', $selector);
                foreach ($patterns as $role => $pattern) {
                    // Hover and current-page rules only describe the active top-level item.
                    if (!preg_match($pattern, $selector) || ($state && $role !== 'topActive')) {
                        continue;
                    }
                    foreach (explode(';', $rule[2]) as $declaration) {
                        if (strpos($declaration, ':') === false) {
                            continue;
                        }
                        [$property, $value] = array_map('trim', explode(':', $declaration, 2));
                        $important = stripos($value, '!important') !== false;
                        $value = $clean(str_ireplace('!important', '', $value));
                        $property = strtolower($property);
                        if ($value === '' || (!$important && !empty($roles[$role][$property][1]))) {
                            continue;
                        }
                        $roles[$role][$property] = [$value, $important];
                    }
                }
            }
        }
    }

    // ---------------------------------------------------------------- core Navigation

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
