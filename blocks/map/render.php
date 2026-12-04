<?php
/**
 * Map front end. All content is in this HTML; scripts only enhance it.
 *
 * @var array $attributes
 */

defined('ABSPATH') || exit;

$address = trim((string)($attributes['address'] ?? ''));
if ($address === '') {
    return;
}
$title = trim((string)($attributes['title'] ?? '')) ?: sprintf(/* translators: %s: an address */ __('Map of %s', 'starterwp-blocks'), $address);
$zoom = max(1, min(20, (int)($attributes['zoom'] ?? 14)));
printf(
    '<figure %s><iframe title="%s" src="%s" height="%d" loading="lazy" referrerpolicy="no-referrer-when-downgrade" allowfullscreen></iframe><figcaption><a href="%s">%s</a></figcaption></figure>',
    get_block_wrapper_attributes(['class' => 'swp-map']), // phpcs:ignore WordPress.Security.EscapeOutput
    esc_attr($title), esc_url('https://www.google.com/maps?q=' . rawurlencode($address) . '&z=' . $zoom . '&output=embed'), max(100, min(1200, (int)($attributes['height'] ?? 400))),
    esc_url('https://www.google.com/maps/search/?api=1&query=' . rawurlencode($address)), esc_html($address)
);
