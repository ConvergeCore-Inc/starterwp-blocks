<?php
/**
 * Share Links front end. All content is in this HTML; scripts only enhance it.
 *
 * @var array $attributes
 */

defined('ABSPATH') || exit;

$url = rawurlencode((string)(get_permalink() ?: home_url('/')));
$title = rawurlencode(html_entity_decode(wp_strip_all_tags((string)get_the_title()), ENT_QUOTES, 'UTF-8'));
$links = [
    'facebook' => ['Facebook', 'https://www.facebook.com/sharer/sharer.php?u=' . $url],
    'x' => ['X', 'https://twitter.com/intent/tweet?url=' . $url . '&text=' . $title],
    'linkedin' => ['LinkedIn', 'https://www.linkedin.com/sharing/share-offsite/?url=' . $url],
    'pinterest' => ['Pinterest', 'https://pinterest.com/pin/create/button/?url=' . $url . '&description=' . $title],
    'reddit' => ['Reddit', 'https://www.reddit.com/submit?url=' . $url . '&title=' . $title],
    'whatsapp' => ['WhatsApp', 'https://wa.me/?text=' . $title . '%20' . $url],
    'email' => [__('Email', 'starterwp-blocks'), 'mailto:?subject=' . $title . '&body=' . $url],
];
$items = '';
foreach (array_unique((array)($attributes['networks'] ?? [])) as $network) {
    if (isset($links[$network])) {
        $items .= sprintf('<li><a href="%s"%s>%s</a></li>', esc_url($links[$network][1], ['https', 'mailto']), $network === 'email' ? '' : ' target="_blank" rel="noopener noreferrer"', esc_html($links[$network][0]));
    }
}
if ($items !== '') {
    $label = trim((string)($attributes['label'] ?? ''));
    printf('<nav %s aria-label="%s">%s<ul>%s</ul></nav>', get_block_wrapper_attributes(['class' => 'swp-share']), esc_attr($label ?: __('Share', 'starterwp-blocks')), // phpcs:ignore WordPress.Security.EscapeOutput
        $label !== '' ? '<span class="swp-share__label">' . esc_html($label) . '</span>' : '', $items); // phpcs:ignore WordPress.Security.EscapeOutput
}
