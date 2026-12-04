<?php
/**
 * One Mega Menu item: its label (a link when it has an address) and, when blocks were placed inside it, the panel
 * that holds them.
 *
 * @var array  $attributes
 * @var string $content
 */

defined('ABSPATH') || exit;

$label = trim((string)($attributes['label'] ?? ''));
$panel = trim((string)$content);
if ($label === '' && $panel === '') {
    return;
}
$url = trim((string)($attributes['url'] ?? ''));
$url = $url === '#' ? '' : $url;
$chevron = $panel !== '' ? '<svg class="swp-menu__chevron" viewBox="0 0 10 6" width="10" height="6" aria-hidden="true" focusable="false"><path d="M1 1l4 4 4-4" fill="none" stroke="currentColor" stroke-width="1.6"/></svg>' : '';
if ($url !== '') {
    $here = home_url(add_query_arg([]));
    $link = sprintf(
        '<a class="swp-menu__link" href="%s"%s%s>%s%s</a>',
        esc_url($url),
        !empty($attributes['newTab']) ? ' target="_blank" rel="noopener noreferrer"' : '',
        untrailingslashit(strtok($url, '?#')) === untrailingslashit(strtok($here, '?#')) ? ' aria-current="page"' : '',
        esc_html($label),
        $chevron
    );
} elseif ($panel !== '') {
    $link = '<button type="button" class="swp-menu__link" aria-expanded="false">' . esc_html($label) . $chevron . '</button>';
} else {
    $link = '<span class="swp-menu__link">' . esc_html($label) . '</span>';
}
printf(
    '<li %s>%s%s</li>',
    get_block_wrapper_attributes(['class' => 'swp-menu__item' . ($panel !== '' ? ' has-panel' : '')]), // phpcs:ignore WordPress.Security.EscapeOutput
    $link, // phpcs:ignore WordPress.Security.EscapeOutput -- built above from escaped parts
    $panel !== '' ? '<div class="swp-menu__panel">' . $content . '</div>' : '' // phpcs:ignore WordPress.Security.EscapeOutput -- rendered inner blocks
);
