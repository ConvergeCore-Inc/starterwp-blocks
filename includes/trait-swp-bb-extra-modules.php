<?php
/**
 * More Beaver Builder and Ultimate Addons module handlers for SWP_BB_Converter.
 *
 * These live in their own file so handlers can be added without editing the core converter. Each handler takes a
 * module's settings and returns block markup. Anything a handler cannot carry over is added to the report notes.
 */

defined('ABSPATH') || exit;

trait SWP_BB_Extra_Modules
{
    private int $queryId = 0;

    /** Returns block markup for the module, or null when there is no handler for this module type here. */
    private function extra_module(string $type, array $s): ?string
    {
        switch ($type) {
            case 'uabb-gravity-form':
                return $this->gravity_form_module($s);
            case 'spacer-gap':
                return $this->spacer_module($s);
            case 'video':
                return $this->video_module($s);
            case 'uabb-video':
                return $this->uabb_video_module($s);
            case 'advanced-separator':
                return $this->advanced_separator_module($s);
            case 'list-icon':
                return $this->list_icon_module($s);
            case 'list':
                return $this->bb_list_module($s);
            case 'info-list':
                return $this->info_list_module($s);
            case 'cta':
                return $this->cta_module($s);
            case 'callout':
                return $this->callout_module($s);
            case 'image-icon':
                return $this->image_icon_module($s);
            case 'uabb-image-carousel':
                return $this->image_carousel_module($s);
            case 'uabb-table':
                return $this->table_module($s);
            case 'post-grid':
            case 'blog-posts':
                return $this->posts_module($s, $type);
            case 'fl-post-content':
                return $this->block('core/post-content', ['layout' => ['type' => 'constrained']], '', [], '', true);
        }
        return $this->core_module($type, $s);
    }

    /** Reports a module (or part of one) that could not be converted and returns a visible placeholder. */
    private function unconverted_placeholder(string $label): string
    {
        $this->report['unconverted'][] = $label;
        return $this->block('core/html', [], '<div class="swp-unconverted">' . esc_html(sprintf('Beaver Builder module "%s" could not be converted automatically. Rebuild this part with blocks.', $label)) . '</div>');
    }

    private function px($value, float $fallback = 0): string
    {
        $n = (float)$value;
        if ($n <= 0) {
            $n = $fallback;
        }
        return rtrim(rtrim(number_format($n, 2, '.', ''), '0'), '.') . 'px';
    }

    // ================================================================================================ forms

    /** Ultimate Addons "Gravity Forms Styler": the form itself, plus the custom title when one was typed in. */
    private function gravity_form_module(array $s): string
    {
        $id = (int)($s['form_id'] ?? 0);
        if ($id <= 0) {
            return '';
        }
        $option = (string)($s['form_title_option'] ?? 'yes');
        $own = $option === 'yes'; // show the form's own title and description
        $ajax = ($s['form_ajax_option'] ?? 'true') === 'true';
        $align = (string)($s['form_text_align'] ?? '');
        $out = [];
        if ($option === 'no') {
            $title = trim((string)($s['form_title'] ?? ''));
            if ($title !== '') {
                $level = (int)substr((string)($s['form_title_tag_selection'] ?? 'h3'), 1) ?: 3;
                $out[] = $this->heading(esc_html($title), $level, ['color' => '', 'align' => $align === 'center' ? 'center' : '', 'fontSize' => '', 'transform' => '']);
            }
            $desc = trim((string)($s['form_desc'] ?? ''));
            if ($desc !== '') {
                foreach ($this->html_to_blocks(wpautop($desc), ['color' => '', 'align' => $align === 'center' ? 'center' : '']) as $b) {
                    $out[] = $b;
                }
            }
        }
        $registered = class_exists('WP_Block_Type_Registry') && WP_Block_Type_Registry::get_instance()->is_registered('gravityforms/form');
        /**
         * Whether to embed forms with the Gravity Forms block (true) or its shortcode (false).
         * Defaults to the block when Gravity Forms has registered it.
         */
        if (apply_filters('swp_bb_use_gravity_forms_block', $registered, $id)) {
            $out[] = $this->block('gravityforms/form', ['formId' => (string)$id, 'title' => $own, 'description' => $own, 'ajax' => $ajax], '', [], '', true);
        } else {
            $out[] = $this->block('core/shortcode', [], sprintf('[gravityform id="%d" title="%s" description="%s" ajax="%s"]', $id, $own ? 'true' : 'false', $own ? 'true' : 'false', $ajax ? 'true' : 'false'));
        }
        return implode("\n\n", $out);
    }

    // ================================================================================================ spacing / separators

    private function spacer_module(array $s): string
    {
        $h = $this->px($s['desktop_space'] ?? 0, 10);
        return $this->block('core/spacer', ['height' => $h], '<div style="height:' . $h . '" aria-hidden="true" class="wp-block-spacer"></div>');
    }

    private function separator_block(string $color): string
    {
        $hex = $this->hex($color);
        if ($hex === '') {
            return $this->block('core/separator', [], '<hr class="wp-block-separator has-alpha-channel-opacity"/>');
        }
        $slug = $this->palette[$hex] ?? '';
        if ($slug !== '') {
            return $this->block('core/separator', ['backgroundColor' => $slug],
                '<hr class="wp-block-separator has-text-color has-' . esc_attr($slug) . '-color has-alpha-channel-opacity has-' . esc_attr($slug) . '-background-color has-background"/>');
        }
        return $this->block('core/separator', ['style' => ['color' => ['background' => $hex]]],
            '<hr class="wp-block-separator has-text-color has-alpha-channel-opacity has-background" style="background-color:' . esc_attr($hex) . ';color:' . esc_attr($hex) . '"/>');
    }

    /** Ultimate Addons "Advanced Separator": a line, optionally with an icon or image in the middle. */
    private function advanced_separator_module(array $s): string
    {
        $line = $this->separator_block((string)($s['color'] ?? ''));
        if (($s['separator'] ?? 'line') !== 'line_icon') {
            return $line;
        }
        $mark = '';
        if (($s['image_type'] ?? 'icon') === 'photo' && !empty($s['photo_src'])) {
            $mark = $this->photo_module(['photo_source' => 'library', 'photo' => (int)($s['photo'] ?? 0), 'photo_src' => (string)$s['photo_src'], 'align' => 'center', 'width' => (int)($s['img_size'] ?? 0) ?: '']);
        } elseif (!empty($s['icon'])) {
            $mark = $this->icon_block((string)$s['icon'], ['size' => (int)($s['icon_size'] ?? 30) ?: 30, 'color' => (string)($s['icon_color'] ?? ''), 'justify' => 'center']);
        }
        if ($mark === '') {
            return $line;
        }
        $this->report['notes'][] = 'A separator with an icon in the middle became the icon followed by a line.';
        return $mark . "\n\n" . $line;
    }

    // ================================================================================================ video

    /** Any video source Beaver Builder accepts: a file URL, a provider URL, a shortcode or embed HTML. */
    private function media_from_source(string $source, array $o = []): string
    {
        $source = trim($source);
        if ($source === '') {
            return '';
        }
        if (preg_match('/^\[[a-z][\w-]*(\s[^\]]*)?\]$/i', $source)) {
            return $this->block('core/shortcode', [], $source);
        }
        if ($source[0] === '<') {
            return $this->block('core/html', [], $source);
        }
        if (!preg_match('#^https?://#i', $source)) {
            return '';
        }
        $host = strtolower((string)wp_parse_url($source, PHP_URL_HOST));
        $path = strtolower((string)wp_parse_url($source, PHP_URL_PATH));
        if (preg_match('/\.(mp4|m4v|mov|webm|ogv)$/', $path)) {
            return $this->video_block(0, $source, $o);
        }
        $providers = ['youtube.com' => 'youtube', 'youtu.be' => 'youtube', 'vimeo.com' => 'vimeo', 'videopress.com' => 'videopress', 'video.wordpress.com' => 'videopress', 'wistia.com' => 'wistia-inc', 'wistia.net' => 'wistia-inc'];
        foreach ($providers as $domain => $slug) {
            if ($host === $domain || substr($host, -strlen('.' . $domain)) === '.' . $domain) {
                return $this->embed_block($source, $slug);
            }
        }
        return $this->embed_block($source, '');
    }

    private function embed_block(string $url, string $provider): string
    {
        $wrapper = '<div class="wp-block-embed__wrapper">' . "\n" . esc_html($url) . "\n" . '</div>';
        if ($provider === '') {
            return $this->block('core/embed', ['url' => $url], '<figure class="wp-block-embed">' . $wrapper . '</figure>');
        }
        $aspect = 'wp-embed-aspect-16-9 wp-has-aspect-ratio';
        return $this->block('core/embed', ['url' => $url, 'type' => 'video', 'providerNameSlug' => $provider, 'responsive' => true, 'className' => $aspect],
            '<figure class="wp-block-embed is-type-video is-provider-' . esc_attr($provider) . ' wp-block-embed-' . esc_attr($provider) . ' ' . $aspect . '">' . $wrapper . '</figure>');
    }

    private function video_block(int $id, string $url, array $o = []): string
    {
        $video = '<video';
        if (!empty($o['autoplay'])) {
            $video .= ' autoplay';
        }
        $video .= ' controls';
        if (!empty($o['loop'])) {
            $video .= ' loop';
        }
        if (!empty($o['autoplay'])) {
            $video .= ' muted'; // browsers only autoplay muted video
        }
        if (!empty($o['poster'])) {
            $video .= ' poster="' . esc_url($o['poster']) . '"';
        }
        $video .= ' src="' . esc_url($url) . '"';
        if (!empty($o['autoplay'])) {
            $video .= ' playsinline';
        }
        $video .= '></video>';
        return $this->block('core/video', $id ? ['id' => $id] : [], '<figure class="wp-block-video">' . $video . '</figure>');
    }

    /** Beaver Builder "Video". */
    private function video_module(array $s): string
    {
        $type = (string)($s['video_type'] ?? 'media_library');
        $o = ['autoplay' => ($s['autoplay'] ?? '0') === '1', 'loop' => ($s['loop'] ?? '0') === '1', 'poster' => (string)($s['poster_src'] ?? '')];
        if ($type === 'embed') {
            return $this->media_from_source((string)($s['embed_code'] ?? ''), $o);
        }
        $id = (int)($s['video'] ?? 0);
        $data = is_array($s['data'] ?? null) ? $s['data'] : [];
        $url = (string)($data['url'] ?? '');
        if ($url === '' && $id) {
            $url = (string)wp_get_attachment_url($id);
        }
        if ($url === '') {
            $url = (string)($s['video_webm_src'] ?? '');
        }
        if ($url === '') {
            return $type === 'media_library' && !$id ? '' : $this->unconverted_placeholder('video (' . $type . ', no source found)');
        }
        return $this->video_block($id, $url, $o);
    }

    /** Ultimate Addons "Video". */
    private function uabb_video_module(array $s): string
    {
        $type = (string)($s['video_type'] ?? 'youtube');
        $o = ['autoplay' => ($s['autoplay'] ?? '0') === '1', 'loop' => ($s['loop'] ?? '0') === '1'];
        if ($type === 'youtube') {
            return $this->media_from_source((string)($s['youtube_link'] ?? ''));
        }
        if ($type === 'vimeo') {
            return $this->media_from_source((string)($s['vimeo_link'] ?? ''));
        }
        if ($type === 'wistia') {
            return $this->media_from_source((string)($s['wistia_link'] ?? ''));
        }
        $url = trim((string)($s['video_url'] ?? ''));
        if ($url === '' && !empty($s['video'])) {
            $url = (string)wp_get_attachment_url((int)$s['video']);
        }
        $out = $this->media_from_source($url, $o);
        return $out !== '' ? $out : $this->unconverted_placeholder('uabb-video (' . $type . ', no source found)');
    }

    // ================================================================================================ lists

    /** @param string[] $items inline HTML for each item */
    private function list_items_block(array $items, bool $ordered = false): string
    {
        $inner = [];
        foreach ($items as $html) {
            if (trim(wp_strip_all_tags($html)) === '') {
                continue;
            }
            $inner[] = $this->block('core/list-item', [], '<li>' . $html . '</li>');
        }
        if (!$inner) {
            return '';
        }
        $tag = $ordered ? 'ol' : 'ul';
        return $this->block('core/list', $ordered ? ['ordered' => true] : [], '<' . $tag . ' class="wp-block-list">', $inner, '</' . $tag . '>');
    }

    private function inline_html(string $html): string
    {
        $allowed = ['a' => ['href' => true, 'target' => true, 'rel' => true], 'strong' => [], 'em' => [], 'b' => [], 'i' => [], 'code' => [], 'sup' => [], 'sub' => [], 'br' => []];
        return trim(wp_kses($html, $allowed));
    }

    /** Ultimate Addons "List Icon": a list whose bullets were one shared icon or image. */
    private function list_icon_module(array $s): string
    {
        $items = [];
        foreach ($this->list_setting($s['list_items'] ?? []) as $item) {
            $items[] = $this->inline_html((string)($item['title'] ?? ''));
        }
        $list = $this->list_items_block($items);
        if ($list !== '') {
            $this->report['notes'][] = 'Icon lists became regular lists; the custom bullet icon or image was not carried over.';
        }
        return $list;
    }

    /** Beaver Builder "List": items with an optional heading and rich content. */
    private function bb_list_module(array $s): string
    {
        $level = (int)substr((string)($s['heading_tag'] ?? 'h3'), 1) ?: 3;
        $out = [];
        foreach ($this->list_setting($s['list_items'] ?? []) as $item) {
            $heading = trim((string)($item['heading'] ?? ''));
            if ($heading !== '') {
                $out[] = $this->heading($this->inline_html($heading), $level, ['color' => (string)($item['heading_text_color'] ?? ''), 'align' => '', 'fontSize' => '', 'transform' => '']);
            }
            $content = trim((string)($item['content'] ?? ''));
            if ($content !== '') {
                foreach ($this->html_to_blocks($content, ['color' => (string)($item['content_text_color'] ?? ''), 'align' => '']) as $b) {
                    $out[] = $b;
                }
            }
        }
        return implode("\n\n", $out);
    }

    /** Ultimate Addons "Info List": linked titles with optional descriptions. */
    private function info_list_module(array $s): string
    {
        $items = [];
        foreach ($this->list_setting($s['add_list_item'] ?? []) as $item) {
            $title = $this->inline_html((string)($item['list_item_title'] ?? ''));
            if ($title === '') {
                continue;
            }
            $url = trim((string)($item['list_item_url'] ?? ''));
            if ($url !== '' && ($item['list_item_link'] ?? 'no') !== 'no') {
                $blank = ($item['list_item_url_target'] ?? '') === '_blank';
                $title = '<a href="' . esc_url($url) . '"' . ($blank ? ' target="_blank" rel="noreferrer noopener"' : '') . '>' . wp_strip_all_tags($title) . '</a>';
            }
            $desc = trim(wp_strip_all_tags((string)($item['list_item_description'] ?? '')));
            $items[] = $title . ($desc !== '' ? '<br>' . esc_html($desc) : '');
        }
        $list = $this->list_items_block($items);
        if ($list !== '') {
            $this->report['notes'][] = 'Info lists became regular lists; item icons were not carried over.';
        }
        return $list;
    }

    // ================================================================================================ call to action / callout / icon

    /**
     * Maps icon names that have no SVG source to ones that do: Ultimate Addons' own icon font, and Font Awesome 6
     * names when only Font Awesome 5 files are installed.
     */
    private function icon_class(string $class): string
    {
        if (strpos($class, 'ua-icon') === false) {
            [$style, $name] = $this->fa_name($class);
            $fa5 = [
                'calendar-days' => 'calendar-alt', 'cloud-arrow-down' => 'cloud-download-alt', 'cloud-arrow-up' => 'cloud-upload-alt',
                'hand-holding-dollar' => 'hand-holding-usd', 'box-archive' => 'archive', 'square-rss' => 'rss-square',
                'circle-check' => 'check-circle', 'circle-xmark' => 'times-circle', 'xmark' => 'times', 'gear' => 'cog',
                'magnifying-glass' => 'search', 'arrow-right-long' => 'long-arrow-alt-right', 'shield-halved' => 'shield-alt',
                'chart-simple' => 'chart-bar', 'location-dot' => 'map-marker-alt',
                'circle-info' => 'info-circle', 'triangle-exclamation' => 'exclamation-triangle', 'house' => 'home',
            ];
            if (isset($fa5[$name]) && $this->fa_svg($class) === '') {
                $prefix = ['solid' => 'fas', 'regular' => 'far', 'brands' => 'fab'][$style];
                return $prefix . ' fa-' . $fa5[$name];
            }
            return $class;
        }
        if ($this->fa_svg($class) !== '') {
            return $class; // the Ultimate Addons icon font is installed, so the real icon is used
        }
        $map = [
            'ua-icon-calendar-full' => 'far fa-calendar-alt', 'ua-icon-calendar' => 'far fa-calendar', 'ua-icon-video' => 'fas fa-video',
            'ua-icon-youtube' => 'fab fa-youtube', 'ua-icon-clock' => 'far fa-clock', 'ua-icon-envelope' => 'far fa-envelope',
            'ua-icon-phone' => 'fas fa-phone', 'ua-icon-download' => 'fas fa-download', 'ua-icon-user' => 'far fa-user',
            'ua-icon-checkmark' => 'fas fa-check', 'ua-icon-check' => 'fas fa-check', 'ua-icon-star' => 'far fa-star',
        ];
        foreach (preg_split('/\s+/', trim($class)) as $part) {
            if (isset($map[$part])) {
                return $map[$part];
            }
        }
        return $class;
    }

    private function buttons_block(string $text, string $url, bool $newTab, string $bg, string $fg, string $justify): string
    {
        $text = trim($text);
        if ($text === '') {
            return '';
        }
        $button = $this->button(esc_html($text), $url, $newTab, $bg, $fg);
        $attrs = in_array($justify, ['center', 'right'], true) ? ['layout' => ['type' => 'flex', 'justifyContent' => $justify]] : [];
        return $this->block('core/buttons', $attrs, '<div class="wp-block-buttons">', [$button], '</div>');
    }

    /** Beaver Builder "Call to Action": title, text and a button. */
    private function cta_module(array $s): string
    {
        $align = in_array($s['alignment'] ?? '', ['center', 'right'], true) ? (string)$s['alignment'] : '';
        $out = [];
        $title = trim((string)($s['title'] ?? ''));
        if ($title !== '') {
            $out[] = $this->heading($this->inline_html($title), (int)substr((string)($s['title_tag'] ?? 'h3'), 1) ?: 3, ['color' => (string)($s['title_color'] ?? ''), 'align' => $align, 'fontSize' => '', 'transform' => '']);
        }
        $text = trim((string)($s['text'] ?? ''));
        if ($text !== '') {
            foreach ($this->html_to_blocks($text, ['color' => (string)($s['text_color'] ?? ''), 'align' => $align]) as $b) {
                $out[] = $b;
            }
        }
        $button = $this->buttons_block((string)($s['btn_text'] ?? ''), (string)($s['btn_link'] ?? ''), ($s['btn_link_target'] ?? '') === '_blank', (string)($s['btn_bg_color'] ?? ''), (string)($s['btn_text_color'] ?? ''), $align);
        if ($button !== '') {
            $out[] = $button;
            if (!empty($s['btn_icon'])) {
                $this->report['notes'][] = 'Button icons were not carried over.';
            }
        }
        return implode("\n\n", $out);
    }

    /** Beaver Builder "Callout": an icon or photo, a title, text and an optional button. */
    private function callout_module(array $s): string
    {
        $align = in_array($s['align'] ?? '', ['center', 'right'], true) ? (string)$s['align'] : '';
        $out = [];
        if (($s['image_type'] ?? '') === 'icon' && !empty($s['icon'])) {
            $icon = $this->icon_block((string)$s['icon'], ['size' => (int)($s['icon_size'] ?? 30) ?: 30, 'color' => (string)($s['icon_color'] ?? ''), 'justify' => $align ?: 'left']);
            if ($icon !== '') {
                $out[] = $icon;
            }
        } elseif (($s['image_type'] ?? '') === 'photo' && !empty($s['photo_src'])) {
            $out[] = $this->photo_module(['photo_source' => 'library', 'photo' => (int)($s['photo'] ?? 0), 'photo_src' => (string)$s['photo_src'], 'align' => $align ?: 'left']);
        }
        $title = trim((string)($s['title'] ?? ''));
        if ($title !== '') {
            $html = $this->inline_html($title);
            if (!empty($s['link'])) {
                $html = '<a href="' . esc_url((string)$s['link']) . '"' . (($s['link_target'] ?? '') === '_blank' ? ' target="_blank" rel="noreferrer noopener"' : '') . '>' . $html . '</a>';
            }
            $out[] = $this->heading($html, (int)substr((string)($s['title_tag'] ?? 'h3'), 1) ?: 3, ['color' => '', 'align' => $align, 'fontSize' => '', 'transform' => '']);
        }
        $text = trim((string)($s['text'] ?? ''));
        if ($text !== '') {
            foreach ($this->html_to_blocks(wpautop($text), ['color' => '', 'align' => $align]) as $b) {
                $out[] = $b;
            }
        }
        if (($s['cta_type'] ?? 'none') === 'button') {
            $button = $this->buttons_block((string)($s['cta_text'] ?? ''), (string)($s['link'] ?? ''), ($s['link_target'] ?? '') === '_blank', (string)($s['btn_bg_color'] ?? ''), (string)($s['btn_text_color'] ?? ''), $align);
            if ($button !== '') {
                $out[] = $button;
            }
        }
        return implode("\n\n", array_filter($out, static fn($b) => $b !== ''));
    }

    /** Ultimate Addons "Image / Icon". */
    private function image_icon_module(array $s): string
    {
        if (($s['image_type'] ?? 'icon') === 'photo') {
            if (empty($s['photo_src']) && empty($s['photo'])) {
                return '';
            }
            return $this->photo_module(['photo_source' => 'library', 'photo' => (int)($s['photo'] ?? 0), 'photo_src' => (string)($s['photo_src'] ?? ''), 'align' => (string)($s['img_align'] ?? 'center')]);
        }
        if (empty($s['icon'])) {
            return '';
        }
        return $this->icon_block((string)$s['icon'], ['size' => (int)($s['icon_size'] ?? 30) ?: 30, 'color' => (string)($s['icon_color'] ?? ''), 'justify' => (string)($s['icon_align'] ?? 'center')]);
    }

    // ================================================================================================ galleries

    /** Ultimate Addons "Image Carousel": becomes a gallery so every image is in the page without JavaScript. */
    private function image_carousel_module(array $s): string
    {
        $ids = $s['photos'] ?? [];
        if (is_string($ids)) {
            $decoded = json_decode($ids, true);
            $ids = is_array($decoded) ? $decoded : explode(',', $ids);
        }
        $ids = array_values(array_filter(array_map('intval', (array)$ids)));
        $data = is_array($s['photo_data'] ?? null) ? $s['photo_data'] : [];
        $size = (string)($s['photo_size'] ?? 'medium') ?: 'medium';
        $lightbox = ($s['click_action'] ?? '') === 'lightbox';
        $images = [];
        foreach ($ids as $id) {
            $url = (string)wp_get_attachment_image_url($id, $size);
            if ($url === '') {
                $url = (string)($data[$id]['src'] ?? $data[(string)$id]['src'] ?? '');
            }
            if ($url === '') {
                continue;
            }
            $images[] = $this->image($id, $url, ['sizeSlug' => $size, 'lightbox' => $lightbox, 'linkDestination' => 'none']);
        }
        if (!$images) {
            return '';
        }
        $this->report['notes'][] = 'Image carousels became galleries, so every image is visible without scrolling the carousel.';
        $cols = max(1, min(8, (int)($s['grid_column'] ?? 4)));
        return $this->block('core/gallery', ['columns' => $cols, 'linkTo' => 'none'],
            '<figure class="wp-block-gallery has-nested-images columns-' . $cols . ' is-cropped">', $images, '</figure>');
    }

    // ================================================================================================ tables

    /** Ultimate Addons "Table" (manual tables). In its data a "row" item starts a row and is also its first cell. */
    private function table_module(array $s): string
    {
        if (($s['table_type'] ?? 'manual') !== 'manual') {
            return $this->unconverted_placeholder('uabb-table (' . (string)$s['table_type'] . ')');
        }
        $build = function (array $items, string $actionKey, string $textKey): array {
            $rows = [];
            foreach ($items as $item) {
                if (($item[$actionKey] ?? 'cell') === 'row' || !$rows) {
                    $rows[] = [];
                }
                $rows[count($rows) - 1][] = (string)($item[$textKey] ?? '');
            }
            return $rows;
        };
        $head = $build($this->list_setting($s['thead_row'] ?? []), 'head_action', 'heading');
        $body = $build($this->list_setting($s['tbody_row'] ?? []), 'action', 'features');
        if (!$body && !$head) {
            return '';
        }
        $cell = function (string $html, string $tag): string {
            $center = (bool)preg_match('/text-align:\s*center/i', $html);
            $allowed = ['a' => ['href' => true, 'target' => true, 'rel' => true], 'strong' => [], 'em' => [], 'b' => [], 'i' => [], 'br' => [], 'code' => [], 'sup' => [], 'sub' => [],
                'img' => ['src' => true, 'alt' => true, 'width' => true, 'height' => true, 'style' => true, 'class' => true]];
            $html = preg_replace('#</(p|div)>\s*<(p|div)[^>]*>#i', '<br>', $html);
            $html = trim(wp_kses($html, $allowed));
            return '<' . $tag . ($center ? ' class="has-text-align-center" data-align="center"' : '') . '>' . $html . '</' . $tag . '>';
        };
        $section = function (array $rows, string $wrap, string $tag) use ($cell): string {
            if (!$rows) {
                return '';
            }
            $out = '<' . $wrap . '>';
            foreach ($rows as $row) {
                $out .= '<tr>';
                foreach ($row as $c) {
                    $out .= $cell($c, $tag);
                }
                $out .= '</tr>';
            }
            return $out . '</' . $wrap . '>';
        };
        $table = '<figure class="wp-block-table"><table class="has-fixed-layout">' . $section($head, 'thead', 'th') . $section($body, 'tbody', 'td') . '</table></figure>';
        return $this->block('core/table', [], $table);
    }

    // ================================================================================================ post lists

    /** Beaver Builder "Posts" and Ultimate Addons "Advanced Posts" become a Query Loop. */
    private function posts_module(array $s, string $type): string
    {
        $this->queryId++;
        $inherit = ($s['data_source'] ?? 'custom_query') === 'main_query';
        $perPage = (int)($s['posts_per_page'] ?? 0) ?: (int)($s['total_posts'] ?? 0) ?: 10;
        $postType = $s['post_type'] ?? 'post';
        if (is_array($postType)) {
            if (count($postType) > 1) {
                $this->report['notes'][] = 'A post list queried several post types; the Query Loop uses the first one.';
            }
            $postType = reset($postType);
        }
        $orderBy = (string)($s['order_by'] ?? 'date');
        $query = [
            'perPage' => $perPage,
            'pages' => 0,
            'offset' => (int)($s['offset'] ?? 0),
            'postType' => (string)$postType ?: 'post',
            'order' => strtolower((string)($s['order'] ?? 'DESC')) === 'asc' ? 'asc' : 'desc',
            'orderBy' => in_array($orderBy, ['date', 'title', 'modified'], true) ? $orderBy : 'date',
            'author' => '',
            'search' => '',
            'exclude' => [],
            'sticky' => '',
            'inherit' => $inherit,
        ];
        if (!$inherit) {
            foreach (['category' => 'tax_post_category', 'post_tag' => 'tax_post_post_tag'] as $taxonomy => $key) {
                $ids = array_values(array_filter(array_map('intval', explode(',', (string)($s[$key] ?? '')))));
                if (!$ids) {
                    continue;
                }
                if ((string)($s[$key . '_matching'] ?? '1') === '0') {
                    $this->report['notes'][] = 'A post list excluded certain terms; set that filter by hand on the Query Loop.';
                    continue;
                }
                $query['taxQuery'][$taxonomy] = $ids;
            }
        }

        $card = [];
        if (!in_array((string)($s['show_image'] ?? $s['show_featured_image'] ?? '1'), ['0', 'no'], true)) {
            $card[] = $this->block('core/post-featured-image', ['isLink' => true], '', [], '', true);
        }
        $card[] = $this->block('core/post-title', ['level' => 3, 'isLink' => true], '', [], '', true);
        if (!in_array((string)($s['show_date'] ?? '1'), ['0', 'no'], true)) {
            $card[] = $this->block('core/post-date', [], '', [], '', true);
        }
        if (!in_array((string)($s['show_content'] ?? $s['show_excerpt'] ?? '1'), ['0', 'no'], true)) {
            $card[] = $this->block('core/post-excerpt', [], '', [], '', true);
        }
        $more = trim(wp_strip_all_tags((string)($s['more_link_text'] ?? $s['cta_text'] ?? '')));
        $show = $type === 'blog-posts' ? ($s['cta_type'] ?? 'none') !== 'none' : !in_array((string)($s['show_more_link'] ?? '0'), ['0', 'no', ''], true);
        if ($more !== '' && $show) {
            $card[] = $this->block('core/read-more', ['content' => $more], '', [], '', true);
        }

        $columns = $type === 'blog-posts' ? (int)($s['post_per_grid'] ?? 3) : ((($s['layout'] ?? 'grid') === 'feed') ? 1 : (int)($s['post_columns'] ?? 3));
        $templateAttrs = $columns > 1 ? ['layout' => ['type' => 'grid', 'columnCount' => min(6, $columns)]] : [];
        $inner = [$this->block('core/post-template', $templateAttrs, '', $card, '')];

        if (!in_array((string)($s['pagination'] ?? 'none'), ['none', 'no', ''], true)) {
            $inner[] = $this->block('core/query-pagination', [], '', [
                $this->block('core/query-pagination-previous', [], '', [], '', true),
                $this->block('core/query-pagination-numbers', [], '', [], '', true),
                $this->block('core/query-pagination-next', [], '', [], '', true),
            ], '');
        }
        $empty = trim((string)($s['no_results_message'] ?? ''));
        if ($empty !== '') {
            $inner[] = $this->block('core/query-no-results', [], '', [$this->paragraph(esc_html($empty), [])], '');
        }
        $this->report['notes'][] = 'Post lists became Query Loop blocks with a standard card (image, title, date, excerpt); check their design.';
        return $this->block('core/query', ['queryId' => $this->queryId, 'query' => $query], '<div class="wp-block-query">', $inner, '</div>');
    }
}
