<?php
/**
 * Beaver Builder "HTML" modules: turn hand-written markup into real blocks where that loses nothing.
 *
 * Headings, paragraphs, lists, images, rules and wrapper elements become core blocks that keep their class names,
 * so the page's own CSS still applies. Inline markup inside them (links, spans, icon-font elements) is kept as written. Anything that cannot be a block without losing something stays as Custom
 * HTML, per top-level element: scripts, forms, inline SVG, links wrapped around whole sections, and elements with
 * inline styles. <style> and stylesheet <link> tags are gathered into one small Custom HTML block.
 *
 * The filter "swp_bb_html_conversion" picks the mode: "lossless" (default), "content" (also convert elements with
 * inline styles, dropping those styles, with a note) or "off".
 */

defined('ABSPATH') || exit;

trait SWP_BB_Html
{
    private string $htmlMode = 'lossless';

    private function structured_html_module(string $html): string
    {
        /** How far to convert hand-written HTML into blocks: "lossless", "content" or "off". */
        $this->htmlMode = (string)apply_filters('swp_bb_html_conversion', 'lossless');
        $menu = $this->menu_shortcode($html);
        if ($menu !== null) {
            return $menu;
        }
        if ($this->htmlMode === 'off' || stripos($html, '<script') !== false || stripos($html, '<body') !== false) {
            return $this->block('core/html', [], $html);
        }
        if (preg_match('/^\[[a-z][\w-]*(\s[^\]]*)?\]$/i', $html)) {
            return $this->menu_shortcode($html) ?? $this->block('core/shortcode', [], $html);
        }
        $doc = new DOMDocument();
        $previous = libxml_use_internal_errors(true);
        $doc->loadHTML('<?xml encoding="utf-8"?><html><body><div id="swp-root">' . $html . '</div></body></html>', LIBXML_NONET | LIBXML_COMPACT);
        libxml_clear_errors();
        libxml_use_internal_errors($previous);
        $root = $doc->getElementById('swp-root');
        if (!$root) {
            return $this->block('core/html', [], $html);
        }
        $css = '';
        $out = [];
        $raw = '';
        $converted = 0;
        $flush = function () use (&$out, &$raw): void {
            if (trim($raw) !== '') {
                $out[] = $this->block('core/html', [], trim($raw));
            }
            $raw = '';
        };
        foreach ($root->childNodes as $node) {
            if ($node instanceof DOMComment || ($node instanceof DOMText && trim($node->nodeValue) === '')) {
                continue;
            }
            $tag = $node instanceof DOMElement ? strtolower($node->nodeName) : '';
            if ($tag === 'style' || ($tag === 'link' && strtolower($node->getAttribute('rel')) === 'stylesheet')) {
                $css .= $doc->saveHTML($node) . "\n";
                continue;
            }
            $blocks = $node instanceof DOMElement ? $this->html_node($node) : null;
            if ($blocks === null) {
                $raw .= $doc->saveHTML($node);
                continue;
            }
            $flush();
            foreach ($blocks as $b) {
                $out[] = $b;
                $converted++;
            }
        }
        $flush();
        if (!$converted) {
            return $this->block('core/html', [], $html); // nothing gained: keep the author's markup exactly
        }
        if (trim($css) !== '') {
            array_unshift($out, $this->block('core/html', [], trim($css)));
            $this->report['notes'][] = 'Hand-written HTML became blocks that keep their class names; its CSS stays in a small Custom HTML block above it.';
        }
        return implode("\n\n", $out);
    }

    /** Class attribute, or null when the element has something a block cannot carry (in lossless mode). */
    private function html_class(DOMElement $el, array $allow = []): ?string
    {
        foreach ($el->attributes as $attribute) {
            $name = strtolower($attribute->name);
            if ($name === 'class' || $name === 'id' || in_array($name, $allow, true)) {
                continue;
            }
            if ($name === 'style' && $this->htmlMode === 'content') {
                $this->report['notes'][] = 'Inline styles on hand-written HTML were dropped when it became blocks.';
                continue;
            }
            return null;
        }
        return trim(preg_replace('/\s+/', ' ', $el->getAttribute('class')));
    }

    /** Inner HTML if it is only text and inline markup that rich text keeps as-is; otherwise null. */
    private function html_inline(DOMElement $el): ?string
    {
        $html = '';
        foreach ($el->childNodes as $child) {
            if ($child instanceof DOMText) {
                $html .= esc_html($child->nodeValue);
                continue;
            }
            if ($child instanceof DOMComment) {
                continue;
            }
            if (!$child instanceof DOMElement) {
                return null;
            }
            $tag = strtolower($child->nodeName);
            if ($tag === 'br') {
                $html .= '<br>';
                continue;
            }
            if (!in_array($tag, ['a', 'strong', 'b', 'em', 'i', 'span', 'code', 'sup', 'sub', 'small', 'u', 's', 'mark', 'abbr'], true)) {
                return null;
            }
            $inner = $this->html_inline($child);
            if ($inner === null) {
                return null;
            }
            // The editor stores inline markup as written, so classes, inline styles and icon-font elements survive.
            $attrs = '';
            foreach ($child->attributes as $attribute) {
                $name = strtolower($attribute->name);
                if (!preg_match('/^(href|target|rel|class|title|id|style|role|lang|aria-[\w-]+|data-[\w-]+)$/', $name) || ($name === 'href' && preg_match('/^\s*javascript:/i', $attribute->value))) {
                    return null;
                }
                $attrs .= ' ' . $name . '="' . esc_attr($attribute->value) . '"';
            }
            $html .= "<$tag$attrs>$inner</$tag>";
        }
        return $html;
    }

    /**
     * Blocks for one element, or null when it has to stay as HTML.
     *
     * @return string[]|null
     */
    private function html_node(DOMElement $el): ?array
    {
        $tag = strtolower($el->nodeName);
        $class = $this->html_class($el, $tag === 'img' ? ['src', 'alt', 'width', 'height', 'loading', 'decoding'] : []);
        if ($class === null) {
            return null;
        }
        $id = $el->getAttribute('id');
        if ($id !== '' && !preg_match('/^[A-Za-z][\w-]*$/', $id)) {
            return null;
        }
        $withClass = static fn(array $attrs) => $class !== '' ? $attrs + ['className' => $class] : $attrs;
        switch ($tag) {
            case 'h1': case 'h2': case 'h3': case 'h4': case 'h5': case 'h6':
                $inner = $this->html_inline($el);
                if ($inner === null || trim(wp_strip_all_tags($inner)) === '') {
                    return null;
                }
                $level = (int)$tag[1];
                $attrs = $withClass($level !== 2 ? ['level' => $level] : []);
                return [$this->block('core/heading', $attrs, "<$tag" . ($id !== '' ? ' id="' . esc_attr($id) . '"' : '') . ' class="' . esc_attr(trim('wp-block-heading ' . $class)) . '">' . $inner . "</$tag>")];
            case 'p':
                $inner = $this->html_inline($el);
                if ($inner === null || $id !== '') {
                    return null;
                }
                return trim(wp_strip_all_tags($inner)) === '' ? [] : [$this->paragraph($inner, ['className' => $class])];
            case 'ul': case 'ol':
                $items = [];
                foreach ($el->childNodes as $li) {
                    if ($li instanceof DOMText && trim($li->nodeValue) === '' || $li instanceof DOMComment) {
                        continue;
                    }
                    if (!$li instanceof DOMElement || strtolower($li->nodeName) !== 'li' || $li->attributes->length) {
                        return null;
                    }
                    $inner = $this->html_inline($li);
                    if ($inner === null || trim(wp_strip_all_tags($inner)) === '') {
                        return null;
                    }
                    $items[] = $this->block('core/list-item', [], '<li>' . $inner . '</li>');
                }
                if (!$items || $id !== '') {
                    return null;
                }
                return [$this->block('core/list', $withClass($tag === 'ol' ? ['ordered' => true] : []), "<$tag class=\"" . esc_attr(trim('wp-block-list ' . $class)) . '">', $items, "</$tag>")];
            case 'hr':
                return $class === '' && $id === '' ? [$this->block('core/separator', [], '<hr class="wp-block-separator has-alpha-channel-opacity"/>')] : null;
            case 'img':
                $src = $el->getAttribute('src');
                if ($src === '' || $id !== '') {
                    return null;
                }
                return [$this->block('core/image', $withClass([]), '<figure class="' . esc_attr(trim('wp-block-image ' . $class)) . '"><img src="' . esc_url($src) . '" alt="' . esc_attr($el->getAttribute('alt')) . '"/></figure>')];
            case 'div': case 'section': case 'article': case 'aside': case 'header': case 'footer': case 'main': case 'nav':
                // A wrapper holding only text and inline markup is a paragraph with the wrapper's class.
                $inline = $this->html_inline($el);
                if ($inline !== null) {
                    if (trim(wp_strip_all_tags($inline)) === '') {
                        return $class === '' && $id === '' ? [] : null;
                    }
                    return $id === '' && $tag === 'div' ? [$this->paragraph($inline, ['className' => $class])] : null;
                }
                $inner = [];
                $run = []; // text and inline elements sitting between block-level children
                $real = 0;
                $flushRun = function () use (&$run, &$inner, $el): bool {
                    if (!$run) {
                        return true;
                    }
                    $holder = $el->ownerDocument->createElement('span');
                    foreach ($run as $node) {
                        $holder->appendChild($node->cloneNode(true));
                    }
                    $run = [];
                    $html = $this->html_inline($holder);
                    if ($html === null) {
                        return false;
                    }
                    if (trim(wp_strip_all_tags($html)) === '' && strpos($html, '<') === false) {
                        return true;
                    }
                    // Wrapping the run in a paragraph would add an element the page's CSS does not expect, so by
                    // default it stays as it is, inside the group. "content" mode makes it a paragraph.
                    $inner[] = $this->htmlMode === 'content' ? $this->paragraph(trim($html), []) : $this->block('core/html', [], trim($html));
                    return true;
                };
                $blockTags = ['h1', 'h2', 'h3', 'h4', 'h5', 'h6', 'p', 'ul', 'ol', 'hr', 'img', 'div', 'section', 'article', 'aside', 'header', 'footer', 'main', 'nav', 'figure', 'table', 'blockquote', 'form', 'iframe', 'svg', 'video', 'script', 'style'];
                foreach ($el->childNodes as $child) {
                    if ($child instanceof DOMComment) {
                        continue;
                    }
                    if (!$child instanceof DOMElement || !in_array(strtolower($child->nodeName), $blockTags, true)) {
                        if (!($child instanceof DOMText && trim($child->nodeValue) === '' && !$run)) {
                            $run[] = $child;
                        }
                        continue;
                    }
                    if (!$flushRun()) {
                        return null;
                    }
                    $blocks = $this->html_node($child);
                    if ($blocks === null) {
                        return null; // one part of this wrapper cannot be a block, so the wrapper stays whole
                    }
                    foreach ($blocks as $b) {
                        $inner[] = $b;
                        $real++;
                    }
                }
                if (!$flushRun() || !$inner || !$real) {
                    return null;
                }
                $attrs = ['layout' => ['type' => 'default']] + ($tag !== 'div' ? ['tagName' => $tag] : []);
                if ($id !== '') {
                    $attrs['anchor'] = $id;
                }
                if ($class !== '') {
                    $attrs['className'] = $class;
                }
                return [$this->block('core/group', $attrs, "<$tag" . ($id !== '' ? ' id="' . esc_attr($id) . '"' : '') . ' class="' . esc_attr(trim('wp-block-group ' . $class)) . '">', $inner, "</$tag>")];
        }
        return null;
    }
}
