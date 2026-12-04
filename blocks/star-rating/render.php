<?php
/**
 * Star Rating front end. All content is in this HTML; scripts only enhance it.
 *
 * @var array $attributes
 */

defined('ABSPATH') || exit;

$scale = (int)($attributes['scale'] ?? 5) === 10 ? 10 : 5;
$rating = max(0, min($scale, (float)($attributes['rating'] ?? 0)));
$shown = rtrim(rtrim(number_format($rating, 1, '.', ''), '0'), '.');
$title = trim((string)($attributes['title'] ?? ''));
/* translators: 1: rating, 2: highest possible rating */
$label = sprintf(__('%1$s out of %2$s stars', 'starterwp-blocks'), $shown, $scale);
printf(
    '<p %s>%s<span class="swp-stars__track" style="--swp-fill:%s%%" role="img" aria-label="%s">%s</span> <span class="swp-stars__number">%s / %d</span></p>',
    get_block_wrapper_attributes(['class' => 'swp-stars']), // phpcs:ignore WordPress.Security.EscapeOutput
    $title !== '' ? '<span class="swp-stars__title">' . esc_html($title) . '</span> ' : '', esc_attr((string)round($rating / $scale * 100, 2)), esc_attr($label), str_repeat('★', $scale), esc_html($shown), $scale // phpcs:ignore WordPress.Security.EscapeOutput
);
