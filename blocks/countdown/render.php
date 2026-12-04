<?php
/**
 * Countdown front end. All content is in this HTML; scripts only enhance it.
 *
 * @var array $attributes
 */

defined('ABSPATH') || exit;

$target = strtotime((string)($attributes['target'] ?? ''));
if (!$target) {
    return;
}
$left = max(0, $target - time());
$units = ['days' => intdiv($left, DAY_IN_SECONDS), 'hours' => intdiv($left % DAY_IN_SECONDS, HOUR_IN_SECONDS), 'minutes' => intdiv($left % HOUR_IN_SECONDS, MINUTE_IN_SECONDS), 'seconds' => $left % MINUTE_IN_SECONDS];
$labels = ['days' => __('days', 'starterwp-blocks'), 'hours' => __('hours', 'starterwp-blocks'), 'minutes' => __('minutes', 'starterwp-blocks'), 'seconds' => __('seconds', 'starterwp-blocks')];
if (empty($attributes['showSeconds'])) {
    unset($units['seconds']);
}
$html = sprintf('<p class="swp-countdown__date"><time datetime="%s">%s</time></p>', esc_attr(gmdate('c', $target)), esc_html(wp_date(get_option('date_format') . ' ' . get_option('time_format'), $target)));
$html .= '<p class="swp-countdown__units"' . ($left ? '' : ' hidden') . '>';
foreach ($units as $unit => $value) {
    $html .= sprintf('<span class="swp-countdown__unit"><strong data-unit="%s">%d</strong> %s</span> ', esc_attr($unit), $value, esc_html($labels[$unit]));
}
$html .= '</p><p class="swp-countdown__expired"' . ($left ? ' hidden' : '') . '>' . esc_html((string)($attributes['expiredText'] ?? '')) . '</p>';
printf('<div %s data-target="%s">%s</div>', get_block_wrapper_attributes(['class' => 'swp-countdown']), esc_attr(gmdate('c', $target)), $html); // phpcs:ignore WordPress.Security.EscapeOutput
