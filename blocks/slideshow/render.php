<?php
/**
 * Slideshow Background: every image is in the HTML, the first one showing; view.js fades through them. The inner
 * blocks are rendered on top.
 *
 * @var array  $attributes
 * @var string $content
 */

defined('ABSPATH') || exit;

$images = array_values(array_filter((array)($attributes['images'] ?? []), static fn($i) => is_array($i) && !empty($i['url'])));
if (!$images && trim((string)$content) === '') {
    return;
}
$effect = ($attributes['effect'] ?? 'fade') === 'zoom' ? 'zoom' : 'fade';
$seconds = max(1, min(60, (float)($attributes['seconds'] ?? 3)));
$fade = max(0.2, min(10, (float)($attributes['fadeSeconds'] ?? 1)));
$style = sprintf('--swp-slideshow-seconds:%ss;--swp-slideshow-fade:%ss;', $seconds, $fade);
$min = trim((string)($attributes['minHeight'] ?? ''));
if (preg_match('/^\d+(\.\d+)?(px|vh|svh|em|rem|%)$/', $min)) {
    $style .= 'min-height:' . $min . ';';
}
$slides = '';
foreach ($images as $i => $image) {
    $id = (int)($image['id'] ?? 0);
    $srcset = $id ? wp_get_attachment_image_srcset($id, 'full') : '';
    $slides .= sprintf(
        '<img class="swp-slideshow__slide%s" src="%s"%s alt="" decoding="async" loading="%s">',
        $i === 0 ? ' is-active' : '',
        esc_url($image['url']),
        $srcset ? ' srcset="' . esc_attr($srcset) . '" sizes="100vw"' : '',
        $i === 0 ? 'eager' : 'lazy'
    );
}
$overlay = '';
$opacity = max(0, min(100, (int)($attributes['overlayOpacity'] ?? 0)));
$color = sanitize_hex_color((string)($attributes['overlayColor'] ?? '')) ?: '';
if ($color !== '' && $opacity > 0) {
    $overlay = sprintf('<span class="swp-slideshow__overlay" aria-hidden="true" style="background-color:%s;opacity:%s"></span>', esc_attr($color), esc_attr((string)($opacity / 100)));
}
printf(
    '<div %s data-random="%s"><div class="swp-slideshow__slides" aria-hidden="true">%s</div>%s<div class="swp-slideshow__content">%s</div></div>',
    get_block_wrapper_attributes(['class' => 'swp-slideshow is-effect-' . $effect, 'style' => $style]), // phpcs:ignore WordPress.Security.EscapeOutput
    !empty($attributes['random']) ? '1' : '0',
    $slides, // phpcs:ignore WordPress.Security.EscapeOutput -- built above from escaped parts
    $overlay, // phpcs:ignore WordPress.Security.EscapeOutput
    $content // phpcs:ignore WordPress.Security.EscapeOutput -- rendered inner blocks
);
