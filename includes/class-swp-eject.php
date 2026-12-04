<?php
/**
 * Eject: replace this plugin's own blocks in saved content with core blocks, so the plugin can be removed.
 *
 * Every StarterWP block has a static core-block equivalent here. Ejecting freezes anything that was computed on
 * each page view (the current year, time left, the list of headings, the page's own address) at its value on the
 * day of the eject. The previous content is kept in post meta until `wp swp eject --undo` or `--forget`.
 */

defined('ABSPATH') || exit;

final class SWP_Eject
{
    public const META_PREVIOUS = '_swp_eject_previous_content';

    /** @var string[] notes for the post being converted */
    private array $notes = [];
    private ?WP_Post $post = null;
    /** The content being converted, for blocks that read the rest of the page (the table of contents). */
    private string $content = '';

    // ---------------------------------------------------------------- markup helpers (what the editor would save)

    private static function wrap(string $name, array $attrs, string $html): string
    {
        $json = $attrs ? ' ' . serialize_block_attributes($attrs) : '';
        return "<!-- wp:$name$json -->\n$html\n<!-- /wp:$name -->";
    }

    private static function p(string $html): string
    {
        return trim(wp_strip_all_tags($html)) === '' ? '' : self::wrap('paragraph', [], '<p>' . $html . '</p>');
    }

    private static function h(string $text, int $level): string
    {
        $level = max(1, min(6, $level));
        return trim($text) === '' ? '' : self::wrap('heading', $level === 2 ? [] : ['level' => $level], "<h$level class=\"wp-block-heading\">" . esc_html($text) . "</h$level>");
    }

    private static function img(string $url, string $alt = '', string $caption = '', string $href = ''): string
    {
        if ($url === '') {
            return '';
        }
        $img = '<img src="' . esc_url($url, ['http', 'https', 'data']) . '" alt="' . esc_attr($alt) . '"/>';
        if ($href !== '') {
            $img = '<a href="' . esc_url($href) . '">' . $img . '</a>';
        }
        return self::wrap('image', $href !== '' ? ['linkDestination' => 'custom'] : [], '<figure class="wp-block-image">' . $img . ($caption !== '' ? '<figcaption class="wp-element-caption">' . esc_html($caption) . '</figcaption>' : '') . '</figure>');
    }

    /** @param string[] $items inline HTML */
    private static function ul(array $items, bool $ordered = false): string
    {
        $items = array_values(array_filter($items, static fn($i) => trim(wp_strip_all_tags($i)) !== ''));
        if (!$items) {
            return '';
        }
        $tag = $ordered ? 'ol' : 'ul';
        $inner = implode("\n\n", array_map(static fn($i) => self::wrap('list-item', [], '<li>' . $i . '</li>'), $items));
        return self::wrap('list', $ordered ? ['ordered' => true] : [], "<$tag class=\"wp-block-list\">" . $inner . "</$tag>");
    }

    private static function button(string $text, string $url): string
    {
        if (trim($text) === '' || $url === '') {
            return '';
        }
        $button = self::wrap('button', [], '<div class="wp-block-button"><a class="wp-block-button__link wp-element-button" href="' . esc_url($url) . '">' . esc_html($text) . '</a></div>');
        return self::wrap('buttons', [], '<div class="wp-block-buttons">' . $button . '</div>');
    }

    private static function join(array $blocks): string
    {
        return implode("\n\n", array_values(array_filter($blocks, static fn($b) => $b !== '')));
    }

    // ---------------------------------------------------------------- one block

    /** Core-block markup for one of this plugin's blocks, or null to leave the block as it is. */
    private function convert(string $name, array $a): ?string
    {
        $s = static fn(string $key): string => trim((string)($a[$key] ?? ''));
        switch ($name) {
            case 'starterwp/copyright':
                $this->notes[] = 'The copyright line no longer updates its year by itself.';
                return self::p(wp_kses_post(strtr($s('format') ?: '© {year} {site}. All Rights Reserved.', ['{year}' => wp_date('Y'), '{site}' => get_bloginfo('name')])));
            case 'starterwp/icon':
                if ($s('svg') === '') {
                    return '';
                }
                $svg = $s('svg');
                if ($s('color') !== '' && strpos($svg, 'fill=') === false) {
                    $svg = preg_replace('/<svg\b/', '<svg fill="' . esc_attr($s('color')) . '"', $svg, 1);
                }
                $size = max(8, (int)($a['size'] ?? 32));
                $figure = '<figure class="wp-block-image is-resized"><img src="data:image/svg+xml;base64,' . base64_encode($svg) . '" alt="' . esc_attr($s('label')) . '" style="width:' . $size . 'px"/></figure>';
                if ($s('url') !== '') {
                    $figure = str_replace(['<img ', '/></figure>'], ['<a href="' . esc_url($s('url')) . '"><img ', '/></a></figure>'], $figure);
                }
                return self::wrap('image', ['width' => $size . 'px'] + ($s('url') !== '' ? ['linkDestination' => 'custom'] : []), $figure);
            case 'starterwp/content-slider':
                $out = [];
                foreach ((array)($a['slides'] ?? []) as $slide) {
                    $out[] = self::img((string)($slide['url'] ?? ''), (string)($slide['alt'] ?? ''), '', (string)($slide['link'] ?? ''));
                    $out[] = self::h((string)($slide['title'] ?? ''), 3);
                    $out[] = self::p(esc_html(wp_strip_all_tags((string)($slide['text'] ?? ''))));
                }
                $this->notes[] = 'The slider became its slides one after another.';
                return self::join($out);
            case 'starterwp/counter':
                $value = (float)($a['value'] ?? 0);
                $number = esc_html($s('prefix') . number_format_i18n($value, floor($value) == $value ? 0 : 2) . $s('suffix'));
                return self::p(trim(esc_html($s('before')) . ' <strong>' . $number . '</strong> ' . esc_html($s('after'))));
            case 'starterwp/progress':
                return self::ul(array_map(static fn($i) => esc_html(trim((string)($i['label'] ?? '') . ': ' . (float)($i['value'] ?? 0) . '%', ': ')), (array)($a['items'] ?? [])));
            case 'starterwp/countdown':
                $target = strtotime($s('target'));
                $this->notes[] = 'The countdown became its date as text.';
                return $target ? self::p(esc_html(wp_date(get_option('date_format') . ' ' . get_option('time_format'), $target))) : '';
            case 'starterwp/map':
                return $s('address') === '' ? '' : self::p('<a href="' . esc_url('https://www.google.com/maps/search/?api=1&query=' . rawurlencode($s('address'))) . '">' . esc_html($s('title') ?: $s('address')) . '</a>');
            case 'starterwp/star-rating':
                $scale = (int)($a['scale'] ?? 5) === 10 ? 10 : 5;
                $rating = max(0, min($scale, (float)($a['rating'] ?? 0)));
                $shown = rtrim(rtrim(number_format($rating, 1, '.', ''), '0'), '.');
                return self::p(trim(esc_html($s('title')) . ' ' . str_repeat('★', (int)round($rating)) . str_repeat('☆', $scale - (int)round($rating)) . ' ' . esc_html("$shown / $scale")));
            case 'starterwp/share':
                $this->notes[] = 'Share links now point at this page\'s address as it is today.';
                $rendered = render_block(['blockName' => $name, 'attrs' => $a, 'innerBlocks' => [], 'innerHTML' => '', 'innerContent' => []]);
                preg_match_all('#<a href="([^"]+)"[^>]*>([^<]+)</a>#', $rendered, $m, PREG_SET_ORDER);
                return self::join([$s('label') !== '' ? self::p('<strong>' . esc_html($s('label')) . '</strong>') : '',
                    self::ul(array_map(static fn($l) => '<a href="' . esc_url(html_entity_decode($l[1]), ['https', 'mailto']) . '">' . esc_html(html_entity_decode($l[2])) . '</a>', $m))]);
            case 'starterwp/toc':
                $min = max(1, (int)($a['minLevel'] ?? 2));
                $max = max($min, (int)($a['maxLevel'] ?? 3));
                $links = [];
                foreach (swp_blocks_headings($this->content) as $heading) {
                    if ($heading['level'] >= $min && $heading['level'] <= $max) {
                        $links[] = '<a href="#' . esc_attr($heading['id']) . '">' . esc_html($heading['text']) . '</a>';
                    }
                }
                $this->notes[] = 'The table of contents is now a fixed list; update it by hand when headings change.';
                return self::join([$s('title') !== '' ? self::p('<strong>' . esc_html($s('title')) . '</strong>') : '', self::ul($links, true)]);
            case 'starterwp/hover-card':
                $level = (int)($a['headingLevel'] ?? 3);
                return self::join([self::img($s('imageUrl'), $s('imageAlt')), self::h($s('frontTitle'), $level), self::p(wp_kses_post($s('frontText'))), self::h($s('backTitle'), $level),
                    self::p(wp_kses_post($s('backText'))), self::button($s('buttonText'), $s('buttonUrl'))]);
            case 'starterwp/before-after':
                return self::join([self::img($s('beforeUrl'), $s('beforeAlt'), $s('beforeLabel')), self::img($s('afterUrl'), $s('afterAlt'), $s('afterLabel'))]);
            case 'starterwp/hotspots':
                $notes = [];
                foreach ((array)($a['markers'] ?? []) as $marker) {
                    $title = trim((string)($marker['title'] ?? ''));
                    $link = trim((string)($marker['url'] ?? ''));
                    $notes[] = trim(($title !== '' ? '<strong>' . esc_html($title) . '</strong> ' : '') . wp_kses((string)($marker['text'] ?? ''), ['a' => ['href' => true], 'strong' => [], 'em' => [], 'br' => []])
                        . ($link !== '' ? ' <a href="' . esc_url($link) . '">' . esc_html__('More', 'starterwp-blocks') . '</a>' : ''));
                }
                $this->notes[] = 'Image hotspots became the image and a numbered list; the markers on the image are gone.';
                return self::join([self::img($s('imageUrl'), $s('imageAlt')), self::ul($notes, true)]);
            case 'starterwp/rotating-text':
                $phrases = array_filter(array_map(static fn($p) => trim((string)$p), (array)($a['phrases'] ?? [])));
                return self::h(trim($s('prefix') . ' ' . implode(', ', $phrases) . ' ' . $s('suffix')), (int)($a['level'] ?? 3));
        }
        return null;
    }

    // ---------------------------------------------------------------- mega menu

    /**
     * A Mega Menu as a core Navigation block. Each item becomes a link, or a submenu holding the links found in its
     * panel; the text next to a link becomes that link's description.
     */
    private function menu_to_navigation(array $menu): string
    {
        $out = [];
        $panels = false;
        foreach ((array)($menu['innerBlocks'] ?? []) as $item) {
            if (($item['blockName'] ?? '') !== 'starterwp/menu-item') {
                continue;
            }
            $attrs = array_filter(['label' => trim((string)($item['attrs']['label'] ?? '')), 'url' => trim((string)($item['attrs']['url'] ?? '')), 'opensInNewTab' => !empty($item['attrs']['newTab']), 'kind' => 'custom']);
            if (($attrs['label'] ?? '') === '') {
                continue;
            }
            $links = [];
            $this->menu_links((array)($item['innerBlocks'] ?? []), $links);
            if (!$links) {
                $out[] = '<!-- wp:navigation-link ' . serialize_block_attributes($attrs + ['isTopLevelLink' => true]) . ' /-->';
                continue;
            }
            $panels = true;
            $children = array_map(static fn($link) => '<!-- wp:navigation-link ' . serialize_block_attributes(array_filter($link) + ['kind' => 'custom']) . ' /-->', $links);
            $out[] = '<!-- wp:navigation-submenu ' . serialize_block_attributes($attrs) . " -->\n" . implode("\n\n", $children) . "\n<!-- /wp:navigation-submenu -->";
        }
        if (!$out) {
            return '';
        }
        if ($panels) {
            $this->notes[] = 'Mega menu panels became ordinary drop-down menus: their columns, icons and automatic post lists are not part of a Navigation block.';
        }
        return '<!-- wp:navigation ' . serialize_block_attributes(['overlayMenu' => 'mobile']) . " -->\n" . implode("\n\n", $out) . "\n<!-- /wp:navigation -->";
    }

    /**
     * The links inside a panel, in order. A box that holds one link and some text gives that link a description.
     *
     * @param array<int,array{label:string,url:string,description:string}> $links
     */
    private function menu_links(array $blocks, array &$links): void
    {
        foreach ($blocks as $block) {
            $html = serialize_block($block);
            $rendered = preg_replace('#<!--.*?-->#s', '', $html);
            $isCard = strpos((string)($block['attrs']['className'] ?? ''), 'swp-menu-card') !== false;
            if (!$isCard && !empty($block['innerBlocks'])) {
                $this->menu_links($block['innerBlocks'], $links);
                continue;
            }
            if (!preg_match_all('#<a\b[^>]*\bhref="([^"]*)"[^>]*>(.*?)</a>#is', $rendered, $found, PREG_SET_ORDER)) {
                continue;
            }
            foreach ($found as $i => $a) {
                $label = trim(html_entity_decode(wp_strip_all_tags($a[2]), ENT_QUOTES, 'UTF-8'));
                if ($label === '') {
                    continue;
                }
                $description = '';
                if ($isCard && $i === 0 && count($found) === 1) {
                    $description = trim(preg_replace('/\s+/', ' ', html_entity_decode(wp_strip_all_tags(str_replace($a[0], '', $rendered)), ENT_QUOTES, 'UTF-8')));
                }
                $links[] = ['label' => $label, 'url' => html_entity_decode($a[1], ENT_QUOTES, 'UTF-8'), 'description' => $description];
            }
        }
    }

    // ---------------------------------------------------------------- content

    /** @return array{content:string,changed:int,notes:string[]} */
    public function convert_content(string $content, ?WP_Post $post = null): array
    {
        $this->notes = [];
        $this->post = $post;
        $this->content = $content;
        $changed = 0;
        // Headings a table of contents links to need their id written into the heading itself.
        if (strpos($content, '<!-- wp:starterwp/toc') !== false) {
            $ids = [];
            foreach (swp_blocks_headings($content) as $heading) {
                $ids[$heading['text']][] = $heading['id'];
            }
            $content = preg_replace_callback('#(<!-- wp:heading[^>]*-->\s*)<(h[1-6])((?:(?!\sid=)[^>])*)>(.*?)</\2>#s', static function ($m) use (&$ids) {
                $text = trim(wp_strip_all_tags($m[4]));
                $id = isset($ids[$text]) ? array_shift($ids[$text]) : null;
                return $id ? $m[1] . '<' . $m[2] . $m[3] . ' id="' . esc_attr($id) . '">' . $m[4] . '</' . $m[2] . '>' : $m[0];
            }, $content);
        }
        // Blocks that hold other blocks keep what is inside them. A carousel becomes a Group of its slides, and a
        // slideshow background becomes a Cover with its first image.
        $content = preg_replace_callback('#<!-- wp:starterwp/carousel(?:\s+\{.*?\})?\s*-->(.*?)<!-- /wp:starterwp/carousel -->#s', function ($m) use (&$changed) {
            $changed++;
            $this->notes[] = 'A carousel became a list: every slide is shown, one under the other.';
            return "<!-- wp:group -->\n<div class=\"wp-block-group\">" . trim($m[1]) . "</div>\n<!-- /wp:group -->";
        }, $content);
        $content = preg_replace_callback('#<!-- wp:starterwp/slideshow(?:\s+(\{.*?\}))?\s*-->(.*?)<!-- /wp:starterwp/slideshow -->#s', function ($m) use (&$changed) {
            $changed++;
            $a = isset($m[1]) ? (array)json_decode($m[1], true) : [];
            $first = (array)(((array)($a['images'] ?? []))[0] ?? []);
            $url = (string)($first['url'] ?? '');
            $id = (int)($first['id'] ?? 0);
            $color = sanitize_hex_color((string)($a['overlayColor'] ?? '')) ?: '#000000';
            $dim = !empty($a['overlayColor']) ? (int)(round(((int)($a['overlayOpacity'] ?? 0)) / 10) * 10) : 0;
            $attrs = array_filter(['url' => $url, 'id' => $id]) + ['dimRatio' => $dim, 'customOverlayColor' => $color];
            $wrap = ['wp-block-cover'];
            $style = '';
            if (preg_match('/^([\d.]+)(px|vh|%|em|rem|vw)$/', (string)($a['minHeight'] ?? ''), $h)) {
                $attrs['minHeight'] = (float)$h[1] == (int)$h[1] ? (int)$h[1] : (float)$h[1];
                $attrs['minHeightUnit'] = $h[2];
                $style = ' style="min-height:' . esc_attr($a['minHeight']) . '"';
            }
            if (!empty($a['align'])) {
                $attrs['align'] = (string)$a['align'];
                $wrap[] = 'align' . $a['align'];
            }
            $span = 'wp-block-cover__background' . ($dim !== 50 ? ' has-background-dim-' . $dim : '') . ' has-background-dim';
            $this->notes[] = 'A slideshow background became a Cover block with its first image.';
            return '<!-- wp:cover ' . serialize_block_attributes($attrs) . " -->\n" . '<div class="' . esc_attr(implode(' ', $wrap)) . '"' . $style . '>'
                . ($url !== '' ? '<img class="wp-block-cover__image-background' . ($id ? ' wp-image-' . $id : '') . '" alt="" src="' . esc_url($url) . '" data-object-fit="cover"/>' : '')
                . '<span aria-hidden="true" class="' . $span . '" style="background-color:' . esc_attr($color) . '"></span><div class="wp-block-cover__inner-container">' . trim($m[2]) . "</div></div>\n<!-- /wp:cover -->";
        }, $content);
        // A Mega Menu holds other blocks, so it is replaced as a whole, before the blocks that stand alone.
        $content = preg_replace_callback('#<!-- wp:starterwp/menu(?:\s+\{.*?\})?\s*-->.*?<!-- /wp:starterwp/menu -->#s', function ($m) use (&$changed) {
            $parsed = parse_blocks($m[0]);
            $changed += 1 + count($parsed[0]['innerBlocks'] ?? []);
            return $this->menu_to_navigation($parsed[0] ?? []);
        }, $content);
        $out = preg_replace_callback('#<!-- wp:(starterwp/[a-z-]+)(\s+(\{.*?\}))?\s*/-->#s', function ($m) use (&$changed) {
            $attrs = isset($m[3]) ? json_decode($m[3], true) : [];
            $type = WP_Block_Type_Registry::get_instance()->get_registered($m[1]);
            foreach ((array)($type->attributes ?? []) as $key => $definition) {
                if (!array_key_exists($key, (array)$attrs) && is_array($definition) && array_key_exists('default', $definition)) {
                    $attrs[$key] = $definition['default'];
                }
            }
            $core = $this->convert($m[1], is_array($attrs) ? $attrs : []);
            if ($core === null) {
                return $m[0];
            }
            $changed++;
            return $core;
        }, $content);
        return ['content' => (string)$out, 'changed' => $changed, 'notes' => array_values(array_unique($this->notes))];
    }

    /** Posts whose content uses one of this plugin's blocks. @return int[] */
    public static function posts_with_blocks(): array
    {
        global $wpdb;
        return array_map('intval', $wpdb->get_col($wpdb->prepare(
            "SELECT ID FROM {$wpdb->posts} WHERE post_content LIKE %s AND post_type NOT IN ('revision') AND post_status NOT IN ('trash','auto-draft') ORDER BY ID",
            '%' . $wpdb->esc_like('<!-- wp:starterwp/') . '%'
        )));
    }

    /** Ejects one post. The content it had is kept in post meta so the change can be undone. */
    public function apply(int $post_id): array
    {
        $post = get_post($post_id);
        if (!$post) {
            return ['ok' => false, 'changed' => 0, 'notes' => []];
        }
        $result = $this->convert_content($post->post_content, $post);
        if (!$result['changed']) {
            return ['ok' => true] + $result;
        }
        if (!metadata_exists('post', $post_id, self::META_PREVIOUS)) {
            update_post_meta($post_id, self::META_PREVIOUS, wp_slash($post->post_content));
        }
        $saved = wp_update_post(wp_slash(['ID' => $post_id, 'post_content' => $result['content']]), true);
        return ['ok' => !is_wp_error($saved)] + $result;
    }

    public static function undo(int $post_id): bool
    {
        if (!metadata_exists('post', $post_id, self::META_PREVIOUS)) {
            return false;
        }
        wp_update_post(wp_slash(['ID' => $post_id, 'post_content' => (string)get_post_meta($post_id, self::META_PREVIOUS, true)]));
        delete_post_meta($post_id, self::META_PREVIOUS);
        return true;
    }
}
