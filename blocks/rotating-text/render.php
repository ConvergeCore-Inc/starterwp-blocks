<?php
/**
 * Rotating Text front end. All content is in this HTML; scripts only enhance it.
 *
 * @var array $attributes
 */

defined('ABSPATH') || exit;

$phrases = array_values(array_filter(array_map(static fn($p) => trim((string)$p), (array)($attributes['phrases'] ?? [])), static fn($p) => $p !== ''));
$prefix = trim((string)($attributes['prefix'] ?? ''));
$suffix = trim((string)($attributes['suffix'] ?? ''));
if (!$phrases && $prefix === '' && $suffix === '') {
    return;
}
$level = max(1, min(6, (int)($attributes['level'] ?? 3)));
$spans = implode('<span class="swp-rotating__sep">, </span>', array_map(static fn($p) => '<span class="swp-rotating__phrase">' . esc_html($p) . '</span>', $phrases));
printf('<h%1$d %2$s>%3$s<span class="swp-rotating__phrases">%4$s</span>%5$s</h%1$d>', $level, get_block_wrapper_attributes(['class' => 'swp-rotating']), // phpcs:ignore WordPress.Security.EscapeOutput
    $prefix !== '' ? esc_html($prefix) . ' ' : '', $spans, $suffix !== '' ? ' ' . esc_html($suffix) : ''); // phpcs:ignore WordPress.Security.EscapeOutput
