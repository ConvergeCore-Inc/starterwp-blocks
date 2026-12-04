<?php
/**
 * Progress Bars front end. All content is in this HTML; scripts only enhance it.
 *
 * @var array $attributes
 */

defined('ABSPATH') || exit;

$rows = '';
foreach ((array)($attributes['items'] ?? []) as $i => $item) {
    $value = max(0, min(100, (float)($item['value'] ?? 0)));
    $id = wp_unique_id('swp-progress-');
    $rows .= sprintf('<li><label for="%1$s">%2$s</label> <progress id="%1$s" value="%3$s" max="100">%3$s%%</progress>%4$s</li>', esc_attr($id), esc_html((string)($item['label'] ?? '')), esc_attr((string)$value),
        !empty($attributes['showValue']) ? ' <span class="swp-progress__value">' . esc_html((string)$value) . '%</span>' : '');
}
if ($rows !== '') {
    printf('<ul %s>%s</ul>', get_block_wrapper_attributes(['class' => 'swp-progress']), $rows); // phpcs:ignore WordPress.Security.EscapeOutput
}
