<?php
/**
 * Image Hotspots front end. All content is in this HTML; scripts only enhance it.
 *
 * @var array $attributes
 */

defined('ABSPATH') || exit;

$image = trim((string)($attributes['imageUrl'] ?? ''));
if ($image === '') {
    return;
}
$base = wp_unique_id('swp-hotspot-');
$dots = '';
$notes = '';
$n = 0;
foreach ((array)($attributes['markers'] ?? []) as $marker) {
    $title = trim((string)($marker['title'] ?? ''));
    $body = trim((string)($marker['text'] ?? ''));
    if ($title === '' && $body === '') {
        continue;
    }
    $n++;
    $id = $base . '-' . $n;
    $dots .= sprintf('<a class="swp-hotspots__dot" href="#%s" style="left:%s%%;top:%s%%"><span class="screen-reader-text">%s </span>%d</a>', esc_attr($id), esc_attr((string)max(0, min(100, (float)($marker['x'] ?? 50)))),
        esc_attr((string)max(0, min(100, (float)($marker['y'] ?? 50)))), esc_html__('Go to note', 'starterwp-blocks'), $n);
    $link = trim((string)($marker['url'] ?? ''));
    $notes .= sprintf('<li id="%s">%s%s%s</li>', esc_attr($id), $title !== '' ? '<strong>' . esc_html($title) . '</strong> ' : '', wp_kses_post($body), $link !== '' ? ' <a href="' . esc_url($link) . '">' . esc_html__('More', 'starterwp-blocks') . '</a>' : '');
}
printf('<figure %s><div class="swp-hotspots__frame"><img src="%s" alt="%s" loading="lazy">%s</div>%s</figure>', get_block_wrapper_attributes(['class' => 'swp-hotspots']), // phpcs:ignore WordPress.Security.EscapeOutput
    esc_url($image), esc_attr((string)($attributes['imageAlt'] ?? '')), $dots, $notes !== '' ? '<ol class="swp-hotspots__notes">' . $notes . '</ol>' : ''); // phpcs:ignore WordPress.Security.EscapeOutput
