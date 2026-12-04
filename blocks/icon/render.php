<?php
/**
 * Icon block front end.
 *
 * @var array $attributes
 */

defined('ABSPATH') || exit;

$svg = swp_blocks_kses_svg((string)($attributes['svg'] ?? ''));
if (trim($svg) === '') {
    return;
}
// Decorative unless labelled or linked.
$label = trim((string)($attributes['label'] ?? ''));
$svg = preg_replace('/<svg\b/', '<svg aria-hidden="true" focusable="false"', $svg, 1);

$size = max(8, min(400, (int)($attributes['size'] ?? 32)));
$shape = in_array($attributes['shape'] ?? 'none', ['circle', 'square'], true) ? $attributes['shape'] : 'none';
$justify = in_array($attributes['justify'] ?? 'left', ['center', 'right'], true) ? $attributes['justify'] : 'left';
$style = sprintf('--swp-icon-size:%dpx;', $size);
if (!empty($attributes['color'])) {
    $style .= '--swp-icon-color:' . esc_attr($attributes['color']) . ';';
}
if (!empty($attributes['background'])) {
    $style .= '--swp-icon-bg:' . esc_attr($attributes['background']) . ';';
}

$wrapper = get_block_wrapper_attributes([
    'class' => 'swp-icon swp-icon--' . $justify . ($shape !== 'none' ? ' swp-icon--' . $shape : '') . (!empty($attributes['background']) ? ' has-icon-background' : ''),
    'style' => $style,
]);
$inner = '<span class="swp-icon__glyph">' . $svg . '</span>';
$url = trim((string)($attributes['url'] ?? ''));
if ($url !== '' && $url !== '#') {
    $inner = sprintf(
        '<a class="swp-icon__link" href="%s"%s%s>%s</a>',
        esc_url($url),
        !empty($attributes['newTab']) ? ' target="_blank" rel="noopener"' : '',
        $label !== '' ? ' aria-label="' . esc_attr($label) . '"' : '',
        $inner
    );
} elseif ($label !== '') {
    $inner = '<span role="img" aria-label="' . esc_attr($label) . '">' . $inner . '</span>';
}
printf('<div %s>%s</div>', $wrapper, $inner); // phpcs:ignore WordPress.Security.EscapeOutput
