<?php
/**
 * Portable content: block content as structured data that does not need WordPress to read.
 *
 * WordPress keeps much of a block's data only inside its saved HTML, and renders some blocks only on request.
 * This class resolves a post into a tree of blocks with every attribute filled in, plus rendered HTML and a
 * Markdown copy, and can write a whole site as files. The same data is meant to feed a headless front end
 * (over an API) and a site that has left WordPress (from the files).
 *
 * The format is described in docs/portable-format.md. Change FORMAT when a change would break a reader.
 */

defined('ABSPATH') || exit;

final class SWP_Portable
{
    public const FORMAT = 1;

    /** Blocks whose job is behaviour, which no export can carry. Block name => what a new platform must replace. */
    private const BEHAVIOUR = [
        'core/search' => 'search',
        'core/loginout' => 'login',
        'core/comments' => 'comments',
        'core/post-comments-form' => 'comments',
        'core/latest-comments' => 'comments',
        'core/calendar' => 'archive-calendar',
        'core/rss' => 'remote-feed',
        'gravityforms/form' => 'form',
        'wpforms/form-selector' => 'form',
        'contact-form-7/contact-form-selector' => 'form',
    ];

    /** Shortcodes that are forms. Others are reported as plain "shortcode". */
    private const FORM_SHORTCODES = ['gravityform', 'gravityforms', 'wpforms', 'contact-form-7', 'formidable', 'ninja_form', 'fluentform'];

    /** @var array<string,array> media found while resolving, keyed by URL */
    private array $media = [];
    /** @var array<string,int> flag => count, for the entry being resolved */
    private array $flags = [];
    /** @var int[] synced patterns being expanded, to stop loops */
    private array $refStack = [];

    // ================================================================================================ one entry

    /**
     * A post, page or other public content item as portable data.
     *
     * @return array<string,mixed>
     */
    public function entry(WP_Post $post): array
    {
        $this->flags = [];
        $previous = $GLOBALS['post'] ?? null;
        $GLOBALS['post'] = $post; // phpcs:ignore WordPress.WP.GlobalVariablesOverride -- blocks read the current post
        setup_postdata($post);

        $blocks = $this->blocks((string)$post->post_content);
        $html = (string)apply_filters('the_content', $post->post_content); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals

        $GLOBALS['post'] = $previous; // phpcs:ignore WordPress.WP.GlobalVariablesOverride
        if ($previous instanceof WP_Post) {
            setup_postdata($previous);
        } else {
            wp_reset_postdata();
        }

        $terms = [];
        foreach (get_object_taxonomies($post->post_type, 'objects') as $taxonomy) {
            if (!$taxonomy->public) {
                continue;
            }
            $list = get_the_terms($post, $taxonomy->name);
            if ($list && !is_wp_error($list)) {
                $terms[$taxonomy->name] = array_map(static fn($t) => ['slug' => $t->slug, 'name' => $t->name], array_values($list));
            }
        }
        $thumb = (int)get_post_thumbnail_id($post);
        $author = get_userdata((int)$post->post_author);
        $parent = $post->post_parent ? get_post($post->post_parent) : null;

        return [
            'format' => self::FORMAT,
            'id' => $post->ID,
            'type' => $post->post_type,
            'slug' => $post->post_name,
            'path' => self::path((string)get_permalink($post)),
            'url' => (string)get_permalink($post),
            'title' => html_entity_decode(wp_strip_all_tags(get_the_title($post)), ENT_QUOTES | ENT_HTML5, 'UTF-8'),
            'excerpt' => $post->post_excerpt !== '' ? wp_strip_all_tags($post->post_excerpt) : '',
            'date' => mysql2date('c', $post->post_date_gmt . ' +0000', false),
            'modified' => mysql2date('c', $post->post_modified_gmt . ' +0000', false),
            'author' => $author ? $author->display_name : '',
            'parent' => $parent ? self::path((string)get_permalink($parent)) : null,
            'template' => (string)get_page_template_slug($post) ?: null,
            'image' => $thumb ? $this->media_by_id($thumb) : null,
            'terms' => (object)$terms,
            'seo' => self::seo($post),
            'blocks' => $blocks,
            'html' => $html,
            'markdown' => self::markdown($html),
            'flags' => (object)$this->flags,
        ];
    }

    /** Title and description set in an SEO plugin, when there is one. Empty strings mean "use the page's own". */
    private static function seo(WP_Post $post): array
    {
        $first = static function (array $keys) use ($post): string {
            foreach ($keys as $key) {
                $v = get_post_meta($post->ID, $key, true);
                if (is_string($v) && trim($v) !== '') {
                    return trim($v);
                }
            }
            return '';
        };
        $noindex = $first(['_yoast_wpseo_meta-robots-noindex']) === '1' || strpos($first(['rank_math_robots']), 'noindex') !== false;
        return [
            'title' => $first(['_yoast_wpseo_title', 'rank_math_title', '_seopress_titles_title', '_genesis_title']),
            'description' => $first(['_yoast_wpseo_metadesc', 'rank_math_description', '_seopress_titles_desc', '_genesis_description']),
            'canonical' => $first(['_yoast_wpseo_canonical', 'rank_math_canonical_url', '_seopress_robots_canonical']),
            'noindex' => $noindex,
        ];
    }

    /** Site-relative path of a URL on this site ("/about/"), or the URL itself when it points elsewhere. */
    public static function path(string $url): string
    {
        $home = untrailingslashit(home_url());
        foreach ([$home, set_url_scheme($home, 'http'), set_url_scheme($home, 'https')] as $base) {
            if ($url === $base) {
                return '/';
            }
            if (strpos($url, $base . '/') === 0) {
                return substr($url, strlen($base));
            }
        }
        return $url;
    }

    // ================================================================================================ blocks

    /**
     * Block markup as a resolved tree.
     *
     * @return array<int,array<string,mixed>>
     */
    public function blocks(string $content): array
    {
        $out = [];
        foreach (parse_blocks($content) as $parsed) {
            $node = $this->node($parsed);
            if ($node !== null) {
                $out[] = $node;
            }
        }
        return $out;
    }

    private function flag(array &$node, string $flag): void
    {
        $node['flags'][] = $flag;
        $this->flags[$flag] = ($this->flags[$flag] ?? 0) + 1;
    }

    /** @return array<string,mixed>|null */
    private function node(array $parsed): ?array
    {
        $name = $parsed['blockName'];
        $inner = (string)($parsed['innerHTML'] ?? '');
        if ($name === null) {
            // HTML that sits outside any block.
            if (trim($inner) === '') {
                return null;
            }
            $node = ['name' => 'core/freeform', 'attrs' => (object)[], 'html' => $inner];
            $this->flag($node, 'raw-html');
            return $node;
        }
        $type = WP_Block_Type_Registry::get_instance()->get_registered($name);
        $attrs = is_array($parsed['attrs'] ?? null) ? $parsed['attrs'] : [];
        $node = ['name' => $name, 'attrs' => []];

        if (!$type) {
            // A block from a plugin that is not active. Keep what is stored.
            $node['attrs'] = (object)$attrs;
            $node['html'] = trim($inner);
            $this->flag($node, 'unknown-block');
            $children = $this->children($parsed);
            if ($children) {
                $node['children'] = $children;
            }
            return $node;
        }

        $attrs = $this->sourced($type, $inner) + $attrs;
        foreach ((array)$type->attributes as $key => $definition) {
            if (!array_key_exists($key, $attrs) && is_array($definition) && array_key_exists('default', $definition)) {
                $attrs[$key] = $definition['default'];
            }
        }

        $children = [];
        switch ($name) {
            case 'core/html':
                $attrs['content'] = trim($inner);
                // A block holding only CSS carries presentation, not content.
                $this->flag($node, trim(preg_replace('#<style\b.*?</style>|<link\b[^>]*>|<!--.*?-->#is', '', $inner)) === '' ? 'raw-css' : 'raw-html');
                break;
            case 'core/shortcode':
                $attrs['text'] = trim($inner);
                $tag = preg_match('/^\[([a-z0-9_-]+)/i', $attrs['text'], $m) ? strtolower($m[1]) : '';
                $attrs['shortcode'] = $tag;
                $this->flag($node, in_array($tag, self::FORM_SHORTCODES, true) ? 'behaviour:form' : 'shortcode');
                break;
            case 'core/block':
                $ref = (int)($attrs['ref'] ?? 0);
                $pattern = $ref ? get_post($ref) : null;
                if ($pattern && $pattern->post_type === 'wp_block' && !in_array($ref, $this->refStack, true)) {
                    $this->refStack[] = $ref;
                    $attrs['title'] = $pattern->post_title;
                    $children = $this->blocks((string)$pattern->post_content);
                    array_pop($this->refStack);
                }
                break;
            case 'core/template-part':
                $slug = (string)($attrs['slug'] ?? '');
                $theme = (string)($attrs['theme'] ?? get_stylesheet());
                $part = $slug !== '' ? get_block_template($theme . '//' . $slug, 'wp_template_part') : null;
                if ($part && !in_array('part:' . $slug, $this->refStack, true)) {
                    $this->refStack[] = 'part:' . $slug;
                    $children = $this->blocks((string)$part->content);
                    array_pop($this->refStack);
                }
                break;
            case 'starterwp/menu':
                // The links travel as data, whatever plugin draws the menu.
                $ref = (int)($attrs['navigationRef'] ?? 0);
                $nav = $ref ? get_post($ref) : null;
                if ($nav && $nav->post_type === 'wp_navigation') {
                    $children = $this->blocks((string)$nav->post_content);
                }
                break;
            case 'core/navigation':
                $ref = (int)($attrs['ref'] ?? 0);
                $nav = $ref ? get_post($ref) : null;
                if ($nav && $nav->post_type === 'wp_navigation') {
                    $children = $this->blocks((string)$nav->post_content);
                }
                break;
            case 'core/query':
                $resolved = $this->query_posts((array)($attrs['query'] ?? []));
                if ($resolved === null) {
                    $this->flag($node, 'context-query');
                } else {
                    $attrs['posts'] = $resolved;
                }
                break;
        }
        if (isset(self::BEHAVIOUR[$name])) {
            $this->flag($node, 'behaviour:' . self::BEHAVIOUR[$name]);
        }
        if (strpos($name, 'core/') !== 0) {
            $this->flag($node, 'plugin-block');
        }

        $this->collect_media($name, $attrs);
        $node['attrs'] = (object)$attrs;

        if (!$children) {
            $children = $this->children($parsed);
        }
        // Rendered HTML for blocks a reader may have no component for: every leaf, and every block WordPress
        // renders on request. Containers of static blocks are fully described by their children.
        if (!$children || $type->is_dynamic()) {
            $rendered = $name === 'core/shortcode' ? do_shortcode((string)$attrs['text']) : render_block($parsed);
            if ($name === 'core/embed' && isset($GLOBALS['wp_embed'])) {
                // Turn the bare URL into the provider's player, as the page itself does.
                $rendered = $GLOBALS['wp_embed']->autoembed((string)$rendered);
            }
            $node['html'] = trim((string)$rendered);
            $this->collect_media_from_html($node['html']);
        }
        if ($children) {
            $node['children'] = $children;
        }
        return $node;
    }

    /** @return array<int,array<string,mixed>> */
    private function children(array $parsed): array
    {
        $out = [];
        foreach ((array)($parsed['innerBlocks'] ?? []) as $child) {
            $node = $this->node($child);
            if ($node !== null) {
                $out[] = $node;
            }
        }
        return $out;
    }

    /**
     * The posts a Query Loop would show, as data. Null when the loop follows the page it is on (an archive), which
     * has no fixed answer.
     *
     * @return array<int,array<string,mixed>>|null
     */
    private function query_posts(array $q): ?array
    {
        if (!empty($q['inherit'])) {
            return null;
        }
        $postType = (string)($q['postType'] ?? 'post');
        if (!is_post_type_viewable($postType)) {
            return [];
        }
        $args = [
            'post_type' => $postType,
            'post_status' => 'publish',
            'posts_per_page' => max(1, min(100, (int)($q['perPage'] ?? get_option('posts_per_page')))),
            'offset' => max(0, (int)($q['offset'] ?? 0)),
            'order' => strtoupper((string)($q['order'] ?? 'DESC')) === 'ASC' ? 'ASC' : 'DESC',
            'orderby' => in_array($q['orderBy'] ?? 'date', ['date', 'title', 'modified', 'menu_order', 'rand', 'comment_count'], true) ? $q['orderBy'] : 'date',
            'ignore_sticky_posts' => true,
            'no_found_rows' => true,
            'has_password' => false,
        ];
        if (!empty($q['exclude']) && is_array($q['exclude'])) {
            $args['post__not_in'] = array_map('intval', $q['exclude']);
        }
        if (!empty($q['search'])) {
            $args['s'] = (string)$q['search'];
        }
        if (!empty($q['author'])) {
            $args['author__in'] = array_map('intval', wp_parse_id_list($q['author']));
        }
        $tax = [];
        $taxQuery = is_array($q['taxQuery'] ?? null) ? $q['taxQuery'] : [];
        $include = isset($taxQuery['include']) || isset($taxQuery['exclude']) ? (array)($taxQuery['include'] ?? []) : $taxQuery;
        foreach ($include as $taxonomy => $ids) {
            if (taxonomy_exists((string)$taxonomy) && $ids) {
                $tax[] = ['taxonomy' => (string)$taxonomy, 'terms' => array_map('intval', (array)$ids), 'include_children' => false];
            }
        }
        foreach ((array)($taxQuery['exclude'] ?? []) as $taxonomy => $ids) {
            if (taxonomy_exists((string)$taxonomy) && $ids) {
                $tax[] = ['taxonomy' => (string)$taxonomy, 'terms' => array_map('intval', (array)$ids), 'operator' => 'NOT IN', 'include_children' => false];
            }
        }
        if ($tax) {
            $args['tax_query'] = $tax; // phpcs:ignore WordPress.DB.SlowDBQuery
        }
        $out = [];
        foreach ((new WP_Query($args))->posts as $p) {
            $thumb = (int)get_post_thumbnail_id($p);
            $out[] = [
                'id' => $p->ID,
                'type' => $p->post_type,
                'path' => self::path((string)get_permalink($p)),
                'title' => html_entity_decode(wp_strip_all_tags(get_the_title($p)), ENT_QUOTES | ENT_HTML5, 'UTF-8'),
                'excerpt' => wp_strip_all_tags(get_the_excerpt($p)),
                'date' => mysql2date('c', $p->post_date_gmt . ' +0000', false),
                'image' => $thumb ? $this->media_by_id($thumb) : null,
            ];
        }
        return $out;
    }

    // ================================================================================================ attributes kept in the HTML

    /**
     * Reads the attributes a block keeps only in its saved HTML, following the "source" rules in its block.json.
     *
     * @return array<string,mixed>
     */
    private function sourced(WP_Block_Type $type, string $html): array
    {
        $definitions = array_filter((array)$type->attributes, static fn($d) => is_array($d) && !empty($d['source']));
        if (!$definitions || trim($html) === '') {
            return [];
        }
        $doc = new DOMDocument();
        $previous = libxml_use_internal_errors(true);
        $doc->loadHTML('<?xml encoding="utf-8"?><html><body><div id="swp-root">' . $html . '</div></body></html>', LIBXML_NONET | LIBXML_COMPACT);
        libxml_clear_errors();
        libxml_use_internal_errors($previous);
        $xpath = new DOMXPath($doc);
        $root = $doc->getElementById('swp-root');
        if (!$root) {
            return [];
        }
        $out = [];
        foreach ($definitions as $key => $definition) {
            $value = $this->read_source($xpath, $root, $definition);
            if ($value !== null) {
                $out[$key] = $value;
            }
        }
        return $out;
    }

    /** @return mixed|null */
    private function read_source(DOMXPath $xpath, DOMNode $context, array $definition)
    {
        $selector = (string)($definition['selector'] ?? '');
        if ($definition['source'] === 'query') {
            $rows = [];
            foreach ($this->select($xpath, $context, $selector) as $match) {
                $row = [];
                foreach ((array)($definition['query'] ?? []) as $key => $sub) {
                    $value = is_array($sub) && !empty($sub['source']) ? $this->read_source($xpath, $match, $sub) : null;
                    if ($value !== null) {
                        $row[$key] = $value;
                    }
                }
                $rows[] = $row;
            }
            return $rows;
        }
        if ($definition['source'] === 'raw') {
            return trim(self::inner_html($context));
        }
        $node = $selector === '' ? $context : ($this->select($xpath, $context, $selector)[0] ?? null);
        if (!$node instanceof DOMElement) {
            return null;
        }
        switch ($definition['source']) {
            case 'attribute':
                $attribute = (string)($definition['attribute'] ?? '');
                if (($definition['type'] ?? '') === 'boolean') {
                    return $node->hasAttribute($attribute);
                }
                return $node->hasAttribute($attribute) ? $node->getAttribute($attribute) : null;
            case 'rich-text':
            case 'html':
                return self::inner_html($node);
            case 'text':
                return $node->textContent;
            case 'tag':
                return strtolower($node->nodeName);
        }
        return null;
    }

    private static function inner_html(DOMNode $node): string
    {
        $html = '';
        foreach ($node->childNodes as $child) {
            $html .= $node->ownerDocument->saveHTML($child);
        }
        return $html;
    }

    /**
     * Elements matching a CSS selector. Supports what block.json files use: tag, .class, #id, [attr], [attr=value],
     * :not([attr]), descendant and child combinators, and comma lists.
     *
     * @return DOMElement[]
     */
    private function select(DOMXPath $xpath, DOMNode $context, string $selector): array
    {
        $paths = [];
        foreach (explode(',', $selector) as $part) {
            $part = trim($part);
            if ($part === '') {
                continue;
            }
            $path = '';
            $axis = './/';
            foreach (preg_split('/\s*(>)\s*|\s+/', $part, -1, PREG_SPLIT_DELIM_CAPTURE | PREG_SPLIT_NO_EMPTY) as $token) {
                if ($token === '>') {
                    $axis = '/';
                    continue;
                }
                if (!preg_match('/^([a-zA-Z][\w-]*|\*)?((?:[.#][\w-]+|\[[\w-]+(?:=["\']?[^"\'\]]*["\']?)?\]|:not\(\[[\w-]+\]\))*)$/', $token, $m)) {
                    return []; // a selector this reader does not understand: report nothing rather than guess
                }
                $step = ($m[1] ?? '') !== '' ? strtolower($m[1]) : '*';
                preg_match_all('/([.#])([\w-]+)|\[([\w-]+)(?:=["\']?([^"\'\]]*)["\']?)?\]|:not\(\[([\w-]+)\]\)/', $m[2], $conditions, PREG_SET_ORDER);
                foreach ($conditions as $c) {
                    if (($c[1] ?? '') === '.') {
                        $step .= '[contains(concat(" ", normalize-space(@class), " "), " ' . $c[2] . ' ")]';
                    } elseif (($c[1] ?? '') === '#') {
                        $step .= '[@id="' . $c[2] . '"]';
                    } elseif (!empty($c[5])) {
                        $step .= '[not(@' . $c[5] . ')]';
                    } elseif (isset($c[4]) && $c[4] !== '') {
                        $step .= '[@' . $c[3] . '="' . str_replace('"', '', $c[4]) . '"]';
                    } elseif (!empty($c[3])) {
                        $step .= '[@' . $c[3] . ']';
                    }
                }
                $path .= ($path === '' ? $axis : ($axis === '/' ? '/' : '//')) . $step;
                $axis = './/';
            }
            if ($path !== '') {
                $paths[] = $path;
            }
        }
        if (!$paths) {
            return [];
        }
        $found = @$xpath->query(implode(' | ', $paths), $context); // phpcs:ignore WordPress.PHP.NoSilencedErrors
        $out = [];
        if ($found) {
            foreach ($found as $node) {
                if ($node instanceof DOMElement) {
                    $out[] = $node;
                }
            }
        }
        return $out;
    }

    // ================================================================================================ media

    /** @return array<string,mixed>|null */
    private function media_by_id(int $id): ?array
    {
        $url = wp_get_attachment_url($id);
        if (!$url) {
            return null;
        }
        $meta = wp_get_attachment_metadata($id);
        $item = [
            'id' => $id,
            'url' => $url,
            'alt' => (string)get_post_meta($id, '_wp_attachment_image_alt', true),
            'mime' => (string)get_post_mime_type($id),
            'width' => isset($meta['width']) ? (int)$meta['width'] : null,
            'height' => isset($meta['height']) ? (int)$meta['height'] : null,
        ];
        $this->media[$url] = $item + ($this->media[$url] ?? []);
        return $item;
    }

    private function add_media_url(string $url): void
    {
        $url = trim(html_entity_decode($url, ENT_QUOTES | ENT_HTML5, 'UTF-8'));
        if ($url === '' || strpos($url, 'data:') === 0 || isset($this->media[$url])) {
            return;
        }
        $this->media[$url] = ['id' => null, 'url' => $url];
    }

    private function collect_media(string $name, array &$attrs): void
    {
        $id = (int)($attrs['id'] ?? $attrs['mediaId'] ?? 0);
        if ($id && in_array($name, ['core/image', 'core/cover', 'core/video', 'core/audio', 'core/file', 'core/media-text'], true)) {
            $item = $this->media_by_id($id);
            if ($item) {
                $attrs['media'] = $item;
            }
        }
        foreach (['url', 'src', 'href', 'poster', 'mediaUrl', 'mediaLink'] as $key) {
            if (!empty($attrs[$key]) && is_string($attrs[$key]) && preg_match('#\.(jpe?g|png|gif|webp|avif|svg|mp4|m4v|mov|webm|ogv|mp3|m4a|ogg|wav|pdf|docx?|xlsx?|pptx?|zip)(\?.*)?$#i', $attrs[$key])) {
                $this->add_media_url($attrs[$key]);
            }
        }
    }

    private function collect_media_from_html(string $html): void
    {
        if ($html === '' || !preg_match_all('#<(?:img|video|audio|source)\b[^>]*?\s(?:src|poster)=["\']([^"\']+)["\']#i', $html, $m)) {
            return;
        }
        foreach ($m[1] as $url) {
            $this->add_media_url($url);
        }
    }

    /** @return array<string,array> */
    public function media(): array
    {
        return $this->media;
    }

    // ================================================================================================ Markdown

    /** A Markdown copy of rendered HTML. Keeps text, headings, lists, links, images, quotes, code and tables. */
    public static function markdown(string $html): string
    {
        if (trim($html) === '') {
            return '';
        }
        $doc = new DOMDocument();
        $previous = libxml_use_internal_errors(true);
        $doc->loadHTML('<?xml encoding="utf-8"?><html><body><div id="swp-root">' . $html . '</div></body></html>', LIBXML_NONET | LIBXML_COMPACT);
        libxml_clear_errors();
        libxml_use_internal_errors($previous);
        $root = $doc->getElementById('swp-root');
        if (!$root) {
            return '';
        }
        $md = self::md_blocks($root, 0);
        $md = preg_replace("/[ \t]+\n/", "\n", $md);
        return trim(preg_replace("/\n{3,}/", "\n\n", $md)) . "\n";
    }

    private static function md_blocks(DOMNode $node, int $depth): string
    {
        $out = '';
        $inline = '';
        $flush = static function () use (&$out, &$inline): void {
            if (trim($inline) !== '') {
                $out .= trim(preg_replace('/[ \t\r\n]+/', ' ', $inline)) . "\n\n";
            }
            $inline = '';
        };
        foreach ($node->childNodes as $child) {
            if ($child instanceof DOMText) {
                $inline .= self::md_escape($child->nodeValue);
                continue;
            }
            if (!$child instanceof DOMElement) {
                continue;
            }
            $tag = strtolower($child->nodeName);
            if (in_array($tag, ['script', 'style', 'noscript', 'template', 'svg'], true)) {
                continue;
            }
            switch ($tag) {
                case 'h1': case 'h2': case 'h3': case 'h4': case 'h5': case 'h6':
                    $flush();
                    $text = trim(preg_replace('/\s+/', ' ', self::md_inline($child)));
                    if ($text !== '') {
                        $out .= str_repeat('#', (int)$tag[1]) . ' ' . $text . "\n\n";
                    }
                    break;
                case 'p':
                    $flush();
                    $text = trim(preg_replace('/[ \t\r\n]+/', ' ', self::md_inline($child)));
                    if ($text !== '') {
                        $out .= $text . "\n\n";
                    }
                    break;
                case 'ul': case 'ol':
                    $flush();
                    $out .= self::md_list($child, $depth) . "\n";
                    break;
                case 'blockquote':
                    $flush();
                    $quote = trim(self::md_blocks($child, $depth));
                    if ($quote !== '') {
                        $out .= preg_replace('/^/m', '> ', $quote) . "\n\n";
                    }
                    break;
                case 'pre':
                    $flush();
                    $out .= "```\n" . rtrim($child->textContent) . "\n```\n\n";
                    break;
                case 'hr':
                    $flush();
                    $out .= "---\n\n";
                    break;
                case 'table':
                    $flush();
                    $out .= self::md_table($child) . "\n";
                    break;
                case 'img': case 'video': case 'audio': case 'iframe':
                    $inline .= self::md_inline_node($child);
                    $flush();
                    break;
                case 'form':
                    $flush();
                    $out .= "_[A form appears here on the original page.]_\n\n";
                    break;
                case 'figcaption': case 'summary': case 'cite':
                    $flush();
                    $text = trim(preg_replace('/\s+/', ' ', self::md_inline($child)));
                    if ($text !== '') {
                        $out .= ($tag === 'summary' ? '**' . $text . '**' : '_' . $text . '_') . "\n\n";
                    }
                    break;
                case 'div': case 'section': case 'article': case 'main': case 'header': case 'footer': case 'aside': case 'nav':
                case 'figure': case 'details': case 'li': case 'dl': case 'dt': case 'dd': case 'fieldset': case 'address': case 'center':
                    $flush();
                    $out .= self::md_blocks($child, $depth);
                    break;
                default:
                    $inline .= self::md_inline_node($child);
            }
        }
        $flush();
        return $out;
    }

    private static function md_list(DOMElement $list, int $depth): string
    {
        $out = '';
        $ordered = strtolower($list->nodeName) === 'ol';
        $n = $ordered && $list->hasAttribute('start') ? (int)$list->getAttribute('start') : 1;
        foreach ($list->childNodes as $li) {
            if (!$li instanceof DOMElement || strtolower($li->nodeName) !== 'li') {
                continue;
            }
            $text = '';
            $nested = '';
            foreach ($li->childNodes as $child) {
                if ($child instanceof DOMElement && in_array(strtolower($child->nodeName), ['ul', 'ol'], true)) {
                    $nested .= self::md_list($child, $depth + 1);
                } elseif ($child instanceof DOMElement) {
                    $text .= in_array(strtolower($child->nodeName), ['p', 'div'], true) ? self::md_inline($child) . ' ' : self::md_inline_node($child);
                } elseif ($child instanceof DOMText) {
                    $text .= self::md_escape($child->nodeValue);
                }
            }
            $out .= str_repeat('  ', $depth) . ($ordered ? $n++ . '. ' : '- ') . trim(preg_replace('/\s+/', ' ', $text)) . "\n" . $nested;
        }
        return $out;
    }

    private static function md_table(DOMElement $table): string
    {
        $rows = [];
        foreach ($table->getElementsByTagName('tr') as $tr) {
            $cells = [];
            foreach ($tr->childNodes as $cell) {
                if ($cell instanceof DOMElement && in_array(strtolower($cell->nodeName), ['td', 'th'], true)) {
                    $cells[] = str_replace('|', '\\|', trim(preg_replace('/\s+/', ' ', self::md_inline($cell))));
                }
            }
            if ($cells) {
                $rows[] = $cells;
            }
        }
        if (!$rows) {
            return '';
        }
        $width = max(array_map('count', $rows));
        $line = static fn(array $cells) => '| ' . implode(' | ', array_pad($cells, $width, '')) . " |\n";
        $out = $line($rows[0]) . '|' . str_repeat(' --- |', $width) . "\n";
        foreach (array_slice($rows, 1) as $row) {
            $out .= $line($row);
        }
        return $out;
    }

    private static function md_inline(DOMNode $node): string
    {
        $out = '';
        foreach ($node->childNodes as $child) {
            $out .= $child instanceof DOMText ? self::md_escape($child->nodeValue) : ($child instanceof DOMElement ? self::md_inline_node($child) : '');
        }
        return $out;
    }

    private static function md_inline_node(DOMElement $el): string
    {
        $tag = strtolower($el->nodeName);
        switch ($tag) {
            case 'script': case 'style': case 'noscript': case 'template': case 'svg':
                return '';
            case 'br':
                return "  \n";
            case 'strong': case 'b':
                $t = trim(self::md_inline($el));
                return $t === '' ? '' : '**' . $t . '**';
            case 'em': case 'i':
                $t = trim(self::md_inline($el));
                return $t === '' ? '' : '_' . $t . '_';
            case 'code': case 'kbd':
                return '`' . str_replace('`', "'", $el->textContent) . '`';
            case 'a':
                $t = trim(preg_replace('/\s+/', ' ', self::md_inline($el)));
                $href = $el->getAttribute('href');
                return $href === '' ? $t : '[' . ($t !== '' ? $t : $href) . '](' . str_replace([' ', ')'], ['%20', '%29'], $href) . ')';
            case 'img':
                $src = $el->getAttribute('src');
                return $src === '' ? '' : '![' . str_replace(['[', ']'], '', $el->getAttribute('alt')) . '](' . str_replace([' ', ')'], ['%20', '%29'], $src) . ')';
            case 'video': case 'audio': case 'iframe':
                $src = $el->getAttribute('src');
                if ($src === '') {
                    foreach ($el->getElementsByTagName('source') as $source) {
                        $src = $source->getAttribute('src');
                        break;
                    }
                }
                return $src === '' ? '' : '[' . ($tag === 'iframe' ? 'Embedded content' : ucfirst($tag)) . '](' . str_replace([' ', ')'], ['%20', '%29'], $src) . ')';
            case 'button': case 'input': case 'select': case 'textarea': case 'label':
                return $tag === 'button' ? self::md_inline($el) : '';
        }
        return self::md_inline($el);
    }

    private static function md_escape(string $text): string
    {
        return preg_replace('/([\\\\`*_\[\]<>])/', '\\\\$1', $text);
    }

    // ================================================================================================ the whole site

    /** Site-wide data: identity, menus, design tokens. */
    public static function site(): array
    {
        $menus = [];
        $locations = array_flip(array_filter((array)get_nav_menu_locations()));
        foreach (wp_get_nav_menus() as $menu) {
            $items = wp_get_nav_menu_items($menu->term_id) ?: [];
            $byParent = [];
            foreach ($items as $item) {
                $byParent[(int)$item->menu_item_parent][] = $item;
            }
            $build = static function (int $parent) use (&$build, $byParent): array {
                $out = [];
                foreach ($byParent[$parent] ?? [] as $item) {
                    $out[] = array_filter([
                        'title' => html_entity_decode(wp_strip_all_tags($item->title), ENT_QUOTES | ENT_HTML5, 'UTF-8'),
                        'url' => $item->url,
                        'path' => self::path((string)$item->url),
                        'target' => $item->target ?: null,
                        'children' => $build((int)$item->ID) ?: null,
                    ], static fn($v) => $v !== null);
                }
                return $out;
            };
            $menus[] = ['slug' => $menu->slug, 'name' => $menu->name, 'location' => $locations[$menu->term_id] ?? null, 'items' => $build(0)];
        }
        $settings = function_exists('wp_get_global_settings') ? wp_get_global_settings() : [];
        $pick = static function (array $groups): array {
            $out = [];
            foreach (['default', 'theme', 'custom'] as $origin) {
                foreach ((array)($groups[$origin] ?? []) as $item) {
                    if (isset($item['slug'])) {
                        $out[$item['slug']] = $item;
                    }
                }
            }
            return array_values($out);
        };
        $front = (int)get_option('page_on_front');
        $blog = (int)get_option('page_for_posts');
        return [
            'format' => self::FORMAT,
            'name' => get_bloginfo('name'),
            'description' => get_bloginfo('description'),
            'home' => home_url('/'),
            'language' => get_bloginfo('language'),
            'timezone' => wp_timezone_string(),
            'front_page' => get_option('show_on_front') === 'page' && $front ? self::path((string)get_permalink($front)) : '/',
            'posts_page' => $blog ? self::path((string)get_permalink($blog)) : null,
            'generator' => ['wordpress' => get_bloginfo('version'), 'starterwp-blocks' => SWP_BLOCKS_VERSION],
            'menus' => $menus,
            'tokens' => [
                'colors' => $pick((array)($settings['color']['palette'] ?? [])),
                'font_sizes' => $pick((array)($settings['typography']['fontSizes'] ?? [])),
                'font_families' => $pick((array)($settings['typography']['fontFamilies'] ?? [])),
                'spacing_sizes' => $pick((array)($settings['spacing']['spacingSizes'] ?? [])),
                'content_width' => $settings['layout']['contentSize'] ?? null,
                'wide_width' => $settings['layout']['wideSize'] ?? null,
            ],
        ];
    }

    /**
     * Writes the site as files into an empty folder.
     *
     * @param array{types?:string[],media?:bool,keep_urls?:bool,progress?:callable} $options
     * @return array<string,mixed>|WP_Error A summary: counts and the portability report.
     */
    public static function export(string $dir, array $options = [])
    {
        $dir = untrailingslashit($dir);
        $uploads = wp_get_upload_dir();
        // Decide where the folder really is before creating anything: resolve its nearest existing parent.
        $existing = $dir;
        while ($existing !== '' && $existing !== dirname($existing) && !file_exists($existing)) {
            $existing = dirname($existing);
        }
        $inside = realpath($existing);
        if (!$inside) {
            return new WP_Error('swp_export_dir', 'Cannot write to ' . $dir);
        }
        $inside .= substr($dir, strlen($existing));
        foreach ([ABSPATH, WP_CONTENT_DIR, $uploads['basedir']] as $public) {
            $public = realpath($public);
            /** Allow exporting into the WordPress folders. Off by default: the files would be downloadable. */
            if ($public && strpos(trailingslashit($inside), trailingslashit($public)) === 0 && !apply_filters('swp_export_allow_web_root', false)) {
                return new WP_Error('swp_export_public', 'Choose a folder outside the WordPress folders, so the export cannot be downloaded from the web.');
            }
        }
        if (!wp_mkdir_p($dir) || !is_writable($dir)) {
            return new WP_Error('swp_export_dir', 'Cannot write to ' . $dir);
        }
        if (count(scandir($dir) ?: []) > 2) {
            return new WP_Error('swp_export_not_empty', 'The export folder must be empty: ' . $dir);
        }
        if (function_exists('wp_raise_memory_limit')) {
            wp_raise_memory_limit('admin');
        }
        $home = untrailingslashit(home_url());
        $relative = empty($options['keep_urls']);
        // Internal URLs become root-relative so the files are not tied to this domain.
        $localise = static fn($value) => $relative ? self::localise($value) : $value;
        $write = static function (string $file, $data) use ($dir): void {
            wp_mkdir_p(dirname($dir . '/' . $file));
            file_put_contents($dir . '/' . $file, is_string($data) ? $data : wp_json_encode($data, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) . "\n");
        };

        $types = $options['types'] ?? array_values(array_diff(get_post_types(['public' => true]), ['attachment']));
        $types = array_values(array_filter($types, 'is_post_type_viewable'));
        $portable = new self();
        $index = [];
        $report = ['entries' => 0, 'blocks' => 0, 'flags' => [], 'pages_with_flags' => []];
        $redirects = [];
        $used = [];

        $ids = get_posts(['post_type' => $types, 'post_status' => 'publish', 'has_password' => false, 'numberposts' => -1, 'fields' => 'ids', 'orderby' => 'ID', 'order' => 'ASC', 'suppress_filters' => false]);
        foreach ($ids as $id) {
            $post = get_post($id);
            if (!$post || $post->post_password !== '') {
                continue;
            }
            $entry = $portable->entry($post);
            // With plain permalinks ("/?p=12") the path is no use as a file name; fall back to type and slug.
            $file = self::file_for(strpos($entry['path'], '?') !== false ? '/' . $post->post_type . '/' . ($post->post_name ?: $post->ID) . '/' : $entry['path'], $used);
            $flags = (array)$entry['flags'];
            $entry = $localise($entry);
            $write('entries/' . $file . '.json', $entry);
            $write('entries/' . $file . '.md', "# " . $entry['title'] . "\n\n" . $entry['markdown']);
            $write('entries/' . $file . '.html', $entry['html']);
            $index[] = ['id' => $post->ID, 'type' => $post->post_type, 'path' => $entry['path'], 'title' => $entry['title'], 'modified' => $entry['modified'], 'file' => 'entries/' . $file . '.json'];
            $report['entries']++;
            $report['blocks'] += self::count_blocks($entry['blocks']);
            foreach ($flags as $flag => $count) {
                $report['flags'][$flag] = ($report['flags'][$flag] ?? 0) + $count;
            }
            if ($flags) {
                $report['pages_with_flags'][$entry['path']] = $flags;
            }
            foreach ((array)get_post_meta($post->ID, '_wp_old_slug') as $old) {
                if (is_string($old) && $old !== '' && $old !== $post->post_name) {
                    $redirects[] = ['from' => preg_replace('#[^/]+/?$#', $old . '/', $entry['path']), 'to' => $entry['path']];
                }
            }
            if (!empty($options['progress'])) {
                call_user_func($options['progress'], $entry['path']);
            }
            wp_cache_delete($post->ID, 'post_meta');
        }

        // Templates and template parts of the active theme, so the page frame travels too.
        $templates = [];
        if (function_exists('get_block_templates') && wp_is_block_theme()) {
            foreach (['wp_template' => 'templates', 'wp_template_part' => 'parts'] as $kind => $folder) {
                foreach (get_block_templates([], $kind) as $template) {
                    $slug = sanitize_file_name($template->slug);
                    $data = ['format' => self::FORMAT, 'slug' => $template->slug, 'title' => $template->title, 'area' => $template->area ?? null, 'blocks' => $portable->blocks((string)$template->content)];
                    $write($folder . '/' . $slug . '.json', $localise($data));
                    $templates[] = $folder . '/' . $slug . '.json';
                }
            }
        }

        $site = self::site();
        $write('site.json', ['home' => $relative ? '/' : $site['home'], 'source' => $site['home']] + $localise($site));
        $write('index.json', ['format' => self::FORMAT, 'exported' => gmdate('c'), 'entries' => $index, 'templates' => $templates]);
        $write('redirects.json', $redirects);

        // Styles: theme.json output, core block styles and this plugin's own.
        $css = function_exists('wp_get_global_stylesheet') ? (string)wp_get_global_stylesheet() : '';
        $write('styles/global.css', $localise($css));
        $library = ABSPATH . WPINC . '/css/dist/block-library/style.min.css';
        if (is_readable($library)) {
            $write('styles/block-library.css', (string)file_get_contents($library));
        }
        $own = '';
        foreach (array_merge([SWP_BLOCKS_DIR . '/assets/utilities.css'], glob(SWP_BLOCKS_DIR . '/blocks/*/style.css') ?: []) as $file) {
            $own .= '/* ' . basename(dirname($file)) . '/' . basename($file) . " */\n" . file_get_contents($file) . "\n";
        }
        $write('styles/starterwp-blocks.css', $own);

        // Media: everything the content refers to. Files on this site can be copied into the bundle.
        $media = [];
        $copied = 0;
        $baseUrl = untrailingslashit($uploads['baseurl']);
        foreach ($portable->media() as $url => $item) {
            $item['local'] = false;
            foreach ([set_url_scheme($baseUrl, 'https'), set_url_scheme($baseUrl, 'http')] as $base) {
                if (strpos($url, $base . '/') === 0) {
                    $rel = ltrim(rawurldecode((string)wp_parse_url(substr($url, strlen($base)), PHP_URL_PATH)), '/');
                    $source = realpath(trailingslashit($uploads['basedir']) . $rel);
                    $item['local'] = true;
                    $item['file'] = 'media/' . $rel;
                    $item['exists'] = (bool)$source;
                    if (!empty($options['media']) && $source && strpos($source, trailingslashit(realpath($uploads['basedir']))) === 0 && is_file($source) && !preg_match('/\.(php\d?|phtml|phar)$/i', $source)) {
                        wp_mkdir_p(dirname($dir . '/media/' . $rel));
                        if (copy($source, $dir . '/media/' . $rel)) {
                            $copied++;
                        }
                    }
                    break;
                }
            }
            $media[] = $localise($item);
        }
        $write('media.json', $media);

        ksort($report['flags']);
        $report['media'] = ['referenced' => count($media), 'copied' => $copied];
        $write('report.json', $report);
        return $report;
    }

    private static function count_blocks(array $blocks): int
    {
        $n = 0;
        foreach ($blocks as $block) {
            $block = (array)$block;
            $n += 1 + (isset($block['children']) ? self::count_blocks((array)$block['children']) : 0);
        }
        return $n;
    }

    /**
     * Rewrites full URLs to this site as root-relative ones ("/about/") in every string of a value.
     *
     * @param mixed $value
     * @return mixed
     */
    public static function localise($value)
    {
        if (is_string($value)) {
            $home = untrailingslashit(home_url());
            $https = set_url_scheme($home, 'https');
            $http = set_url_scheme($home, 'http');
            return str_replace([$https . '/', $http . '/', str_replace('/', '\\/', $https) . '\\/'], ['/', '/', '\\/'], $value);
        }
        if (is_array($value)) {
            return array_map([self::class, 'localise'], $value);
        }
        if (is_object($value)) {
            return (object)array_map([self::class, 'localise'], get_object_vars($value));
        }
        return $value;
    }

    /** Whether a post may appear in exports and the API: published, public type, no password. */
    public static function is_public(?WP_Post $post): bool
    {
        return $post && $post->post_status === 'publish' && $post->post_password === '' && $post->post_type !== 'attachment' && is_post_type_viewable($post->post_type);
    }

    /** A safe, unique file name for a path: "/" is "index", "/about/team/" is "about/team". */
    private static function file_for(string $path, array &$used): string
    {
        $segments = [];
        foreach (explode('/', trim((string)wp_parse_url($path, PHP_URL_PATH), '/')) as $segment) {
            $segment = sanitize_file_name(rawurldecode($segment));
            if ($segment !== '' && $segment !== '.' && $segment !== '..') {
                $segments[] = $segment;
            }
        }
        $file = $segments ? implode('/', $segments) : 'index';
        $base = $file;
        for ($i = 2; isset($used[strtolower($file)]); $i++) {
            $file = $base . '-' . $i;
        }
        $used[strtolower($file)] = true;
        return $file;
    }
}
