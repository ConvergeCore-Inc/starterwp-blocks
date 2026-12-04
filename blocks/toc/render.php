<?php
/**
 * Table of Contents front end. All content is in this HTML; scripts only enhance it.
 *
 * @var array $attributes
 */

defined('ABSPATH') || exit;

$post = get_post();
if (!$post) {
    return;
}
$min = max(1, min(6, (int)($attributes['minLevel'] ?? 2)));
$max = max($min, min(6, (int)($attributes['maxLevel'] ?? 3)));
$items = '';
foreach (swp_blocks_headings($post->post_content) as $heading) {
    if ($heading['level'] >= $min && $heading['level'] <= $max) {
        $items .= sprintf('<li class="swp-toc__level-%d"><a href="#%s">%s</a></li>', $heading['level'] - $min + 1, esc_attr($heading['id']), esc_html($heading['text']));
    }
}
if ($items !== '') {
    $title = trim((string)($attributes['title'] ?? ''));
    printf('<nav %s aria-label="%s">%s<ol>%s</ol></nav>', get_block_wrapper_attributes(['class' => 'swp-toc']), esc_attr($title ?: __('Table of contents', 'starterwp-blocks')), // phpcs:ignore WordPress.Security.EscapeOutput
        $title !== '' ? '<p class="swp-toc__title"><strong>' . esc_html($title) . '</strong></p>' : '', $items); // phpcs:ignore WordPress.Security.EscapeOutput
}
