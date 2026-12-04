<?php
/**
 * Beaver Themer: post and archive modules, field connections, and layouts as block templates.
 */

defined('ABSPATH') || exit;

trait SWP_BB_Themer
{
    /** Returns block markup for a Themer module, or null when there is no handler for this module type here. */
    private function themer_module(string $type, array $s): ?string
    {
        $dyn = fn(string $name, array $attrs = []) => $this->block($name, $attrs, '', [], '', true);
        switch ($type) {
            case 'fl-post-title':
                return $dyn('core/post-title', ['level' => (int)substr((string)($s['tag'] ?? 'h1'), 1) ?: 1]);
            case 'fl-featured-image':
                return $dyn('core/post-featured-image', ($s['link'] ?? '') === 'url' || ($s['link_type'] ?? '') === 'post' ? ['isLink' => true] : []);
            case 'fl-post-info':
                $parts = [];
                if (($s['show_date'] ?? '1') !== '0') {
                    $parts[] = $dyn('core/post-date');
                }
                if (($s['show_author'] ?? '1') !== '0') {
                    $parts[] = $dyn('core/post-author-name');
                }
                if (($s['show_terms'] ?? '1') !== '0') {
                    $parts[] = $dyn('core/post-terms', ['term' => 'category']);
                }
                return $parts ? $this->group(['layout' => ['type' => 'flex', 'flexWrap' => 'wrap']], [], [], [], $parts) : '';
            case 'fl-post-navigation':
                return $this->group(['layout' => ['type' => 'flex', 'flexWrap' => 'nowrap', 'justifyContent' => 'space-between']], [], [], [], [
                    $dyn('core/post-navigation-link', ['type' => 'previous', 'showTitle' => true]), $dyn('core/post-navigation-link', ['showTitle' => true]),
                ]);
            case 'fl-comments':
                return $dyn('core/comments', ['legacy' => true]);
            case 'fl-author-bio':
                return $this->group(['layout' => ['type' => 'constrained']], [], [], [], [$dyn('core/post-author-name'), $dyn('core/post-author-biography')]);
            case 'fl-archive-title':
                return $dyn('core/query-title', ['type' => 'archive', 'level' => (int)substr((string)($s['tag'] ?? 'h1'), 1) ?: 1]);
            case 'fl-archive-description':
                return $dyn('core/term-description');
            case 'fl-post-list':
            case 'fl-post-columns':
            case 'fl-post-masonry':
            case 'loop':
                return $this->posts_module(['data_source' => 'main_query', 'layout' => $type === 'fl-post-list' ? 'feed' : 'grid', 'pagination' => 'numbers'] + $s, 'post-grid');
        }
        return null;
    }

    /**
     * A module whose content comes from a Themer field connection. Returns the matching dynamic block, a placeholder
     * for connections with no block equivalent, or null when the module has no connected content.
     */
    private function connected(string $type, array $s): ?string
    {
        $field = ['heading' => 'heading', 'photo' => 'photo', 'rich-text' => 'text', 'uabb-heading' => 'heading', 'button' => 'link'][$type] ?? '';
        $connection = $field !== '' ? ($s['connections'][$field] ?? null) : null;
        $key = is_array($connection) && !empty($connection['property']) ? ($connection['object'] ?? '') . ':' . $connection['property'] : '';
        // The same data typed as a shortcode: a heading that is only "[wpbb archive:title]".
        if ($key === '' && $field !== '' && $type !== 'photo' && preg_match('/^\s*(?:<p>)?\s*\[wpbb ([a-z_]+:[a-z_]+)[^\]]*\]\s*(?:<\/p>)?\s*$/', (string)($s[$field] ?? ''), $m)) {
            $key = $m[1];
        }
        if ($key === '' || $type === 'button') {
            return null;
        }
        $level = (int)substr((string)($s['tag'] ?? 'h2'), 1) ?: 2;
        $dyn = fn(string $name, array $attrs = []) => $this->block($name, $attrs, '', [], '', true);
        switch ($key) {
            case 'post:title':
                return $dyn('core/post-title', ['level' => $level] + (!empty($s['link']) || !empty($s['connections']['link']) ? ['isLink' => true] : []));
            case 'archive:title':
                return $dyn('core/query-title', ['type' => 'archive', 'level' => $level]);
            case 'archive:description':
                return $dyn('core/term-description');
            case 'site:title':
                return $dyn('core/site-title', ['level' => $type === 'rich-text' ? 0 : $level]);
            case 'site:description':
                return $dyn('core/site-tagline');
            case 'post:featured_image_url':
            case 'post:featured_image':
                return $dyn('core/post-featured-image');
            case 'post:content':
                return $dyn('core/post-content', ['layout' => ['type' => 'constrained']]);
            case 'post:excerpt':
                return $dyn('core/post-excerpt');
            case 'post:date':
                return $dyn('core/post-date');
            case 'post:author_name':
                return $dyn('core/post-author-name');
            case 'post:terms_list':
                return $dyn('core/post-terms', ['term' => 'category']);
        }
        return $this->unconverted_placeholder('field connection ' . $key . ' (in a ' . $type . ' module)');
    }

    /**
     * The block template a Themer layout corresponds to.
     *
     * @return array{slug:string,title:string,note:string}
     */
    public static function themer_template_target(int $layout_id): array
    {
        $layout = get_post($layout_id);
        $locations = array_values(array_filter(array_map('strval', (array)get_post_meta($layout_id, '_fl_theme_builder_locations', true))));
        $custom = ['slug' => 'swp-' . sanitize_title($layout && $layout->post_title !== '' ? $layout->post_title : 'layout-' . $layout_id), 'title' => $layout ? $layout->post_title : '', 'note' => ''];
        $first = $locations[0] ?? '';
        $p = explode(':', $first);
        $slug = '';
        if ($first === 'general:search') {
            $slug = 'search';
        } elseif ($first === 'general:404') {
            $slug = '404';
        } elseif ($first === 'general:archive') {
            $slug = 'archive';
        } elseif ($first === 'general:single') {
            $slug = 'singular';
        } elseif ($p[0] === 'archive' && count($p) === 2) {
            $slug = $p[1] === 'post' ? 'home' : 'archive-' . $p[1];
        } elseif ($p[0] === 'post' && count($p) === 2) {
            $slug = $p[1] === 'page' ? 'page' : 'single-' . $p[1];
        } elseif ($p[0] === 'taxonomy' && count($p) <= 3) {
            $base = ['category' => 'category', 'post_tag' => 'tag'][$p[1] ?? ''] ?? 'taxonomy-' . ($p[1] ?? '');
            $term = isset($p[2]) ? get_term((int)$p[2], $p[1]) : null;
            $slug = $term && !is_wp_error($term) ? $base . '-' . $term->slug : (isset($p[2]) ? '' : $base);
        }
        if ($slug === '') {
            // WordPress has no template name for rules such as "posts in category X": make a template to pick per post.
            $custom['note'] = sprintf('Its Themer rule (%s) has no matching template name in WordPress. It was saved as the custom template "%s"; assign it where it should apply.', implode(', ', $locations) ?: 'none', $custom['title']);
            return $custom;
        }
        $note = count($locations) > 1 ? 'Only its first Themer location was used: ' . $first . '. Others: ' . implode(', ', array_slice($locations, 1)) . '.' : '';
        return ['slug' => $slug, 'title' => $layout ? $layout->post_title : $slug, 'note' => $note];
    }

    /** Converts a Themer singular, archive, search or 404 layout into a block template of the active theme. */
    public function apply_themer_template(int $layout_id, ?string $slug = null): array
    {
        if (!function_exists('wp_is_block_theme') || !wp_is_block_theme()) {
            return ['ok' => false, 'error' => 'Activate the block theme first: templates belong to the active theme.'];
        }
        $target = self::themer_template_target($layout_id);
        if ($slug !== null && $slug !== '') {
            $target['slug'] = sanitize_title($slug);
            $target['note'] = '';
        }
        $result = $this->convert_post($layout_id, 'themer');
        if (trim($result['markup']) === '') {
            return ['ok' => false, 'error' => 'The layout produced no content.'] + $result;
        }
        $part = fn(string $area) => $this->block('core/template-part', ['slug' => $area, 'area' => $area, 'tagName' => $area], '', [], '', true);
        $content = $part('header') . "\n\n"
            . $this->block('core/group', ['tagName' => 'main', 'layout' => ['type' => 'constrained']], '<main class="wp-block-group">', [$result['markup']], '</main>')
            . "\n\n" . $part('footer');
        $theme = get_stylesheet();
        $existing = get_posts(['post_type' => 'wp_template', 'name' => $target['slug'], 'post_status' => ['publish', 'draft'], 'numberposts' => 1,
            'tax_query' => [['taxonomy' => 'wp_theme', 'field' => 'name', 'terms' => $theme]]]); // phpcs:ignore WordPress.DB.SlowDBQuery
        $postarr = ['post_type' => 'wp_template', 'post_name' => $target['slug'], 'post_title' => $target['title'] ?: $target['slug'], 'post_status' => 'publish', 'post_content' => $content];
        if ($existing) {
            $postarr['ID'] = $existing[0]->ID;
        }
        $id = wp_insert_post(wp_slash($postarr), true);
        if (is_wp_error($id)) {
            return ['ok' => false, 'error' => $id->get_error_message()] + $result;
        }
        wp_set_post_terms($id, [$theme], 'wp_theme');
        update_post_meta($layout_id, '_swp_bb_template', $id);
        if ($target['note'] !== '') {
            $result['report']['notes'][] = $target['note'];
        }
        return ['ok' => true, 'id' => $id, 'slug' => $target['slug']] + $result;
    }
}
