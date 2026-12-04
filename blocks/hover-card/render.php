<?php
/**
 * Hover Card front end. All content is in this HTML; scripts only enhance it.
 *
 * @var array $attributes
 */

defined('ABSPATH') || exit;

$level = max(2, min(6, (int)($attributes['headingLevel'] ?? 3)));
$text = static fn(string $key): string => trim((string)($attributes[$key] ?? ''));
$face = static function (string $title, string $body) use ($level): string {
    return ($title !== '' ? sprintf('<h%1$d class="swp-hover-card__title">%2$s</h%1$d>', $level, esc_html($title)) : '') . ($body !== '' ? '<div class="swp-hover-card__text">' . wp_kses_post(wpautop($body)) . '</div>' : '');
};
$front = ($text('imageUrl') !== '' ? sprintf('<img class="swp-hover-card__image" src="%s" alt="%s" loading="lazy">', esc_url($text('imageUrl')), esc_attr($text('imageAlt'))) : '') . $face($text('frontTitle'), $text('frontText'));
$back = $face($text('backTitle'), $text('backText'));
if ($text('buttonText') !== '' && $text('buttonUrl') !== '') {
    $back .= sprintf('<p><a class="wp-element-button" href="%s">%s</a></p>', esc_url($text('buttonUrl')), esc_html($text('buttonText')));
}
if ($front === '' && $back === '') {
    return;
}
$effect = in_array($attributes['effect'] ?? 'fade', ['flip', 'slide', 'fade'], true) ? $attributes['effect'] : 'fade';
printf('<div %s%s><div class="swp-hover-card__front">%s</div>%s</div>', get_block_wrapper_attributes(['class' => 'swp-hover-card is-effect-' . $effect]), $back !== '' ? ' tabindex="0"' : '', $front, // phpcs:ignore WordPress.Security.EscapeOutput
    $back !== '' ? '<div class="swp-hover-card__back">' . $back . '</div>' : ''); // phpcs:ignore WordPress.Security.EscapeOutput
