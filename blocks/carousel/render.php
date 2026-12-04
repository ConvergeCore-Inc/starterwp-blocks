<?php
/**
 * Carousel: the inner blocks, each one a slide. Without JavaScript they are simply listed one under the other;
 * view.js shows one at a time and adds the dots, arrows and autoplay.
 *
 * @var array  $attributes
 * @var string $content
 */

defined('ABSPATH') || exit;

if (trim((string)$content) === '') {
    return;
}
$effect = ($attributes['effect'] ?? 'slide') === 'fade' ? 'fade' : 'slide';
$move = max(0, min(5, (float)($attributes['moveSeconds'] ?? 0.5)));
printf(
    '<div %s role="group" aria-roledescription="carousel" aria-label="%s" data-autoplay="%s" data-seconds="%s" data-pause="%s" data-dots="%s" data-arrows="%s"><div class="swp-carousel__track">%s</div></div>',
    get_block_wrapper_attributes(['class' => 'swp-carousel is-effect-' . $effect, 'style' => '--swp-carousel-move:' . $move . 's;']), // phpcs:ignore WordPress.Security.EscapeOutput
    esc_attr(trim((string)($attributes['label'] ?? '')) ?: __('Carousel', 'starterwp-blocks')),
    !empty($attributes['autoplay']) ? '1' : '0',
    esc_attr((string)max(1, min(120, (float)($attributes['seconds'] ?? 10)))),
    !empty($attributes['pauseOnHover']) ? '1' : '0',
    !empty($attributes['dots']) ? '1' : '0',
    !empty($attributes['arrows']) ? '1' : '0',
    $content // phpcs:ignore WordPress.Security.EscapeOutput -- rendered inner blocks
);
