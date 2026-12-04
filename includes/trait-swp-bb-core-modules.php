<?php
/**
 * Beaver Builder and Ultimate Addons modules that map onto core blocks or compositions of them.
 *
 * One method per module (or family of modules with the same shape), wired up in core_module(). See
 * docs/COVERAGE.md for the full module list and each module's target.
 */

defined('ABSPATH') || exit;

trait SWP_BB_Core_Modules
{
    /** Returns block markup for the module, or null when there is no handler for this module type here. */
    private function core_module(string $type, array $s): ?string
    {
        switch ($type) {
            case 'box':
                return $this->box_module($s);
            case 'audio':
                return $this->audio_module($s);
            case 'button-group':
                return $this->button_list($this->list_setting($s['items'] ?? []), 'text', 'link', ($s['layout'] ?? '') === 'vertical', (string)($s['align'] ?? ''));
            case 'uabb-button':
                return $this->button_list([$s], 'text', 'link', false, (string)($s['align'] ?? ''));
            case 'uabb-marketing-button':
                return $this->marketing_button_module($s);
            case 'dual-button':
                return $this->dual_button_module($s);
            case 'creative-link':
                return $this->creative_link_module($s);
            case 'uabb-heading':
                return $this->uabb_heading_module($s);
            case 'dual-color-heading':
                return $this->dual_heading_module($s);
            case 'ribbon':
                return $this->plain_heading((string)($s['title'] ?? ''), (string)($s['text_tag_selection'] ?? 'h3'), 'center');
            case 'uabb-photo':
            case 'image-separator':
            case 'uabb-svg-animator':
                return $this->picture($s, 'photo');
            case 'uabb-retina-image':
                return $this->picture(['photo' => $s['default_img'] ?? 0, 'photo_src' => $s['default_img_src'] ?? '', 'photo_url' => $s['default_img_url'] ?? '',
                    'photo_source' => $s['default_img_source'] ?? 'library', 'caption' => ($s['show_caption'] ?? '0') !== '0' ? ($s['custom_caption'] ?? '') : '',
                    'show_caption' => $s['show_caption'] ?? '0', 'link_type' => $s['link_type'] ?? '', 'link_url' => $s['link_url'] ?? '', 'alt' => $s['custom_alt_text'] ?? ''], 'photo');
            case 'uabb-devices':
                return $this->devices_module($s);
            case 'advanced-icon':
                return $this->advanced_icon_module($s);
            case 'info-box':
                return $this->card([
                    'visual' => $s, 'prefix' => $s['heading_prefix'] ?? '', 'title' => $s['title'] ?? '', 'title_tag' => $s['title_tag_selection'] ?? 'h3',
                    'text' => $s['text'] ?? '', 'cta' => $s['cta_type'] ?? 'none', 'link_text' => $s['cta_text'] ?? '', 'button_text' => $s['btn_text'] ?? '',
                    'url' => ($s['cta_type'] ?? '') === 'button' ? ($s['btn_link'] ?? '') : ($s['link'] ?? ''), 'new_tab' => ($s['btn_link_target'] ?? $s['link_target'] ?? '') === '_blank', 'align' => $s['align'] ?? '',
                ]);
            case 'info-banner':
                return $this->card([
                    'visual' => ['image_type' => 'photo', 'photo' => $s['banner_image'] ?? 0, 'photo_src' => $s['banner_image_src'] ?? ''], 'title' => $s['banner_title'] ?? '',
                    'title_tag' => $s['tag_selection'] ?? 'h3', 'text' => $s['banner_desc'] ?? '', 'cta' => $s['cta_type'] ?? 'none', 'link_text' => $s['cta_text'] ?? '',
                    'button_text' => $s['btn_text'] ?? '', 'url' => ($s['cta_type'] ?? '') === 'button' ? ($s['btn_link'] ?? '') : ($s['link'] ?? ''), 'new_tab' => ($s['btn_link_target'] ?? '') === '_blank',
                ]);
            case 'info-table':
                return $this->card([
                    'title' => $s['it_title'] ?? '', 'title_tag' => $s['heading_tag_selection'] ?? 'h3', 'subtitle' => $s['sub_heading'] ?? '', 'visual' => $s, 'text' => $s['it_long_desc'] ?? '',
                    'cta' => ($s['it_link_type'] ?? 'no') === 'no' ? 'none' : 'button', 'button_text' => $s['button_text'] ?? '', 'url' => $s['it_link'] ?? '', 'new_tab' => ($s['it_link_target'] ?? '') === '_blank', 'align' => 'center',
                ]);
            case 'uabb-call-to-action':
                return $this->card([
                    'title' => $s['title'] ?? '', 'title_tag' => $s['title_tag_selection'] ?? 'h3', 'text' => $s['text'] ?? '', 'cta' => 'button',
                    'button_text' => $s['btn_text'] ?? '', 'url' => $s['btn_link'] ?? '', 'new_tab' => ($s['btn_link_target'] ?? '') === '_blank', 'align' => $s['alignment'] ?? '',
                ]);
            case 'team':
                return $this->team_module($s);
            case 'testimonials':
                return $this->bb_testimonials_module($s);
            case 'pricing-table':
            case 'pricing-box':
                return $this->pricing_module($s);
            case 'uabb-price-list':
                return $this->price_list_module($s);
            case 'uabb-business-hours':
                return $this->rows_table(array_map(static fn($r) => [esc_html((string)($r['days'] ?? '')), esc_html((string)($r['hours'] ?? ''))], $this->list_setting($s['businessHours'] ?? [])));
            case 'tabs':
                return $this->tabs_block(array_map(fn($i) => ['label' => (string)($i['label'] ?? ''), 'blocks' => $this->html_to_blocks((string)($i['content'] ?? ''), ['color' => '', 'align' => ''])], $this->list_setting($s['items'] ?? [])));
            case 'advanced-tabs':
                return $this->advanced_tabs_module($s);
            case 'uabb-content-toggle':
                return $this->tabs_block([
                    ['label' => (string)($s['cont1_heading'] ?? ''), 'blocks' => $this->html_to_blocks((string)($s['content_editor'] ?? ''), ['color' => '', 'align' => ''])],
                    ['label' => (string)($s['cont2_heading'] ?? ''), 'blocks' => $this->html_to_blocks((string)($s['content2_editor'] ?? ''), ['color' => '', 'align' => ''])],
                ]);
            case 'uabb-how-to':
                return $this->how_to_module($s);
            case 'uabb-timeline':
                return $this->timeline_module($s);
            case 'post-carousel':
            case 'post-slider':
                $this->report['notes'][] = 'Post carousels and sliders became Query Loop grids.';
                return $this->posts_module($s + ['layout' => 'grid', 'post_columns' => 3], 'post-grid');
            case 'slideshow':
                $this->report['notes'][] = 'Slideshows became galleries, so every image is visible at once.';
                return $this->gallery_module(['photos' => $s['photos'] ?? [], 'photo_columns' => 3]);
            case 'uabb-video-gallery':
                return $this->video_gallery_module($s);
            case 'search':
            case 'uabb-search':
                return $this->search_module($s);
            case 'countdown':
            case 'uabb-countdown':
                return $this->countdown_module($s);
            case 'numbers':
            case 'uabb-numbers':
                return $this->numbers_module($s);
            case 'progress-bar':
                return $this->own_block('progress', ['items' => array_values(array_map(static fn($i) => ['label' => trim(wp_strip_all_tags((string)($i['horizontal_before_number'] ?? $i['circular_before_number'] ?? ''))), 'value' => (float)($i['horizontal_number'] ?? 0)], $this->list_setting($s['horizontal'] ?? [])))], 'items');
            case 'map':
                return $this->own_block('map', ['address' => trim((string)($s['address'] ?? '')), 'title' => trim((string)($s['map_title_attribute'] ?? '')), 'height' => (int)($s['height'] ?? 400) ?: 400], 'address');
            case 'google-map':
                return $this->google_map_module($s);
            case 'star-rating':
                return $this->own_block('star-rating', ['rating' => (float)($s['rating'] ?? 5), 'scale' => (int)($s['total'] ?? 5) > 5 ? 10 : 5]);
            case 'uabb-star-rating':
                return $this->own_block('star-rating', ['rating' => (float)($s['rating'] ?? 5), 'scale' => (int)($s['rating_scale'] ?? 5) === 10 ? 10 : 5, 'title' => trim(wp_strip_all_tags((string)($s['rating_title'] ?? '')))]);
            case 'social-buttons':
                return $this->own_block('share', ['networks' => array_values(array_filter([($s['show_facebook'] ?? '1') !== '0' ? 'facebook' : '', ($s['show_twitter'] ?? '1') !== '0' ? 'x' : '', 'email'])), 'label' => '']);
            case 'uabb-social-share':
                $map = ['facebook' => 'facebook', 'twitter' => 'x', 'linkedin' => 'linkedin', 'pinterest' => 'pinterest', 'reddit' => 'reddit', 'whatsapp' => 'whatsapp', 'email' => 'email'];
                $networks = array_values(array_unique(array_filter(array_map(static fn($i) => $map[(string)($i['social_share_type'] ?? '')] ?? '', $this->list_setting($s['social_icons'] ?? [])))));
                return $networks ? $this->own_block('share', ['networks' => $networks, 'label' => '']) : '';
            case 'uabb-table-of-contents':
                return $this->own_block('toc', ['title' => trim(wp_strip_all_tags((string)($s['heading_title'] ?? '')))]);
            case 'flip-box':
            case 'slide-box':
            case 'interactive-banner-1':
            case 'interactive-banner-2':
                return $this->hover_card_module($type, $s);
            case 'ihover':
                return $this->join_blocks(array_map(fn($i) => $this->hover_card_module('ihover', $i), $this->list_setting($s['ihover_item'] ?? [])));
            case 'uabb-beforeafterslider':
                $url = fn(string $k) => ($s[$k . '_source'] ?? 'library') === 'url' || empty($s[$k . '_src']) ? (string)($s[$k . '_url'] ?? ($s[$k . '_src'] ?? '')) : (string)$s[$k . '_src'];
                return $this->own_block('before-after', ['beforeUrl' => $url('before_photo'), 'afterUrl' => $url('after_photo'), 'beforeLabel' => trim((string)($s['before_label_text'] ?? '')), 'afterLabel' => trim((string)($s['after_label_text'] ?? ''))], 'beforeUrl');
            case 'uabb-hotspot':
                return $this->hotspot_module($s);
            case 'fancy-text':
                return $this->own_block('rotating-text', ['prefix' => trim(wp_strip_all_tags((string)($s['prefix'] ?? ''))), 'suffix' => trim(wp_strip_all_tags((string)($s['suffix'] ?? ''))),
                    'phrases' => array_values(array_filter(array_map('trim', preg_split('/\r?\n|\|/', wp_strip_all_tags((string)($s['fancy_text'] ?? ''))) ?: []))), 'level' => (int)substr((string)($s['text_tag_selection'] ?? 'h3'), 1) ?: 3]);
            case 'modal-popup':
            case 'uabb-off-canvas':
                return $this->reveal_module($type, $s);
            case 'info-circle':
                $out = [];
                foreach ($this->list_setting($s['add_circle_item'] ?? []) as $item) {
                    $out[] = $this->card(['visual' => $item, 'title' => $item['circle_item_title'] ?? '', 'text' => $item['circle_item_description'] ?? '', 'cta' => trim((string)($item['cta_text'] ?? '')) !== '' ? 'link' : 'none',
                        'link_text' => $item['cta_text'] ?? '', 'url' => $item['cta_link'] ?? '']);
                }
                if ($out) {
                    $this->report['notes'][] = 'An info circle became its items one after another.';
                }
                return $this->join_blocks($out);
            case 'login-form':
            case 'uabb-login-form':
                $this->report['notes'][] = 'A login form module became the WordPress login block; its custom fields, labels and redirects were not carried over.';
                return $this->block('core/loginout', ['displayLoginAsForm' => true], '', [], '', true);
            case 'reusable-block':
                $id = (int)preg_replace('/\D+/', '', (string)($s['block_id'] ?? ''));
                return $id && get_post_type($id) === 'wp_block' ? $this->block('core/block', ['ref' => $id], '', [], '', true) : '';
        }
        return $this->themer_module($type, $s);
    }

    // ================================================================================================ StarterWP blocks

    /** One of this plugin's own server-rendered blocks. Returns '' when the attribute named in $required is empty. */
    private function own_block(string $slug, array $attrs, string $required = ''): string
    {
        if ($required !== '' && empty($attrs[$required])) {
            return '';
        }
        return $this->block('starterwp/' . $slug, array_filter($attrs, static fn($v) => $v !== '' && $v !== null), '', [], '', true);
    }

    private function countdown_module(array $s): string
    {
        if (($s['timer_type'] ?? 'fixed') === 'evergreen') {
            return $this->unconverted_placeholder('uabb-countdown (a per-visitor "evergreen" timer has no fixed end date)');
        }
        $time = json_decode(wp_json_encode($s['time'] ?? []), true) ?: [];
        $year = (int)($s['year'] ?? $s['fixed_date_year'] ?? 0);
        $month = (int)($s['month'] ?? $s['fixed_date_month'] ?? 0);
        $day = (int)($s['day'] ?? $s['fixed_date_days'] ?? 0);
        $hour = (int)($time['hours'] ?? $s['fixed_date_hour'] ?? 0);
        $minute = (int)($time['minutes'] ?? $s['fixed_date_minutes'] ?? 0);
        if (strtolower((string)($time['day_period'] ?? '')) === 'pm' && $hour < 12) {
            $hour += 12;
        }
        if (!$year || !$month || !$day) {
            return '';
        }
        return $this->own_block('countdown', ['target' => sprintf('%04d-%02d-%02dT%02d:%02d:00', $year, $month, $day, $hour, $minute), 'expiredText' => trim(wp_strip_all_tags((string)($s['expire_message'] ?? ''))) ?: null]);
    }

    private function numbers_module(array $s): string
    {
        $before = trim(wp_strip_all_tags((string)($s['before_number_text'] ?? $s['before_counter_text'] ?? '')));
        $after = trim(wp_strip_all_tags((string)($s['after_number_text'] ?? $s['after_counter_text'] ?? '')));
        $value = (float)($s['number'] ?? 0);
        if (in_array($s['layout'] ?? 'default', ['bars', 'circle', 'semi-circle'], true) && ($s['number_type'] ?? 'percent') === 'percent') {
            return $this->own_block('progress', ['items' => [['label' => trim($before . ' ' . $after), 'value' => $value]]]);
        }
        $percent = ($s['number_type'] ?? 'standard') === 'percent' ? '%' : '';
        $out = $this->visual($s);
        return $this->join_blocks([$out, $this->own_block('counter', ['value' => $value, 'prefix' => (string)($s['number_prefix'] ?? ''), 'suffix' => (string)($s['number_suffix'] ?? '') . $percent, 'before' => $before, 'after' => $after])]);
    }

    private function google_map_module(array $s): string
    {
        $places = $this->list_setting($s['uabb_gmap_addresses'] ?? []);
        $out = [];
        foreach ($places as $place) {
            $lat = trim((string)($place['map_lattitude'] ?? ''));
            $lng = trim((string)($place['map_longitude'] ?? ''));
            if ($lat !== '' && $lng !== '') {
                $name = trim(wp_strip_all_tags((string)($place['map_name'] ?? '')));
                $out[] = $this->own_block('map', ['address' => $lat . ',' . $lng, 'title' => $name, 'height' => (int)($s['map_height'] ?? 400) ?: 400, 'zoom' => (int)($s['map_zoom'] ?? 14) ?: 14]);
                if (($place['enable_info'] ?? 'no') === 'yes') {
                    foreach ($this->text_blocks((string)($place['info_window_text'] ?? '')) as $b) {
                        $out[] = $b;
                    }
                }
            }
        }
        if (count($places) > 1) {
            $this->report['notes'][] = 'A map with several markers became one map per marker.';
        }
        return $this->join_blocks($out);
    }

    /** Flip boxes, slide boxes, iHover items and interactive banners: a front and a back. */
    private function hover_card_module(string $type, array $s): string
    {
        $plain = static fn($v): string => trim(wp_strip_all_tags((string)$v));
        $button = json_decode(wp_json_encode($s['button'] ?? []), true) ?: [];
        $photo = json_decode(wp_json_encode($s['smile_photo'] ?? []), true) ?: [];
        $attrs = [
            'imageUrl' => (string)($s['banner_image_src'] ?? $s['photo_src'] ?? $photo['photo_src'] ?? $photo['photo_url'] ?? ''),
            'frontTitle' => $plain($s['title_front'] ?? $s['banner_title'] ?? $s['title'] ?? ''),
            'frontText' => trim((string)($s['desc_front'] ?? '')),
            'backTitle' => $plain($s['title_back'] ?? ''),
            'backText' => trim((string)($s['desc_back'] ?? $s['banner_desc'] ?? $s['description'] ?? '')),
            'buttonText' => $plain($button['text'] ?? $s['cta_text'] ?? ''),
            'buttonUrl' => (string)($button['link'] ?? $s['link'] ?? $s['link_url'] ?? $s['cta_link'] ?? ''),
            'headingLevel' => (int)substr((string)($s['front_title_tag_selection'] ?? 'h3'), 1) ?: 3,
            'effect' => $type === 'flip-box' ? 'flip' : ($type === 'slide-box' ? 'slide' : 'fade'),
        ];
        if (in_array($type, ['flip-box', 'interactive-banner-1'], true) && ($s['show_button'] ?? 'no') === 'no') {
            $attrs['buttonText'] = '';
        }
        if ($type === 'slide-box') {
            $cta = (string)($s['cta_type'] ?? 'none');
            $attrs['buttonText'] = $cta === 'link' ? $plain($s['cta_text'] ?? '') : ($cta === 'button' ? $plain($button['text'] ?? '') : '');
            $attrs['buttonUrl'] = $cta === 'link' ? (string)($s['link'] ?? '') : ($cta === 'button' ? (string)($button['link'] ?? '') : '');
        }
        if ($attrs['buttonUrl'] !== '' && $attrs['buttonText'] === '') {
            $attrs['buttonText'] = __('Learn more', 'starterwp-blocks');
        }
        if ($attrs['frontTitle'] === '' && $attrs['frontText'] === '' && $attrs['backText'] === '' && $attrs['imageUrl'] === '') {
            return '';
        }
        return $this->own_block('hover-card', $attrs);
    }

    private function hotspot_module(array $s): string
    {
        $image = ($s['photo_source'] ?? 'library') === 'url' ? (string)($s['photo_url'] ?? '') : (string)($s['photo_src'] ?? '');
        $markers = [];
        foreach ($this->list_setting($s['hotspot_marker'] ?? []) as $m) {
            // Positions are stored as percentages under names that differ between versions; take the first pair found.
            $x = $y = 50.0;
            array_walk_recursive($m, static function ($v, $k) use (&$x, &$y) {
                if (is_numeric($v) && preg_match('/(^|_)(x|left)(_|$)|x_coord/i', (string)$k)) {
                    $x = (float)$v;
                } elseif (is_numeric($v) && preg_match('/(^|_)(y|top)(_|$)|y_coord/i', (string)$k)) {
                    $y = (float)$v;
                }
            });
            $markers[] = ['x' => $x, 'y' => $y, 'title' => trim(wp_strip_all_tags((string)($m['marker_text'] ?? ''))), 'text' => trim(wp_kses_post((string)($m['tooltip_content'] ?? ''))), 'url' => (string)($m['link'] ?? '')];
        }
        return $this->own_block('hotspots', ['imageUrl' => $image, 'markers' => $markers], 'imageUrl');
    }

    /** Pop-ups and off-canvas panels become a section the visitor opens: the content is on the page either way. */
    private function reveal_module(string $type, array $s): string
    {
        $kind = (string)($s['content_type'] ?? 'content');
        $inner = [];
        if ($kind === 'content') {
            $inner = $this->text_blocks((string)($s['ct_content'] ?? ''));
        } elseif ($kind === 'photo') {
            $inner[] = $this->picture(['photo' => $s['ct_photo'] ?? 0, 'photo_src' => $s['ct_photo_src'] ?? ''], 'photo');
        } elseif ($kind === 'video') {
            $inner[] = $this->media_from_source((string)($s['ct_video'] ?? $s['video_url'] ?? ''));
        } elseif (in_array($kind, ['youtube', 'vimeo', 'iframe'], true)) {
            $inner[] = $this->media_from_source((string)($s['video_url'] ?? $s['iframe_url'] ?? ''));
        } else {
            $inner[] = $this->unconverted_placeholder($type . ' (showing a ' . str_replace('_', ' ', $kind) . ')');
        }
        $inner = array_values(array_filter($inner, static fn($b) => $b !== ''));
        if (!$inner) {
            return '';
        }
        $label = trim(wp_strip_all_tags((string)($s['btn_text'] ?? $s['modal_text'] ?? $s['offcanvas_text'] ?? $s['title'] ?? ''))) ?: __('Open', 'starterwp-blocks');
        $this->report['notes'][] = 'Pop-ups and slide-in panels became sections that open in place when clicked.';
        return $this->details(esc_html($label), $inner, false);
    }

    // ================================================================================================ small helpers

    private function join_blocks(array $blocks): string
    {
        return implode("\n\n", array_values(array_filter($blocks, static fn($b) => is_string($b) && $b !== '')));
    }

    private function plain_heading(string $text, string $tag, string $align = '', string $url = '', bool $newTab = false): string
    {
        $text = $this->inline_html($text);
        if ($text === '') {
            return '';
        }
        if ($url !== '' && $url !== '#') {
            $text = '<a href="' . esc_url($url) . '"' . ($newTab ? ' target="_blank" rel="noreferrer noopener"' : '') . '>' . wp_strip_all_tags($text) . '</a>';
        }
        return $this->heading($text, (int)substr($tag, 1) ?: 3, ['color' => '', 'align' => in_array($align, ['center', 'right'], true) ? $align : '', 'fontSize' => '', 'transform' => '']);
    }

    /** @return string[] */
    private function text_blocks(string $html, string $align = ''): array
    {
        $html = trim($html);
        if ($html === '') {
            return [];
        }
        return $this->html_to_blocks(wpautop($html), ['color' => '', 'align' => in_array($align, ['center', 'right'], true) ? $align : '']);
    }

    /** An image from a module's photo settings. $key is the settings prefix ("photo" gives photo, photo_src, photo_url). */
    private function picture(array $s, string $key, string $align = ''): string
    {
        $caption = trim((string)($s['caption'] ?? ''));
        $out = $this->photo_module([
            'photo' => (int)($s[$key] ?? 0), 'photo_src' => (string)($s[$key . '_src'] ?? ''), 'photo_url' => (string)($s[$key . '_url'] ?? ''),
            'photo_source' => (string)($s[$key . '_source'] ?? $s['photo_source'] ?? 'library'), 'align' => $align !== '' ? $align : (string)($s['align'] ?? ''),
            'link_type' => !empty($s['link_url']) && ($s['link_type'] ?? 'url') !== 'lightbox' ? 'url' : (string)($s['link_type'] ?? ''),
            'link_url' => (string)($s['link_url'] ?? (($s['enable_link'] ?? '') === 'yes' ? ($s['link'] ?? '') : '')),
            'link_url_target' => (string)($s['link_target'] ?? $s['link_url_target'] ?? ''),
            'show_caption' => $caption !== '' && ($s['show_caption'] ?? '0') !== '0' ? 'below' : '0', 'caption' => $caption,
        ]);
        return $out;
    }

    /** The icon or photo of a module that offers both through image_type. */
    private function visual(array $s, string $align = 'center'): string
    {
        $kind = (string)($s['image_type'] ?? 'none');
        if ($kind === 'icon' && !empty($s['icon'])) {
            return $this->icon_block((string)$s['icon'], ['size' => (int)($s['icon_size'] ?? 40) ?: 40, 'color' => (string)($s['icon_color'] ?? ''), 'justify' => $align ?: 'left']);
        }
        if ($kind === 'photo' || $kind === 'library' || $kind === 'url') {
            return $this->picture($kind === 'url' ? ['photo_source' => 'url'] + $s : $s, 'photo', $align);
        }
        return '';
    }

    /** @param array<int,array<string,mixed>> $items */
    private function button_list(array $items, string $textKey, string $linkKey, bool $vertical, string $align): string
    {
        $buttons = [];
        foreach ($items as $item) {
            $text = trim(wp_strip_all_tags((string)($item[$textKey] ?? '')));
            if ($text === '') {
                continue;
            }
            $buttons[] = $this->button(esc_html($text), (string)($item[$linkKey] ?? ''), ($item[$linkKey . '_target'] ?? '') === '_blank', (string)($item['bg_color'] ?? ''), (string)($item['text_color'] ?? ''));
        }
        if (!$buttons) {
            return '';
        }
        $layout = ['type' => 'flex'];
        if (in_array($align, ['center', 'right'], true)) {
            $layout['justifyContent'] = $align;
        }
        if ($vertical) {
            $layout['orientation'] = 'vertical';
        }
        return $this->block('core/buttons', count($layout) > 1 ? ['layout' => $layout] : [], '<div class="wp-block-buttons">', $buttons, '</div>');
    }

    /** @param array<int,string[]> $rows cells are inline HTML */
    private function rows_table(array $rows, array $head = []): string
    {
        $rows = array_values(array_filter($rows, static fn($r) => trim(wp_strip_all_tags(implode('', $r))) !== ''));
        if (!$rows) {
            return '';
        }
        $tr = static fn(array $cells, string $tag) => '<tr>' . implode('', array_map(static fn($c) => "<$tag>$c</$tag>", $cells)) . '</tr>';
        $html = '<figure class="wp-block-table"><table class="has-fixed-layout">' . ($head ? '<thead>' . $tr($head, 'th') . '</thead>' : '')
            . '<tbody>' . implode('', array_map(static fn($r) => $tr($r, 'td'), $rows)) . '</tbody></table></figure>';
        return $this->block('core/table', [], $html);
    }

    /**
     * Core Tabs where WordPress has them, otherwise one Details block per tab.
     *
     * @param array<int,array{label:string,blocks:string[]}> $tabs
     */
    private function tabs_block(array $tabs): string
    {
        $tabs = array_values(array_filter($tabs, static fn($t) => trim($t['label']) !== '' || $t['blocks']));
        if (!$tabs) {
            return '';
        }
        if (!WP_Block_Type_Registry::get_instance()->is_registered('core/tabs')) {
            $this->report['notes'][] = 'This WordPress version has no Tabs block; tabs became collapsible sections.';
            return $this->join_blocks(array_map(fn($t, $i) => $this->details(esc_html(wp_strip_all_tags($t['label'])), $t['blocks'], $i === 0), $tabs, array_keys($tabs)));
        }
        $panels = [];
        foreach ($tabs as $tab) {
            $panels[] = $this->block('core/tab-panel', ['label' => wp_strip_all_tags($tab['label'])], '<section role="tabpanel" tabindex="0" class="wp-block-tab-panel">', $tab['blocks'] ?: [$this->paragraph('', [])], '</section>');
        }
        return $this->block('core/tabs', [], '<div class="wp-block-tabs">', [
            $this->block('core/tab-list', [], '<div role="tablist" class="wp-block-tab-list">' . implode('', array_map(static fn($t) => '<button type="button" role="tab">' . esc_html(wp_strip_all_tags($t['label'])) . '</button>', $tabs)) . '</div>'),
            $this->block('core/tab-panels', [], '<div class="wp-block-tab-panels">', $panels, '</div>'),
        ], '</div>');
    }

    /** A title, text, picture and call to action stacked: the shape of info boxes, banners and calls to action. */
    private function card(array $c): string
    {
        $align = in_array($c['align'] ?? '', ['center', 'right'], true) ? (string)$c['align'] : '';
        $out = [];
        if (!empty($c['visual'])) {
            $out[] = $this->visual((array)$c['visual'], $align ?: 'left');
        }
        if (trim((string)($c['prefix'] ?? '')) !== '') {
            $out[] = $this->paragraph($this->inline_html((string)$c['prefix']), ['align' => $align]);
        }
        $out[] = $this->plain_heading((string)($c['title'] ?? ''), (string)($c['title_tag'] ?? 'h3'), $align);
        if (trim((string)($c['subtitle'] ?? '')) !== '') {
            $out[] = $this->paragraph($this->inline_html((string)$c['subtitle']), ['align' => $align]);
        }
        foreach ($this->text_blocks((string)($c['text'] ?? ''), $align) as $b) {
            $out[] = $b;
        }
        $url = (string)($c['url'] ?? '');
        $cta = (string)($c['cta'] ?? 'none');
        if ($cta === 'button') {
            $out[] = $this->button_list([['t' => $c['button_text'] ?? '', 'l' => $url, 'l_target' => !empty($c['new_tab']) ? '_blank' : '']], 't', 'l', false, $align);
        } elseif ($cta === 'link' && trim((string)($c['link_text'] ?? '')) !== '') {
            $out[] = $this->paragraph('<a href="' . esc_url($url) . '"' . (!empty($c['new_tab']) ? ' target="_blank" rel="noreferrer noopener"' : '') . '>' . esc_html(wp_strip_all_tags((string)$c['link_text'])) . '</a>', ['align' => $align]);
        } elseif ($cta === 'module' && $url !== '') {
            $this->report['notes'][] = 'A box that was one big link is no longer clickable as a whole; link its heading or add a button.';
        }
        return $this->join_blocks($out);
    }

    // ================================================================================================ modules

    /** Beaver Builder "Box": a container whose children are other modules. */
    private function box_module(array $s): string
    {
        $inner = [];
        foreach ($this->tree[$this->nodeId] ?? [] as $child) {
            if (($child['type'] ?? '') === 'module') {
                $block = $this->module($child);
                if ($block !== '') {
                    $inner[] = $block;
                }
            }
        }
        if (!$inner) {
            return '';
        }
        $kind = (string)($s['layout'] ?? 'flex');
        if ($kind === 'grid') {
            $tracks = json_decode(wp_json_encode($s['grid_tracks'] ?? []), true);
            $layout = ['type' => 'grid', 'columnCount' => max(1, min(6, count((array)($tracks['columns'] ?? [])) ?: 2))];
        } elseif ($kind === 'z_stack') {
            $this->report['notes'][] = 'A layered (stacked) box became a normal group; its items are no longer on top of each other.';
            $layout = ['type' => 'default'];
        } else {
            $vertical = strpos((string)($s['flex_direction'] ?? 'column'), 'column') === 0;
            $layout = $vertical ? ['type' => 'flex', 'orientation' => 'vertical'] : ['type' => 'flex', 'flexWrap' => 'wrap'];
        }
        return $this->group(['layout' => $layout], [], [], [], $inner);
    }

    private function audio_module(array $s): string
    {
        $url = '';
        if (($s['audio_type'] ?? 'media_library') === 'link') {
            $url = trim((string)($s['link'] ?? ''));
        } else {
            $ids = $s['audios'] ?? [];
            $ids = is_array($ids) ? $ids : (json_decode((string)$ids, true) ?: explode(',', (string)$ids));
            $id = (int)(array_values(array_filter(array_map('intval', (array)$ids)))[0] ?? 0);
            $url = $id ? (string)wp_get_attachment_url($id) : '';
            if (count((array)$ids) > 1) {
                $this->report['notes'][] = 'An audio playlist became a single player with its first track.';
            }
        }
        if ($url === '') {
            return '';
        }
        if (!preg_match('/\.(mp3|m4a|ogg|oga|wav|flac|aac)(\?.*)?$/i', $url)) {
            return $this->media_from_source($url);
        }
        return $this->block('core/audio', [], '<figure class="wp-block-audio"><audio controls src="' . esc_url($url) . '"></audio></figure>');
    }

    private function marketing_button_module(array $s): string
    {
        $title = esc_html(trim(wp_strip_all_tags((string)($s['title'] ?? ''))));
        $sub = esc_html(trim(wp_strip_all_tags((string)($s['sub_title'] ?? ''))));
        if ($title === '' && $sub === '') {
            return '';
        }
        $button = $this->button($title . ($title !== '' && $sub !== '' ? '<br>' : '') . $sub, (string)($s['link'] ?? ''), ($s['link_target'] ?? '') === '_blank', (string)($s['bg_color'] ?? ''), (string)($s['text_color'] ?? ''));
        return $this->block('core/buttons', [], '<div class="wp-block-buttons">', [$button], '</div>');
    }

    private function dual_button_module(array $s): string
    {
        $out = $this->button_list([
            ['t' => $s['button_one_title'] ?? '', 'l' => $s['button_one_link'] ?? '', 'l_target' => $s['button_one_link_target'] ?? ''],
            ['t' => $s['button_two_title'] ?? '', 'l' => $s['button_two_link'] ?? '', 'l_target' => $s['button_two_link_target'] ?? ''],
        ], 't', 'l', ($s['dual_button_type'] ?? '') === 'vertical', (string)($s['dual_button_align'] ?? 'center'));
        if ($out !== '' && trim((string)($s['divider_text'] ?? '')) !== '' && ($s['divider_options'] ?? 'text') === 'text') {
            $this->report['notes'][] = 'The divider between two buttons ("or") was not carried over.';
        }
        return $out;
    }

    private function creative_link_module(array $s): string
    {
        $items = [];
        foreach ($this->list_setting($s['screens'] ?? []) as $item) {
            $title = esc_html(trim(wp_strip_all_tags((string)($item['title'] ?? ''))));
            if ($title !== '') {
                $url = (string)($item['link'] ?? '');
                $items[] = $url !== '' ? '<a href="' . esc_url($url) . '"' . (($item['target'] ?? $item['link_target'] ?? '') === '_blank' ? ' target="_blank" rel="noreferrer noopener"' : '') . '>' . $title . '</a>' : $title;
            }
        }
        return $this->list_items_block($items);
    }

    private function uabb_heading_module(array $s): string
    {
        $align = (string)($s['alignment'] ?? '');
        $out = [$this->plain_heading((string)($s['heading'] ?? ''), (string)($s['tag'] ?? 'h2'), $align, (string)($s['link'] ?? ''), ($s['link_target'] ?? '') === '_blank')];
        $separator = (string)($s['separator_style'] ?? 'none');
        if ($separator === 'line_text' && trim((string)($s['text_inline'] ?? '')) !== '') {
            $out[] = $this->paragraph($this->inline_html((string)$s['text_inline']), ['align' => $align]);
        } elseif ($separator === 'line_icon' && !empty($s['icon'])) {
            $out[] = $this->icon_block((string)$s['icon'], ['size' => 30, 'color' => (string)($s['separator_icon_color'] ?? ''), 'justify' => $align ?: 'left']);
        } elseif ($separator === 'line_image') {
            $out[] = $this->picture($s, 'photo', $align);
        }
        if (($s['description_option'] ?? 'yes') !== 'no') {
            foreach ($this->text_blocks((string)($s['description'] ?? ''), $align) as $b) {
                $out[] = $b;
            }
        }
        return $this->join_blocks($out);
    }

    private function dual_heading_module(array $s): string
    {
        $part = static function (string $text, string $url, string $colour): string {
            $text = esc_html(trim(wp_strip_all_tags($text)));
            if ($text === '') {
                return '';
            }
            if ($colour !== '') {
                $text = '<mark style="background-color:rgba(0, 0, 0, 0);color:' . esc_attr($colour) . '" class="has-inline-color">' . $text . '</mark>';
            }
            return $url !== '' ? '<a href="' . esc_url($url) . '">' . $text . '</a>' : $text;
        };
        $second = $this->hex((string)($s['second_heading_color'] ?? ''));
        $text = implode(' ', array_filter([
            $part((string)($s['first_heading_text'] ?? ''), (string)($s['first_heading_link'] ?? ''), ''),
            $part((string)($s['second_heading_text'] ?? ''), (string)($s['second_heading_link'] ?? ''), strpos($second, '#') === 0 ? $second : ''),
            $part((string)($s['after_heading_text'] ?? ''), '', ''),
        ], static fn($p) => $p !== ''));
        if ($text === '') {
            return '';
        }
        $align = (string)($s['dual_color_alignment'] ?? '');
        return $this->heading($text, (int)substr((string)($s['dual_tag_selection'] ?? 'h3'), 1) ?: 3, ['color' => (string)($s['first_heading_color'] ?? ''), 'align' => in_array($align, ['center', 'right'], true) ? $align : '', 'fontSize' => '', 'transform' => '']);
    }

    private function devices_module(array $s): string
    {
        $this->report['notes'][] = 'Device mockups became the plain image or video, without the device frame.';
        switch ((string)($s['media_type'] ?? 'image')) {
            case 'video':
                foreach (['youtube_url', 'vimeo_url', 'wistia_url', 'mp4_video_url', 'webm_video_url', 'm4v_video_url', 'ogg_video_url'] as $key) {
                    if (!empty($s[$key]) && is_string($s[$key])) {
                        return $this->media_from_source($s[$key]);
                    }
                }
                return '';
            case 'slider':
                return $this->gallery_module(['photos' => $s['photos'] ?? [], 'photo_columns' => 3]);
            case 'iframe':
                return !empty($s['iframe_url']) ? $this->media_from_source((string)$s['iframe_url']) : '';
        }
        return $this->picture(['photo' => $s['image'] ?? 0, 'photo_src' => $s['image_src'] ?? ''], 'photo', 'center');
    }

    private function advanced_icon_module(array $s): string
    {
        $inner = [];
        foreach ($this->list_setting($s['icons'] ?? []) as $item) {
            if (($item['image_type'] ?? 'icon') === 'photo') {
                $inner[] = $this->picture(['link_url' => $item['link'] ?? '', 'link_type' => 'url'] + $item, 'photo');
            } elseif (!empty($item['icon'])) {
                $inner[] = $this->icon_block((string)$item['icon'], ['size' => (int)($s['size'] ?? 40) ?: 40, 'color' => (string)($item['icocolor'] ?? $s['color'] ?? ''), 'url' => (string)($item['link'] ?? ''), 'newTab' => ($item['link_target'] ?? '') === '_blank']);
            }
        }
        $inner = array_values(array_filter($inner, static fn($b) => $b !== ''));
        if (!$inner) {
            return '';
        }
        $justify = ['center' => 'center', 'right' => 'right'][$s['align'] ?? ''] ?? '';
        $layout = ['type' => 'flex', 'flexWrap' => 'wrap'] + ($justify ? ['justifyContent' => $justify] : []);
        return $this->group(['layout' => $layout], [], [], [], $inner);
    }

    private function team_module(array $s): string
    {
        $align = (string)($s['text_alignment'] ?? 'center');
        $out = [$this->picture($s, 'photo', $align)];
        $out[] = $this->plain_heading((string)($s['name'] ?? ''), (string)($s['tag_selection'] ?? 'h3'), $align, ($s['enable_custom_link'] ?? 'no') === 'yes' ? (string)($s['custom_link'] ?? '') : '');
        if (($s['designtion_option'] ?? 'yes') !== 'no' && trim((string)($s['designation'] ?? '')) !== '') {
            $out[] = $this->paragraph($this->inline_html((string)$s['designation']), ['align' => $align]);
        }
        if (($s['description_option'] ?? 'yes') !== 'no') {
            foreach ($this->text_blocks((string)($s['description'] ?? ''), $align) as $b) {
                $out[] = $b;
            }
        }
        if (($s['enable_social_icons'] ?? 'no') === 'yes' && !empty($s['icons'])) {
            $out[] = $this->icon_group_module(['icons' => $s['icons'], 'align' => $align, 'size' => 24]);
        }
        return $this->join_blocks($out);
    }

    private function bb_testimonials_module(array $s): string
    {
        $quotes = [];
        foreach ($this->list_setting($s['testimonials'] ?? []) as $item) {
            $inner = $this->text_blocks((string)($item['testimonial'] ?? ''));
            if ($inner) {
                $quotes[] = $this->block('core/quote', [], '<blockquote class="wp-block-quote">', $inner, '</blockquote>');
            }
        }
        // The module is a slider: dots in its "wide" layout, arrows in its "compact" one.
        $compact = ($s['layout'] ?? 'wide') === 'compact';
        return $this->join_blocks([$this->plain_heading((string)($s['heading'] ?? ''), 'h3'), $this->carousel($quotes, [
            'label' => 'Testimonials',
            'effect' => ($s['transition'] ?? 'slide') === 'fade' ? 'fade' : 'slide',
            'autoplay' => !in_array($s['auto_play'] ?? '1', ['0', 0, 'false', false, ''], true),
            'seconds' => (float)(trim((string)($s['pause'] ?? '')) ?: 4),
            'moveSeconds' => (float)(trim((string)($s['speed'] ?? '')) ?: 0.5),
            'dots' => !$compact && !in_array($s['dots'] ?? '1', ['0', 0, ''], true),
            'arrows' => $compact && !in_array($s['arrows'] ?? '1', ['0', 0, ''], true),
        ])]);
    }

    /** Beaver Builder "Pricing Table" and Ultimate Addons "Pricing Box": one column per plan. */
    private function pricing_module(array $s): string
    {
        $columns = [];
        foreach ($this->list_setting($s['pricing_columns'] ?? []) as $c) {
            $inner = [];
            $badge = trim((string)($c['featured_text'] ?? (($c['show_ribbon'] ?? 'no') === 'yes' ? ($c['ribbon_text'] ?? '') : ($c['ribbon_title'] ?? ''))));
            if ($badge !== '') {
                $inner[] = $this->paragraph('<strong>' . esc_html(wp_strip_all_tags($badge)) . '</strong>', ['align' => 'center']);
            }
            $inner[] = $this->plain_heading((string)($c['title'] ?? ''), (string)($c['featured_tag_selection'] ?? 'h3'), 'center');
            $price = trim(wp_strip_all_tags((string)($c['price'] ?? '')));
            $was = trim(wp_strip_all_tags((string)($c['original_price'] ?? '')));
            $per = trim(wp_strip_all_tags((string)($c['duration'] ?? '')));
            if ($price !== '' || $per !== '') {
                $inner[] = $this->paragraph(($was !== '' ? '<s>' . esc_html($was) . '</s> ' : '') . '<strong>' . esc_html($price) . '</strong>' . ($per !== '' ? ' ' . esc_html($per) : ''), ['align' => 'center']);
            }
            $second = trim(wp_strip_all_tags((string)($c['price_option_2'] ?? '')));
            if ($second !== '' && ($s['dual_billing'] ?? 'no') === 'yes') {
                $inner[] = $this->paragraph(esc_html($second), ['align' => 'center']);
            }
            $features = [];
            foreach ((array)($c['extended_features'] ?? []) as $f) {
                $f = json_decode(wp_json_encode($f), true);
                $features[] = is_array($f) ? (string)($f['description'] ?? '') : (string)$f;
            }
            if (!$features) {
                $raw = $c['features'] ?? [];
                $features = is_array($raw) ? array_map('strval', $raw) : (preg_split('#<br\s*/?>|</p>|</li>|\r?\n#i', (string)$raw) ?: []);
            }
            $inner[] = $this->list_items_block(array_map(fn($f) => $this->inline_html((string)$f), $features));
            if (($c['show_button'] ?? 'yes') !== 'no') {
                $inner[] = $this->button_list([['t' => $c['button_text'] ?? $c['btn_text'] ?? '', 'l' => $c['button_url'] ?? $c['btn_link'] ?? '', 'l_target' => $c['button_url_target'] ?? $c['btn_link_target'] ?? '']], 't', 'l', false, 'center');
            }
            $inner = array_values(array_filter($inner, static fn($b) => $b !== ''));
            if ($inner) {
                $columns[] = $this->block('core/column', [], '<div class="wp-block-column">', $inner, '</div>');
            }
        }
        if (!$columns) {
            return '';
        }
        if (!empty($s['legend_column']) && trim(wp_strip_all_tags(wp_json_encode($s['legend_column']))) !== '{}' && ($s['add_legend'] ?? 'no') === 'yes') {
            $this->report['notes'][] = 'The legend column of a pricing box was not carried over.';
        }
        return count($columns) === 1 ? $this->group(['layout' => ['type' => 'constrained']], [], [], [], [preg_replace('#^<!-- wp:column -->\s*<div class="wp-block-column">|</div>\s*<!-- /wp:column -->$#', '', $columns[0])]) : $this->block('core/columns', [], '<div class="wp-block-columns">', $columns, '</div>');
    }

    private function price_list_module(array $s): string
    {
        $rows = [];
        foreach ($this->list_setting($s['add_price_list_item'] ?? []) as $item) {
            $title = esc_html(trim(wp_strip_all_tags((string)($item['price_list_item_title'] ?? ''))));
            $url = (string)($item['price_list_item_url'] ?? '');
            $desc = trim(wp_strip_all_tags((string)($item['price_list_item_description'] ?? '')));
            $was = trim(wp_strip_all_tags((string)($item['original_price'] ?? '')));
            $rows[] = [
                '<strong>' . ($url !== '' ? '<a href="' . esc_url($url) . '">' . $title . '</a>' : $title) . '</strong>' . ($desc !== '' ? '<br>' . esc_html($desc) : ''),
                ($was !== '' ? '<s>' . esc_html($was) . '</s> ' : '') . esc_html(trim(wp_strip_all_tags((string)($item['price'] ?? '')))),
            ];
        }
        return $this->rows_table($rows);
    }

    private function advanced_tabs_module(array $s): string
    {
        $tabs = [];
        foreach ($this->list_setting($s['items'] ?? []) as $item) {
            $kind = (string)($item['content_type'] ?? 'content');
            $blocks = [];
            if ($kind === 'photo') {
                $blocks[] = $this->picture(['photo' => $item['ct_photo'] ?? 0, 'photo_src' => $item['ct_photo_src'] ?? ''], 'photo');
            } elseif ($kind === 'video') {
                $blocks[] = $this->media_from_source((string)($item['ct_video'] ?? ''));
            } elseif ($kind === 'content') {
                $blocks = $this->text_blocks((string)($item['ct_content'] ?? ''));
            } else {
                $blocks[] = $this->unconverted_placeholder('advanced-tabs (tab showing a saved ' . str_replace('saved_', '', $kind) . ')');
            }
            if (trim((string)($item['description'] ?? '')) !== '') {
                array_unshift($blocks, $this->paragraph($this->inline_html((string)$item['description']), []));
            }
            $tabs[] = ['label' => (string)($item['label'] ?? ''), 'blocks' => array_values(array_filter($blocks, static fn($b) => $b !== ''))];
        }
        return $this->tabs_block($tabs);
    }

    private function how_to_module(array $s): string
    {
        $out = [$this->plain_heading((string)($s['uabb_how_to_title'] ?? ''), (string)($s['title_tag'] ?? 'h2'))];
        foreach ($this->text_blocks((string)($s['description'] ?? '')) as $b) {
            $out[] = $b;
        }
        $out[] = $this->picture(['photo' => $s['image'] ?? 0, 'photo_src' => $s['image_src'] ?? ''], 'photo');
        if (($s['show_advanced'] ?? 'no') === 'yes') {
            $facts = [];
            if (trim((string)($s['total_time'] ?? '')) !== '') {
                $facts[] = esc_html(trim((string)($s['total_time_text'] ?? '') . ' ' . $s['total_time'] . ' ' . ($s['time_unit'] ?? '')));
            }
            if (trim((string)($s['estimated_cost'] ?? '')) !== '') {
                $facts[] = esc_html(trim((string)($s['estimated_cost_text'] ?? '') . ' ' . ($s['currency_iso_code'] ?? '') . ' ' . $s['estimated_cost']));
            }
            $out[] = $this->list_items_block($facts);
            foreach ([['supply_title', 'uabb_supply', 'supply_title_tag'], ['tool_title', 'uabb_tool', 'tool_title_tag']] as [$titleKey, $listKey, $tagKey]) {
                $values = array_filter(array_map(static fn($v) => esc_html(trim(wp_strip_all_tags((string)$v))), (array)($s[$listKey] ?? [])), static fn($v) => $v !== '');
                if ($values) {
                    $out[] = $this->plain_heading((string)($s[$titleKey] ?? ''), (string)($s[$tagKey] ?? 'h3'));
                    $out[] = $this->list_items_block(array_values($values));
                }
            }
        }
        $out[] = $this->plain_heading((string)($s['step_section_title'] ?? ''), (string)($s['step_title_tag'] ?? 'h3'));
        foreach ($this->list_setting($s['step_data'] ?? []) as $step) {
            $out[] = $this->plain_heading((string)($step['step_title'] ?? ''), 'h4', '', (string)($step['step_link'] ?? ''));
            foreach ($this->text_blocks((string)($step['step_description'] ?? '')) as $b) {
                $out[] = $b;
            }
            $out[] = $this->picture(['photo' => $step['step_image'] ?? 0, 'photo_src' => $step['step_image_src'] ?? ''], 'photo');
        }
        $this->report['notes'][] = 'How-to steps were converted without their search-engine (schema) markup.';
        return $this->join_blocks($out);
    }

    private function timeline_module(array $s): string
    {
        if (($s['content_type'] ?? 'custom') === 'posts') {
            $this->report['notes'][] = 'A timeline of posts became a Query Loop.';
            return $this->posts_module($s + ['layout' => 'feed'], 'post-grid');
        }
        $out = [];
        foreach ($this->list_setting($s['items'] ?? []) as $item) {
            $label = ($item['card_label_type'] ?? 'date') === 'text' ? (string)($item['label_text'] ?? '') : (string)($item['date'] ?? '');
            if (trim($label) !== '') {
                $out[] = $this->paragraph('<strong>' . esc_html(wp_strip_all_tags($label)) . '</strong>', []);
            }
            $out[] = $this->plain_heading((string)($item['heading'] ?? ''), (string)($item['heading_tag_single'] ?? 'h3'), '', (string)($item['link'] ?? ''));
            foreach ($this->text_blocks((string)($item['description'] ?? '')) as $b) {
                $out[] = $b;
            }
        }
        if ($out) {
            $this->report['notes'][] = 'A timeline became headings and text in order, without the connecting line.';
        }
        return $this->join_blocks($out);
    }

    private function video_gallery_module(array $s): string
    {
        $out = [];
        foreach ($this->list_setting($s['form_gallery'] ?? []) as $item) {
            $kind = (string)($item['video_type'] ?? 'youtube');
            $url = $kind === 'hosted' ? (string)($item['video_url'] ?? '') : (string)($item[$kind . '_link'] ?? '');
            if ($url === '' && $kind === 'hosted' && !empty($item['video'])) {
                $url = (string)wp_get_attachment_url((int)$item['video']);
            }
            $block = $this->media_from_source($url);
            if ($block !== '') {
                if (trim((string)($item['title'] ?? '')) !== '') {
                    $out[] = $this->plain_heading((string)$item['title'], 'h4');
                }
                $out[] = $block;
            }
        }
        if ($out) {
            $this->report['notes'][] = 'A video gallery became the videos one after another, without the filter or lightbox.';
        }
        return $this->join_blocks($out);
    }

    private function search_module(array $s): string
    {
        $button = trim(wp_strip_all_tags((string)($s['btn_text'] ?? ''))) ?: __('Search', 'starterwp-blocks');
        $attrs = ['label' => __('Search', 'starterwp-blocks'), 'showLabel' => false, 'buttonText' => $button];
        if (trim((string)($s['placeholder'] ?? '')) !== '') {
            $attrs['placeholder'] = wp_strip_all_tags((string)$s['placeholder']);
        }
        if (($s['enable_ajax'] ?? 'no') === 'yes' || ($s['result'] ?? '') === 'ajax') {
            $this->report['notes'][] = 'A live (as-you-type) search became a standard search form.';
        }
        return $this->block('core/search', $attrs, '', [], '', true);
    }
}
