<?php
/**
 * Before / After Image front end. All content is in this HTML; scripts only enhance it.
 *
 * @var array $attributes
 */

defined('ABSPATH') || exit;

$before = trim((string)($attributes['beforeUrl'] ?? ''));
$after = trim((string)($attributes['afterUrl'] ?? ''));
if ($before === '' || $after === '') {
    return;
}
$img = static fn(string $url, string $alt, string $label, string $class): string => sprintf('<figure class="swp-before-after__side %s"><img src="%s" alt="%s" loading="lazy">%s</figure>', $class, esc_url($url), esc_attr($alt),
    $label !== '' ? '<figcaption>' . esc_html($label) . '</figcaption>' : '');
$start = max(0, min(100, (int)($attributes['start'] ?? 50)));
printf('<div %s style="--swp-pos:%d%%"><div class="swp-before-after__frame">%s%s</div><input class="swp-before-after__range" type="range" min="0" max="100" value="%d" aria-label="%s" hidden></div>',
    get_block_wrapper_attributes(['class' => 'swp-before-after']), $start, // phpcs:ignore WordPress.Security.EscapeOutput
    $img($after, (string)($attributes['afterAlt'] ?? ''), (string)($attributes['afterLabel'] ?? ''), 'is-after'), $img($before, (string)($attributes['beforeAlt'] ?? ''), (string)($attributes['beforeLabel'] ?? ''), 'is-before'), // phpcs:ignore WordPress.Security.EscapeOutput
    $start, esc_attr__('How much of the before image to show', 'starterwp-blocks'));
