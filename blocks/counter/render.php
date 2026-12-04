<?php
/**
 * Counter front end. All content is in this HTML; scripts only enhance it.
 *
 * @var array $attributes
 */

defined('ABSPATH') || exit;

$value = (float)($attributes['value'] ?? 0);
$number = esc_html((string)($attributes['prefix'] ?? '')) . esc_html(number_format_i18n($value, floor($value) == $value ? 0 : 2)) . esc_html((string)($attributes['suffix'] ?? ''));
$before = trim((string)($attributes['before'] ?? ''));
$after = trim((string)($attributes['after'] ?? ''));
printf('<p %s>%s<strong class="swp-counter__number">%s</strong>%s</p>', get_block_wrapper_attributes(['class' => 'swp-counter']), // phpcs:ignore WordPress.Security.EscapeOutput
    $before !== '' ? '<span class="swp-counter__text">' . esc_html($before) . '</span> ' : '', $number, $after !== '' ? ' <span class="swp-counter__text">' . esc_html($after) . '</span>' : ''); // phpcs:ignore WordPress.Security.EscapeOutput
