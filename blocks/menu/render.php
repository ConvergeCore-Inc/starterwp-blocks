<?php
/**
 * Mega Menu front end: a list of items, each rendered by starterwp/menu-item, inside a <nav>.
 *
 * Every link is in the HTML. Without JavaScript the panels open on hover and keyboard focus, and on a narrow
 * screen the whole menu is shown expanded; view.js adds the toggle button, tap and Escape handling.
 *
 * @var array  $attributes
 * @var string $content
 */

defined('ABSPATH') || exit;

if (trim((string)$content) === '') {
    return;
}
// A CSS value from a block attribute: colours, lengths and gradients, nothing that can load or run anything.
$value = static function ($v): string {
    $v = trim(str_ireplace('!important', '', (string)$v));
    return ($v !== '' && strlen($v) < 300 && preg_match('/^[#\w\s.,%()\/+-]+$/', $v) && !preg_match('/url\s*\(|expression|javascript/i', $v)) ? $v : '';
};
$vars = [
    '--swp-menu-color' => $attributes['textColor'] ?? '',
    '--swp-menu-active-color' => $attributes['activeTextColor'] ?? '',
    '--swp-menu-active-background' => $attributes['activeBackground'] ?? '',
    '--swp-menu-background' => $attributes['barBackground'] ?? '',
    '--swp-menu-font-size' => $attributes['fontSize'] ?? '',
    '--swp-menu-font-weight' => $attributes['fontWeight'] ?? '',
    '--swp-menu-transform' => !empty($attributes['uppercase']) ? 'uppercase' : '',
    '--swp-menu-panel-background' => $attributes['panelBackground'] ?? '',
    '--swp-menu-panel-color' => $attributes['panelTextColor'] ?? '',
    '--swp-menu-panel-border' => $attributes['panelBorder'] ?? '',
    '--swp-menu-panel-radius' => $attributes['panelRadius'] ?? '',
    '--swp-menu-panel-padding' => $attributes['panelPadding'] ?? '',
    '--swp-menu-accent' => $attributes['accentColor'] ?? '',
];
$style = '';
foreach ($vars as $name => $raw) {
    $clean = $value($raw);
    if ($clean !== '') {
        $style .= $name . ':' . $clean . ';';
    }
}
$justify = in_array($attributes['justify'] ?? 'left', ['center', 'right', 'space-between'], true) ? $attributes['justify'] : 'left';
$label = trim((string)($attributes['label'] ?? '')) ?: __('Menu', 'starterwp-blocks');
$wrapper = ['class' => 'swp-menu is-justify-' . $justify, 'aria-label' => $label];
if ($style !== '') {
    $wrapper['style'] = $style;
}
printf(
    '<nav %s><button type="button" class="swp-menu__toggle" aria-expanded="false" hidden><svg viewBox="0 0 18 14" width="18" height="14" aria-hidden="true" focusable="false"><path d="M0 1h18M0 7h18M0 13h18" stroke="currentColor" stroke-width="2"/></svg> %s</button><ul class="swp-menu__list">%s</ul></nav>',
    get_block_wrapper_attributes($wrapper), // phpcs:ignore WordPress.Security.EscapeOutput
    esc_html__('Menu', 'starterwp-blocks'),
    $content // phpcs:ignore WordPress.Security.EscapeOutput -- rendered inner blocks
);
